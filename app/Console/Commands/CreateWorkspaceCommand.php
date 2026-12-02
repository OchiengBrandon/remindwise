<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Models\Membership;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Creates an active workspace with its owner login, first branch and business pack in one step —
 * for go-live on hosts where invitation email is not configured yet.
 */
#[Signature('remindwise:create-workspace
    {name : Business name}
    {--slug= : Address slug (default from the name)}
    {--type= : Business type / pack key}
    {--branch= : First branch name}
    {--owner-name= : Owner name}
    {--owner-email= : Owner email}
    {--owner-password= : Owner password}')]
#[Description('Create an active workspace with its owner, first branch and business pack')]
final class CreateWorkspaceCommand extends Command
{
    public function handle(CurrentTenant $current): int
    {
        $data = [
            'name' => (string) $this->argument('name'),
            'slug' => (string) ($this->option('slug') ?: Str::slug((string) $this->argument('name'))),
            'type' => (string) ($this->option('type') ?: Settings::platform()->get('platform.default_business_type')->string()),
            'owner_name' => (string) $this->option('owner-name'),
            'owner_email' => strtolower((string) $this->option('owner-email')),
            'owner_password' => (string) $this->option('owner-password'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'max:255'],
            'slug' => ['required', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/', 'unique:tenants,slug'],
            'owner_name' => ['required', 'max:255'],
            'owner_email' => ['required', 'email:rfc'],
            'owner_password' => ['required', Password::defaults()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $tenant = DB::transaction(function () use ($data, $current): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $data['name'], 'slug' => $data['slug'], 'business_type_key' => $data['type'],
                'timezone' => Settings::platform()->get('localisation.timezone')->string(), 'status' => TenantStatus::Active,
            ]);
            $user = User::query()->firstOrNew(['email' => $data['owner_email']]);
            if (! $user->exists) {
                $user->fill(['name' => $data['owner_name'], 'password' => $data['owner_password']])->save();
            }
            $current->runAs($tenant, function () use ($user, $tenant): void {
                Membership::query()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'is_owner' => true, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
                Branch::query()->create(['code' => 'MAIN', 'name' => (string) ($this->option('branch') ?: $tenant->name), 'is_default' => true, 'is_active' => true]);
            });

            return $tenant;
        });

        $packed = BusinessPacks::apply($tenant);
        $this->components->info("Workspace {$tenant->name} created".($packed ? " with the {$data['type']} pack" : '').'.');
        $this->line('  Sign in at '.url('/login').' as '.$data['owner_email'].', then open '.url('/t/'.$tenant->slug.'/sms/providers').' to connect Onfon.');

        return self::SUCCESS;
    }
}

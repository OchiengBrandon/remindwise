<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ops\Support\CronLine;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * First-time installation (spec 24 §7 step 7): application key, migrations, core catalogue,
 * storage link, the first platform owner, then the cron line to add. Safe to re-run.
 */
#[Signature('remindwise:install
    {--owner-name= : Platform owner name}
    {--owner-email= : Platform owner email}
    {--owner-password= : Platform owner password (prompted when omitted)}')]
#[Description('Install the platform: key, migrations, core data, first platform owner, cron line')]
final class InstallCommand extends Command
{
    public function handle(): int
    {
        $this->components->info(__('Installing'));

        if (! is_string(config('app.key')) || config('app.key') === '') {
            $this->step(__('Generate application key'), fn (): bool => $this->call('key:generate', ['--force' => true]) === self::SUCCESS);
        }

        $steps = [
            __('Run migrations') => fn (): bool => $this->callSilently('migrate', ['--force' => true]) === self::SUCCESS,
            __('Seed core catalogue') => fn (): bool => $this->callSilently('remindwise:seed', ['--mode' => 'core']) === self::SUCCESS,
        ];
        foreach ($steps as $label => $step) {
            if (! $this->step($label, $step)) {
                $this->components->error(__('Installation stopped at ":step". Run php artisan remindwise:doctor for details.', ['step' => $label]));

                return self::FAILURE;
            }
        }

        if (! $this->step(__('Link public storage'), fn (): bool => $this->callSilently('storage:link', ['--force' => true]) === self::SUCCESS)) {
            $this->components->warn(__('Could not create the public storage link; symlinks may be disabled on this host.'));
        }

        if (! $this->ensurePlatformOwner()) {
            return self::FAILURE;
        }

        // Deploys cache configuration before the first install; refresh it so a key generated
        // above (and any other .env edit) is what the web process sees.
        if ($this->laravel->configurationIsCached()) {
            $this->step(__('Refresh configuration cache'), fn (): bool => $this->callSilently('optimize') === self::SUCCESS);
        }

        $this->newLine();
        $this->components->info(__('Add this cron entry (cPanel → Cron Jobs → Once Per Minute):'));
        $this->line('  '.CronLine::make());
        $this->newLine();
        $this->line(__('Then check the installation with: php artisan remindwise:doctor'));

        return self::SUCCESS;
    }

    /** Runs a step under a task line and returns whether it succeeded. */
    private function step(string $label, callable $step): bool
    {
        $ok = false;
        $this->components->task($label, function () use ($step, &$ok): bool {
            return $ok = (bool) $step();
        });

        return $ok;
    }

    private function ensurePlatformOwner(): bool
    {
        if (PlatformUser::query()->where('role', PlatformRole::Owner)->where('status', 'active')->exists()) {
            $this->components->twoColumnDetail(__('Platform owner'), __('already exists'));

            return true;
        }

        $data = [
            'name' => $this->option('owner-name') ?? ($this->input->isInteractive() ? text(__('Platform owner name'), required: true) : null),
            'email' => $this->option('owner-email') ?? ($this->input->isInteractive() ? text(__('Platform owner email'), required: true) : null),
            'password' => $this->option('owner-password') ?? ($this->input->isInteractive() ? password(__('Platform owner password'), required: true) : null),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('platform_users', 'email')],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return false;
        }

        /** @var array{name: string, email: string, password: string} $valid */
        $valid = $validator->validated();
        PlatformUser::query()->create([...$valid, 'email' => strtolower($valid['email']), 'role' => PlatformRole::Owner]);
        $this->components->twoColumnDetail(__('Platform owner'), $valid['email']);
        $this->line(__('Sign in at :url and enable two-factor authentication.', ['url' => url('/platform/login')]));

        return true;
    }
}

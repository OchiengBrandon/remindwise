<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Notifications\UserInvited;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'inv', 'name' => 'Nyali Clinic']);
    $this->admin = User::factory()->memberOf($this->tenant)->create(['name' => 'Wanjiru Admin']);
    $this->run = fn (Closure $c): mixed => resolve(CurrentTenant::class)->runAs($this->tenant, $c);

    ($this->run)(function (): void {
        $admin = Role::factory()->create(['name' => 'Admin']);
        $admin->givePermissionTo('users.manage');
        $this->admin->assignRole($admin);
        Role::factory()->create(['name' => 'Receptionist']);
        $this->branch = Branch::factory()->create();
    });
});

function captureInviteUrl(string $email): string
{
    $url = null;
    Notification::assertSentTo(new AnonymousNotifiable, UserInvited::class, function (UserInvited $n, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
        if ($notifiable->routes['mail'] !== $email) {
            return false;
        }
        $url = $n->acceptUrl;

        return true;
    });

    return (string) $url;
}

it('invites a new person who creates an account and joins with roles and branches', function (): void {
    $this->actingAs($this->admin)->post('/t/inv/invitations', [
        'email' => 'Achieng@Example.com',
        'roles' => ['Receptionist'],
        'all_branches' => false,
        'branch_ids' => [$this->branch->id],
        'title' => 'Front desk',
    ])->assertSessionHasNoErrors();

    $url = captureInviteUrl('achieng@example.com');
    $path = parse_url($url, PHP_URL_PATH);
    auth()->logout();

    $this->get($path)->assertInertia(fn (Assert $page): Assert => $page
        ->component('auth/accept-invitation')
        ->where('invitation.workspace', 'Nyali Clinic')
        ->where('invitation.state', 'pending')
        ->where('invitation.account_exists', false));

    $this->post($path, ['name' => 'Achieng Otieno', 'password' => 'Str0ng-Passw0rd', 'password_confirmation' => 'Str0ng-Passw0rd'])
        ->assertRedirect('/t/inv/dashboard');

    $user = User::query()->where('email', 'achieng@example.com')->firstOrFail();
    $membership = $user->membershipIn($this->tenant);

    expect($membership?->status)->toBe(MembershipStatus::Active)
        ->and($membership?->branch_ids)->toBe([$this->branch->id])
        ->and($membership?->title)->toBe('Front desk')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(($this->run)(fn (): bool => $user->fresh()?->hasRole('Receptionist') ?? false))->toBeTrue();
    $this->assertAuthenticatedAs($user);

    $this->post($path, [])->assertSessionHasErrors('invitation');
});

it('requires existing accounts to sign in, then accepts for the matching user only', function (): void {
    $existing = User::factory()->create(['email' => 'kamau@example.com']);
    $stranger = User::factory()->create();

    $this->actingAs($this->admin)->post('/t/inv/invitations', ['email' => 'kamau@example.com', 'roles' => ['Receptionist'], 'all_branches' => true]);
    $path = parse_url(captureInviteUrl('kamau@example.com'), PHP_URL_PATH);
    auth()->logout();

    $this->post($path, [])->assertRedirect('/login');

    $this->actingAs($stranger)->post($path, [])->assertSessionHasErrors('invitation');
    $this->actingAs($existing)->post($path, [])->assertRedirect('/t/inv/dashboard');

    expect($existing->membershipIn($this->tenant)?->branch_ids)->toBeNull();
});

it('rejects expired, revoked and unknown invitations', function (): void {
    ($this->run)(function (): void {
        Invitation::factory()->withToken('expired-token')->expired()->create();
        Invitation::factory()->withToken('revoked-token')->revoked()->create();
    });

    $this->get('/invitations/expired-token')->assertInertia(fn (Assert $page): Assert => $page->where('invitation.state', 'expired'));
    $this->get('/invitations/revoked-token')->assertInertia(fn (Assert $page): Assert => $page->where('invitation.state', 'revoked'));
    $this->get('/invitations/nope')->assertInertia(fn (Assert $page): Assert => $page->where('invitation', null));

    $this->post('/invitations/expired-token', ['name' => 'X', 'password' => 'Str0ng-Passw0rd', 'password_confirmation' => 'Str0ng-Passw0rd'])
        ->assertSessionHasErrors('invitation');
    $this->post('/invitations/nope', ['name' => 'X', 'password' => 'Str0ng-Passw0rd', 'password_confirmation' => 'Str0ng-Passw0rd'])->assertNotFound();
});

it('resends with a fresh token and revokes, and refuses inviting existing members', function (): void {
    $this->actingAs($this->admin)->post('/t/inv/invitations', ['email' => 'otieno@example.com', 'roles' => ['Receptionist'], 'all_branches' => true]);
    $invitation = ($this->run)(fn (): Invitation => Invitation::query()->firstOrFail());
    $oldHash = $invitation->token_hash;

    $this->post("/t/inv/invitations/{$invitation->id}/resend")->assertSessionHasNoErrors();
    expect($invitation->fresh()?->token_hash)->not->toBe($oldHash)
        ->and($invitation->fresh()?->send_count)->toBe(2);

    $this->delete("/t/inv/invitations/{$invitation->id}")->assertRedirect();
    expect($invitation->fresh()?->state())->toBe('revoked');

    $this->post('/t/inv/invitations', ['email' => $this->admin->email, 'roles' => ['Receptionist'], 'all_branches' => true])
        ->assertSessionHasErrors('email');
});

it('validates invitation input against this tenant only', function (): void {
    $foreignBranch = Branch::factory()->for(Tenant::factory())->create();

    $this->actingAs($this->admin)->post('/t/inv/invitations', [
        'email' => 'not-an-email',
        'roles' => ['Ghost'],
        'all_branches' => false,
        'branch_ids' => [$foreignBranch->id],
    ])->assertSessionHasErrors(['email', 'roles.0', 'branch_ids.0']);
});

it('lists members and invitations, edits access, and disables or enables members', function (): void {
    $member = User::factory()->memberOf($this->tenant)->create();
    $membership = $member->membershipIn($this->tenant);

    $this->actingAs($this->admin)->get('/t/inv/users')->assertInertia(fn (Assert $page): Assert => $page
        ->component('users/index')
        ->has('members', 2)
        ->has('roles', 2)
        ->has('branches', 1));

    $this->put("/t/inv/users/{$membership?->id}", ['roles' => ['Receptionist'], 'all_branches' => false, 'branch_ids' => [$this->branch->id], 'title' => 'Nurse'])
        ->assertSessionHasNoErrors();
    expect($membership?->fresh()?->branch_ids)->toBe([$this->branch->id]);

    $this->post("/t/inv/users/{$membership?->id}/disable")->assertSessionHasNoErrors();
    expect($membership?->fresh()?->status)->toBe(MembershipStatus::Disabled);
    $this->actingAs($member)->get('/t/inv/dashboard')->assertForbidden();

    $this->actingAs($this->admin)->post("/t/inv/users/{$membership?->id}/enable");
    expect($membership?->fresh()?->status)->toBe(MembershipStatus::Active);

    $own = $this->admin->membershipIn($this->tenant);
    $this->post("/t/inv/users/{$own?->id}/disable")->assertSessionHasErrors('membership');
});

it('denies user management without users.manage', function (): void {
    $plain = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($plain)->get('/t/inv/users')->assertForbidden();
    $this->post('/t/inv/invitations', ['email' => 'x@example.com', 'roles' => ['Receptionist'], 'all_branches' => true])->assertForbidden();
    expect(Invitation::acrossTenants()->count())->toBe(0);
});

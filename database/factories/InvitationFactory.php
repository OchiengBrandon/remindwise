<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Models\Invitation;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Invitation::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'email' => fake()->unique()->safeEmail(),
            'role_names' => [],
            'branch_ids' => null,
            'token_hash' => Invitation::hashToken(Str::random(64)),
            'expires_at' => now()->addDays(7),
            'send_count' => 1,
            'last_sent_at' => now(),
        ];
    }

    /** Use a known plain token (tests). */
    public function withToken(string $token): static
    {
        return $this->state(fn (): array => ['token_hash' => Invitation::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subHour()]);
    }

    public function accepted(): static
    {
        return $this->afterCreating(fn (Invitation $invitation) => $invitation->forceFill(['accepted_at' => now()])->save());
    }

    public function revoked(): static
    {
        return $this->afterCreating(fn (Invitation $invitation) => $invitation->forceFill(['revoked_at' => now()])->save());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** New accounts choose name + password; signed-in invitees and existing accounts submit nothing. */
final class AcceptInvitationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->user() !== null || $this->accountExists()) {
            return [];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /** Existing accounts sign in instead of choosing a password. */
    private function accountExists(): bool
    {
        $token = $this->route('token');

        if (! is_string($token)) {
            return false;
        }

        $email = resolve(CurrentTenant::class)->withoutTenant(static fn (): mixed => Invitation::query()
            ->where('token_hash', Invitation::hashToken($token))
            ->value('email'));

        return is_string($email) && User::query()->where('email', $email)->exists();
    }
}

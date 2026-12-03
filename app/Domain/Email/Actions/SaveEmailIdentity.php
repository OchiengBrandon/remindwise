<?php

declare(strict_types=1);

namespace App\Domain\Email\Actions;

use App\Domain\Email\Models\EmailIdentity;
use App\Domain\Email\Support\EmailBody;
use Illuminate\Support\Facades\DB;

/** Creates or updates a sender identity; keeps a single default and cleans the signature HTML. */
final class SaveEmailIdentity
{
    /** @param array{domain_id: string, branch_id?: string|null, from_name: string, from_email: string, reply_to?: string|null, categories_allowed?: list<string>|null, is_default: bool, signature_html?: string|null} $data */
    public function handle(?EmailIdentity $identity, array $data): EmailIdentity
    {
        return DB::transaction(function () use ($identity, $data): EmailIdentity {
            $attributes = [
                ...$data,
                'from_email' => mb_strtolower($data['from_email']),
                'categories_allowed' => array_values($data['categories_allowed'] ?? []) ?: null,
                'signature_html' => isset($data['signature_html']) && trim($data['signature_html']) !== '' ? EmailBody::clean($data['signature_html']) : null,
            ];
            $identity?->update($attributes) ?? $identity = EmailIdentity::query()->create($attributes);

            if ($identity->is_default || ! EmailIdentity::query()->whereKeyNot($identity->id)->exists()) {
                EmailIdentity::query()->whereKeyNot($identity->id)->update(['is_default' => false]);
                $identity->forceFill(['is_default' => true])->save();
            }

            return $identity;
        });
    }
}

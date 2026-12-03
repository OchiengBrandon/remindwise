<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use App\Domain\Email\Contracts\EmailDriver;
use App\Domain\Email\Models\EmailDomain;
use App\Domain\Email\Models\EmailIdentity;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Tenancy\Models\Branch;
use App\Support\Facades\Settings;

/** Props for the Email setup page: providers (secrets never sent), domains with DNS results, identities. */
final readonly class EmailSetupPresenter
{
    public function __construct(private EmailDriverRegistry $drivers) {}

    /** @return array<string, mixed> */
    public function props(): array
    {
        return [
            'providers' => ChannelProvider::query()->where('channel', 'email')->orderByDesc('is_default')->orderBy('name')->get()
                ->map(static fn (ChannelProvider $p): array => [
                    ...$p->only(['id', 'driver_key', 'name', 'is_active', 'is_default', 'health_status']),
                    'config' => $p->config ?? (object) [],
                    'credentials_set' => array_keys(array_filter($p->credentials ?? [])),
                    'health_checked_at' => $p->health_checked_at?->toIso8601String(),
                ])->all(),
            'drivers' => array_map(static fn (EmailDriver $d): array => [
                'key' => $d->key(), 'fields' => $d->credentialFields(), 'config_fields' => $d->configFields(), 'config' => $d->defaultConfig(),
            ], $this->drivers->all()),
            'domains' => EmailDomain::query()->orderBy('domain')->get()->map(static fn (EmailDomain $d): array => [
                ...$d->only(['id', 'domain', 'provider_id', 'spf_status', 'dkim_status', 'dmarc_status', 'return_path_status', 'mx_status']),
                'records' => $d->verification_records ?? [],
                'last_checked_at' => $d->last_checked_at?->toIso8601String(),
                'verified_at' => $d->verified_at?->toIso8601String(),
            ])->all(),
            'identities' => EmailIdentity::query()->orderByDesc('is_default')->orderBy('from_email')->get()->map(static fn (EmailIdentity $i): array => [
                ...$i->only(['id', 'domain_id', 'branch_id', 'from_name', 'from_email', 'reply_to', 'is_default', 'signature_html']),
                'categories_allowed' => $i->categories_allowed ?? [],
            ])->all(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name'])->map(static fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name])->all(),
            'categories' => array_map(strval(...), array_keys(Settings::get('privacy.consent.defaults')->array())),
        ];
    }
}

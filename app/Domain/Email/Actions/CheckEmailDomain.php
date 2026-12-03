<?php

declare(strict_types=1);

namespace App\Domain\Email\Actions;

use App\Domain\Email\Models\EmailDomain;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Tenancy\Contracts\DnsResolver;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;

/**
 * DNS checker for a sending domain (spec 07 §2): looks up SPF, DKIM, DMARC, Return-Path and MX, stores
 * each status and the copy-paste records to add. Provider-specific values (SPF include, DKIM selector,
 * Return-Path target) come from the provider's editable config.
 */
final readonly class CheckEmailDomain
{
    public const string VERIFIED = 'verified';

    public const string MISSING = 'missing';

    public const string INVALID = 'invalid';

    public const string UNKNOWN = 'unknown';

    public const string NOT_NEEDED = 'not_needed';

    public function __construct(private DnsResolver $dns, private Clock $clock) {}

    public function handle(EmailDomain $domain): EmailDomain
    {
        $host = $domain->domain;
        $config = $this->providerConfig($domain->provider_id);
        $records = [];

        // SPF: exactly one v=spf1 record that includes the provider.
        $include = $this->string($config['spf_include'] ?? null);
        $spf = array_values(array_filter($this->dns->txt($host), static fn (string $t): bool => str_starts_with(mb_strtolower($t), 'v=spf1')));
        $spfStatus = match (true) {
            $spf === [] => self::MISSING,
            count($spf) > 1 => self::INVALID,
            $include !== null && ! str_contains(mb_strtolower($spf[0]), 'include:'.mb_strtolower($include)) => self::INVALID,
            default => self::VERIFIED,
        };
        $records[] = ['type' => 'TXT', 'host' => $host, 'value' => $this->spfValue($spf[0] ?? null, $include), 'purpose' => 'spf', 'status' => $spfStatus];

        // DKIM: the public key the provider gives, at selector._domainkey.
        $selector = $this->string($config['dkim_selector'] ?? null);
        if ($selector === null) {
            $dkimStatus = self::UNKNOWN;
            $records[] = ['type' => 'TXT', 'host' => '<selector>._domainkey.'.$host, 'value' => '', 'purpose' => 'dkim', 'status' => $dkimStatus];
        } else {
            $dkimHost = $selector.'._domainkey.'.$host;
            $hasKey = array_filter($this->dns->txt($dkimHost), static fn (string $t): bool => str_contains($t, 'p=')) !== [] || $this->dns->cname($dkimHost) !== [];
            $dkimStatus = $hasKey ? self::VERIFIED : self::MISSING;
            $records[] = ['type' => 'TXT', 'host' => $dkimHost, 'value' => '', 'purpose' => 'dkim', 'status' => $dkimStatus];
        }

        // DMARC policy.
        $dmarc = array_filter($this->dns->txt('_dmarc.'.$host), static fn (string $t): bool => str_starts_with(mb_strtoupper($t), 'V=DMARC1'));
        $dmarcStatus = $dmarc === [] ? self::MISSING : self::VERIFIED;
        $records[] = ['type' => 'TXT', 'host' => '_dmarc.'.$host, 'value' => $dmarc === [] ? Settings::get('email.dns.dmarc_record')->string() : reset($dmarc), 'purpose' => 'dmarc', 'status' => $dmarcStatus];

        // Return-Path (bounce domain) CNAME, when the provider uses one.
        $rpHost = $this->string($config['return_path_host'] ?? null);
        $rpTarget = $this->string($config['return_path_target'] ?? null);
        if ($rpHost === null || $rpTarget === null) {
            $rpStatus = self::NOT_NEEDED;
        } else {
            $rpStatus = in_array(mb_strtolower($rpTarget), $this->dns->cname($rpHost.'.'.$host), true) ? self::VERIFIED : self::MISSING;
            $records[] = ['type' => 'CNAME', 'host' => $rpHost.'.'.$host, 'value' => $rpTarget, 'purpose' => 'return_path', 'status' => $rpStatus];
        }

        // MX: needed to receive replies and bounces at this domain.
        $mxStatus = $this->dns->mx($host) === [] ? self::MISSING : self::VERIFIED;

        $verified = $spfStatus === self::VERIFIED && $dmarcStatus === self::VERIFIED && in_array($dkimStatus, [self::VERIFIED, self::UNKNOWN], true)
            && in_array($rpStatus, [self::VERIFIED, self::NOT_NEEDED], true);
        $now = $this->clock->now();
        $domain->forceFill([
            'spf_status' => $spfStatus, 'dkim_status' => $dkimStatus, 'dmarc_status' => $dmarcStatus,
            'return_path_status' => $rpStatus, 'mx_status' => $mxStatus, 'verification_records' => $records,
            'last_checked_at' => $now, 'verified_at' => $verified ? ($domain->verified_at ?? $now) : null,
        ])->save();

        return $domain;
    }

    /** @return array<string, mixed> */
    private function providerConfig(?string $providerId): array
    {
        $provider = $providerId === null ? null : ChannelProvider::query()->whereKey($providerId)->first();
        $provider ??= ChannelProvider::query()->where('channel', 'email')->where('is_active', true)->orderByDesc('is_default')->first();

        return $provider->config ?? [];
    }

    /** The SPF record to publish: the existing one with the provider added, or a new one. */
    private function spfValue(?string $existing, ?string $include): string
    {
        if ($existing === null) {
            return $include === null ? 'v=spf1 mx ~all' : "v=spf1 include:{$include} ~all";
        }
        if ($include === null || str_contains(mb_strtolower($existing), 'include:'.mb_strtolower($include))) {
            return $existing;
        }
        $updated = preg_replace('/\s([~?+-]all)\b/i', " include:{$include} $1", $existing, 1, $count);

        return $count > 0 ? (string) $updated : $existing." include:{$include}";
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

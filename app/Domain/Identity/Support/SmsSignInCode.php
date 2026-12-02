<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\LoginCode;
use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Support\SmsDispatcher;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Crypto\BlindIndex;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Second sign-in step by SMS. A code is required when one of the user's workspaces has SMS
 * sign-in confirmation on and an active SMS provider; the code goes out through that provider.
 */
final readonly class SmsSignInCode
{
    public const string PENDING = 'sms_code.pending';

    public const string TENANT = 'sms_code.tenant';

    public const string PHONE = 'sms_code.phone';

    public const string TRUST_COOKIE = 'rw_trusted_device';

    public function __construct(private QueueMessage $queue, private CurrentTenant $current, private Clock $clock, private SmsDispatcher $dispatcher) {}

    /** The workspace whose SMS provider sends the user's codes, or null when no code is required. */
    public function tenantFor(User $user): ?Tenant
    {
        $tenants = $user->accessibleTenants()
            ->sortBy(fn (Tenant $t): int => $t->id === $user->last_tenant_id ? 0 : 1)->values();

        foreach ($tenants as $tenant) {
            if (! Settings::for($tenant)->get('security.sms_code.enabled')->bool()) {
                continue;
            }
            $hasProvider = $this->current->runAs($tenant, fn (): bool => ChannelProvider::query()
                ->where('channel', 'sms')->where('is_active', true)->exists());
            if ($hasProvider) {
                return $tenant;
            }
        }

        return null;
    }

    /** Seconds until another code may be sent (0 = now). */
    public function resendIn(User $user): int
    {
        $last = LoginCode::query()->where('user_id', $user->id)->latest('created_at')->first();
        if ($last === null || $last->created_at === null) {
            return 0;
        }
        $wait = Settings::get('security.sms_code.resend_seconds')->int();

        return max(0, $wait - (int) $last->created_at->diffInSeconds($this->clock->now(), true));
    }

    /** Sends a fresh code to $phone (E.164); earlier unused codes stop working. */
    public function send(User $user, Tenant $tenant, string $phone): void
    {
        $settings = Settings::for($tenant);
        $length = Settings::get('security.sms_code.length')->int();
        $minutes = $settings->get('security.sms_code.ttl_minutes')->int();
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
        $now = $this->clock->now();

        LoginCode::query()->where('user_id', $user->id)->whereNull('consumed_at')->update(['consumed_at' => $now]);
        LoginCode::query()->create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'phone_hash' => BlindIndex::of($phone),
            'code_hash' => Hash::make($code),
            'expires_at' => $now->addMinutes($minutes),
        ]);

        $body = strtr($settings->get('security.sms_code.message')->string(), [':code' => $code, ':minutes' => (string) $minutes]);
        $this->current->runAs($tenant, fn (): Message => $this->queue->handle([
            'to' => $phone,
            'body' => $body,
            'category' => 'transactional',
            'source_type' => 'sign_in_code',
            'idempotency_key' => 'signin:'.Str::ulid(),
        ]));
        // Codes must not wait for the next cron minute; the scheduler still retries if this run is locked.
        $this->dispatcher->run();
    }

    /** True when $code matches the latest live code sent to $phone; wrong guesses count towards the limit. */
    public function verify(User $user, string $phone, string $code): bool
    {
        $row = LoginCode::query()->where('user_id', $user->id)->whereNull('consumed_at')->latest('created_at')->first();
        $now = $this->clock->now();
        if ($row === null || $row->expires_at->lessThan($now) || $row->attempts >= Settings::get('security.sms_code.max_attempts')->int()) {
            return false;
        }
        if ($row->phone_hash !== BlindIndex::of($phone) || ! Hash::check(trim($code), $row->code_hash)) {
            $row->increment('attempts');

            return false;
        }
        $row->forceFill(['consumed_at' => $now])->save();

        return true;
    }

    /** Cookie value marking this browser as trusted for $user, or null when trust is switched off. */
    public function trustValue(User $user, Tenant $tenant): ?string
    {
        $days = Settings::for($tenant)->get('security.sms_code.trust_days')->int();

        return $days > 0 ? $user->id.'|'.$this->clock->now()->addDays($days)->getTimestamp() : null;
    }

    public function trusts(User $user, ?string $cookie): bool
    {
        [$id, $until] = array_pad(explode('|', (string) $cookie, 2), 2, '0');

        return $id === $user->id && (int) $until > $this->clock->now()->getTimestamp();
    }

    /** The user's saved mobile number in E.164, or null when missing or unusable. */
    public function phoneOf(User $user): ?string
    {
        return PhoneNormalizer::e164($user->phone);
    }

    public static function mask(string $phone): string
    {
        return mb_substr($phone, 0, 4).str_repeat('•', max(0, mb_strlen($phone) - 7)).mb_substr($phone, -3);
    }
}

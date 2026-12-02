<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Models\SettingValue;
use App\Domain\Settings\Models\SettingValueHistory;
use App\Domain\Settings\Support\Scope;
use App\Domain\Settings\Support\SecretValues;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Facades\Settings;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

const API_KEY = 'sk_live_9f8e7d6c5b4a3210abcd';

beforeEach(function (): void {
    config(['cache.default' => 'database']);
    $this->tenant = Tenant::factory()->create();
    SettingDefinition::factory()->secret()->scopes(['platform', 'tenant'])->create(['key' => 'sms.provider_api_key']);
    Settings::set('sms.provider_api_key', API_KEY, Scope::tenant($this->tenant));
});

it('encrypts secrets at rest and decrypts them for server-side use', function (): void {
    $stored = DB::table('setting_values')->where('definition_key', 'sms.provider_api_key')->value('value');

    expect($stored)->not->toContain(API_KEY)
        ->and(Settings::for($this->tenant)->get('sms.provider_api_key')->string())->toBe(API_KEY);
});

it('keeps plaintext out of the cache', function (): void {
    Settings::for($this->tenant)->get('sms.provider_api_key');

    $cached = DB::table('cache')->pluck('value')->implode('');
    expect($cached)->not->toBe('')->and($cached)->not->toContain(API_KEY);
});

it('masks secrets in history, audit and explain', function (): void {
    Settings::set('sms.provider_api_key', 'short', Scope::tenant($this->tenant));

    $history = SettingValueHistory::query()->oldest('changed_at')->orderBy('id')->get();
    expect($history->pluck('new_value')->all())->toBe([SecretValues::MASK.'abcd', SecretValues::MASK])
        ->and($history->last()->old_value)->toBe(SecretValues::MASK.'abcd');

    $audit = Activity::acrossTenants()->where('event', 'setting_changed')->get()->toJson();
    expect($audit)->not->toContain(API_KEY)->and($audit)->not->toContain('short');

    $explain = json_encode(Settings::for($this->tenant)->explain('sms.provider_api_key'), JSON_UNESCAPED_UNICODE);
    expect($explain)->not->toContain('short')->and($explain)->toContain(SecretValues::MASK);
});

it('never serialises a secret', function (): void {
    $resolved = Settings::for($this->tenant)->get('sms.provider_api_key');

    expect(json_encode($resolved))->not->toContain(API_KEY)
        ->and(print_r($resolved, true))->not->toContain(API_KEY)
        ->and(json_encode(SettingValue::query()->first()))->not->toContain('value')
        ->and($resolved->jsonSerialize())->toMatchArray(['secret' => true, 'value' => SecretValues::MASK.'abcd']);
});

it('skips writing when the same secret is saved again', function (): void {
    Settings::set('sms.provider_api_key', API_KEY, Scope::tenant($this->tenant));

    expect(SettingValueHistory::query()->count())->toBe(1);
});

it('returns null and logs when a secret cannot be decrypted', function (): void {
    Log::spy();
    $foreign = new Encrypter(random_bytes(32), 'aes-256-cbc');
    DB::table('setting_values')->where('definition_key', 'sms.provider_api_key')->update(['value' => json_encode($foreign->encryptString('"x"'))]);
    cache()->flush();

    expect(Settings::for($this->tenant)->get('sms.provider_api_key')->value())->toBeNull();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $m, array $c): bool => $c === ['key' => 'sms.provider_api_key'])->once();
});

it('refuses public secrets and treats any secret-flagged type as secret', function (): void {
    expect(fn () => SettingDefinition::factory()->secret()->public()->create())->toThrow(LogicException::class);

    SettingDefinition::factory()->ofType(SettingType::Json)->scopes(['platform'])->create(['key' => 'integrations.oauth', 'is_secret' => true]);
    Settings::set('integrations.oauth', ['token' => 'abc123456789xyz'], Scope::platform());

    expect(DB::table('setting_values')->where('definition_key', 'integrations.oauth')->value('value'))->not->toContain('abc123456789xyz')
        ->and(Settings::platform()->get('integrations.oauth')->array())->toBe(['token' => 'abc123456789xyz']);
});

it('masks with a short hint only for long values', function (): void {
    expect(SecretValues::mask(null))->toBeNull()
        ->and(SecretValues::mask(''))->toBeNull()
        ->and(SecretValues::mask('abc'))->toBe(SecretValues::MASK)
        ->and(SecretValues::mask('123456789012'))->toBe(SecretValues::MASK.'9012');
});

<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Identity\Http\Controllers\PreferenceController;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Exceptions\ScopeNotAllowed;
use App\Domain\Settings\Exceptions\UnknownSetting;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Models\SettingValueHistory;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use App\Support\Time\LocalTime;
use App\Support\Time\TimeRange;
use App\Support\Time\WeekdaySet;
use Carbon\CarbonInterval;
use Illuminate\Validation\ValidationException;
use RRule\RRule;

function defineSetting(string $key, SettingType $type = SettingType::String, mixed $default = 'default', array $scopes = ['platform', 'tenant', 'branch', 'user'], ?array $options = null): SettingDefinition
{
    return SettingDefinition::factory()->ofType($type, $default, $options)->scopes($scopes)->create(['key' => $key]);
}

it('resolves user → branch → tenant → platform → default', function (): void {
    defineSetting('demo.greeting');
    $tenant = Tenant::factory()->create();
    $branch = resolve(CurrentTenant::class)->runAs($tenant, fn () => Branch::factory()->create());
    $user = User::factory()->create();
    $view = fn () => Settings::for($tenant, $branch, $user)->get('demo.greeting');

    expect($view()->value())->toBe('default')->and($view()->isDefault())->toBeTrue();

    Settings::set('demo.greeting', 'platform', Scope::platform());
    expect($view()->value())->toBe('platform');
    Settings::set('demo.greeting', 'tenant', Scope::tenant($tenant));
    expect($view()->value())->toBe('tenant');
    Settings::set('demo.greeting', 'branch', Scope::branch($branch));
    expect($view()->value())->toBe('branch');
    Settings::set('demo.greeting', 'user', Scope::user($user));
    expect($view()->value())->toBe('user')->and($view()->source?->equals(Scope::user($user)))->toBeTrue();

    Settings::reset('demo.greeting', Scope::user($user));
    Settings::reset('demo.greeting', Scope::branch($branch));
    expect($view()->value())->toBe('tenant')
        ->and(Settings::for(Tenant::factory()->create())->get('demo.greeting')->value())->toBe('platform');
});

it('skips scopes a definition does not allow when resolving and refuses to store there', function (): void {
    defineSetting('demo.tenant_only', scopes: ['platform', 'tenant']);
    $user = User::factory()->create();

    expect(fn () => Settings::set('demo.tenant_only', 'x', Scope::user($user)))->toThrow(ScopeNotAllowed::class);
    expect(Settings::for(null, null, $user)->get('demo.tenant_only')->value())->toBe('default');
});

it('casts each type to its PHP value', function (SettingType $type, mixed $input, Closure $check, ?array $options = null): void {
    defineSetting('demo.typed', $type, null, options: $options);
    Settings::set('demo.typed', $input, Scope::platform());

    expect($check(Settings::platform()->get('demo.typed')->value()))->toBeTrue();
})->with([
    'int' => [SettingType::Int, '7', fn ($v): bool => $v === 7, ['min' => 1, 'max' => 10]],
    'decimal' => [SettingType::Decimal, '2.5', fn ($v): bool => $v === 2.5],
    'bool' => [SettingType::Bool, '0', fn ($v): bool => $v === false],
    'enum' => [SettingType::Enum, 'b', fn ($v): bool => $v === 'b', ['choices' => ['a', 'b']]],
    'multi_enum' => [SettingType::MultiEnum, ['b', 'a', 'b'], fn ($v): bool => $v === ['b', 'a'], ['choices' => [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']]]],
    'time' => [SettingType::Time, '08:30', fn ($v): bool => $v instanceof LocalTime && $v->format() === '08:30'],
    'time_range' => [SettingType::TimeRange, ['start' => '21:00', 'end' => '07:00'], fn ($v): bool => $v instanceof TimeRange && $v->wrapsMidnight() && $v->contains(LocalTime::parse('23:15'))],
    'weekdays' => [SettingType::Weekdays, [5, 1, 3, 1], fn ($v): bool => $v instanceof WeekdaySet && $v->days === [1, 3, 5]],
    'duration' => [SettingType::Duration, 'PT30M', fn ($v): bool => $v instanceof CarbonInterval && $v->totalMinutes === 30.0],
    'keyword_list' => [SettingType::KeywordList, ['stop', ' Ndio ', 'STOP'], fn ($v): bool => $v === ['STOP', 'NDIO']],
    'color' => [SettingType::Color, '#0ea5e9', fn ($v): bool => $v === '#0EA5E9'],
    'rrule' => [SettingType::Rrule, 'FREQ=WEEKLY;BYDAY=MO', fn ($v): bool => $v instanceof RRule],
    'json' => [SettingType::Json, ['a' => [1, 2]], fn ($v): bool => $v === ['a' => [1, 2]]],
    'date' => [SettingType::Date, '2026-12-25', fn ($v): bool => $v->toDateString() === '2026-12-25'],
]);

it('validates values against type and options', function (SettingType $type, mixed $bad, ?array $options = null): void {
    defineSetting('demo.checked', $type, null, options: $options);

    expect(fn () => Settings::set('demo.checked', $bad, Scope::platform()))->toThrow(ValidationException::class);
})->with([
    'int below min' => [SettingType::Int, 0, ['min' => 1]],
    'int not numeric' => [SettingType::Int, 'abc'],
    'enum outside choices' => [SettingType::Enum, 'z', ['choices' => ['a', 'b']]],
    'multi_enum outside choices' => [SettingType::MultiEnum, ['a', 'z'], ['choices' => ['a', 'b']]],
    'time' => [SettingType::Time, '25:00'],
    'time_range missing end' => [SettingType::TimeRange, ['start' => '08:00']],
    'weekday 8' => [SettingType::Weekdays, [1, 8]],
    'duration' => [SettingType::Duration, '30 minutes'],
    'color' => [SettingType::Color, 'blue'],
    'email' => [SettingType::Email, 'not-mail'],
    'url' => [SettingType::Url, 'ftp//x'],
    'phone' => [SettingType::Phone, '12345'],
    'timezone' => [SettingType::Timezone, 'Mars/Base'],
    'cron' => [SettingType::Cron, '* * *'],
    'rrule' => [SettingType::Rrule, 'FREQ=SOMETIMES'],
    'keyword with spaces' => [SettingType::KeywordList, ['two words']],
    'required' => [SettingType::String, null],
    'regex option' => [SettingType::String, 'abc', ['regex' => '/^\d+$/']],
]);

it('accepts null only when the definition allows it', function (): void {
    defineSetting('demo.optional', SettingType::Url, 'https://example.com', options: ['nullable' => true]);
    Settings::set('demo.optional', null, Scope::platform());

    expect(Settings::platform()->get('demo.optional')->value())->toBeNull()
        ->and(Settings::platform()->get('demo.optional')->isDefault())->toBeFalse();
});

it('writes history and an audit entry for changes, and ignores no-op writes', function (): void {
    defineSetting('demo.audited');
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create();
    $this->actingAs($admin);

    Settings::set('demo.audited', 'one', Scope::tenant($tenant), 'first setup');
    Settings::set('demo.audited', 'one', Scope::tenant($tenant));
    Settings::set('demo.audited', 'two', Scope::tenant($tenant));
    Settings::reset('demo.audited', Scope::tenant($tenant));

    $history = SettingValueHistory::query()->oldest('changed_at')->orderBy('id')->get();
    expect($history)->toHaveCount(3)
        ->and($history->pluck('new_value')->all())->toBe(['one', 'two', null])
        ->and($history->first()->reason)->toBe('first setup')
        ->and($history->first()->changed_by_type)->toBe('user')
        ->and($history->first()->changed_by)->toBe($admin->id)
        ->and(Activity::acrossTenants()->where('event', 'setting_changed')->where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and(Activity::acrossTenants()->where('event', 'setting_reset')->count())->toBe(1);
});

it('records platform operators as the changer', function (): void {
    defineSetting('demo.operator');
    $operator = PlatformUser::factory()->create();
    $this->actingAs($operator, 'platform');

    Settings::set('demo.operator', 'x', Scope::platform());
    expect(SettingValueHistory::query()->sole())->changed_by_type->toBe('platform_user')->changed_by->toBe($operator->id);
});

it('explains where a value comes from', function (): void {
    defineSetting('demo.explained');
    $tenant = Tenant::factory()->create();
    Settings::set('demo.explained', 'p', Scope::platform());
    Settings::set('demo.explained', 't', Scope::tenant($tenant));

    $rows = Settings::for($tenant)->explain('demo.explained');
    expect(collect($rows)->pluck('scope')->all())->toBe(['tenant', 'platform', 'default'])
        ->and(collect($rows)->firstWhere('winner', true)['value'])->toBe('t')
        ->and($rows[1])->toMatchArray(['present' => true, 'value' => 'p', 'winner' => false]);
});

it('uses the signed-in user, current tenant and active branch as the current context', function (): void {
    defineSetting('demo.context');
    $tenant = Tenant::factory()->create(['slug' => 'ctx']);
    $user = User::factory()->memberOf($tenant)->create();
    $branch = resolve(CurrentTenant::class)->runAs($tenant, fn () => Branch::factory()->create());
    Settings::set('demo.context', 'tenant', Scope::tenant($tenant));
    Settings::set('demo.context', 'branch', Scope::branch($branch));

    $this->actingAs($user);
    expect(Settings::get('demo.context')->value())->toBe('default');

    resolve(CurrentTenant::class)->runAs($tenant, function () use ($branch): void {
        expect(Settings::get('demo.context')->value())->toBe('tenant');
        session([PreferenceController::branchSessionKey() => $branch->id]);
        Settings::refresh();
        expect(Settings::get('demo.context')->value())->toBe('branch');
    });
});

it('rejects unknown and inactive settings', function (): void {
    SettingDefinition::factory()->inactive()->create(['key' => 'demo.retired']);

    expect(fn () => Settings::get('demo.missing'))->toThrow(UnknownSetting::class)
        ->and(fn () => Settings::get('demo.retired'))->toThrow(UnknownSetting::class);
});

it('offers typed accessors that refuse the wrong type', function (): void {
    defineSetting('demo.number', SettingType::Int, 5);

    expect(Settings::platform()->get('demo.number')->int())->toBe(5)
        ->and(fn () => Settings::platform()->get('demo.number')->string())->toThrow(UnexpectedValueException::class);
});

it('treats JSON objects with reordered keys as unchanged', function (): void {
    defineSetting('demo.json', SettingType::Json, null);
    Settings::set('demo.json', ['b' => 1, 'a' => ['y' => 2, 'x' => 1]], Scope::platform());
    Settings::set('demo.json', ['a' => ['x' => 1, 'y' => 2], 'b' => 1], Scope::platform());

    expect(SettingValueHistory::query()->count())->toBe(1);
});

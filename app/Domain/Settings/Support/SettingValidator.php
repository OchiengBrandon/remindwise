<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use Carbon\CarbonInterval;
use Closure;
use Cron\CronExpression;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Propaganistas\LaravelPhone\Rules\Phone;
use RRule\RRule;
use Throwable;

/**
 * Validation rules derived from a definition's type, `options` (choices, min, max, step, regex,
 * max_length, nullable) and extra `validation` rules (spec 02 §3).
 */
final class SettingValidator
{
    /** @throws ValidationException */
    public function validate(SettingDefinition $definition, mixed $value, string $attribute = 'value'): void
    {
        Validator::make([$attribute => $value], [$attribute => $this->rules($definition)], [], [$attribute => $definition->labelFor(app()->getLocale())])->validate();

        foreach ($this->nestedRules($definition, $attribute) as $field => $rules) {
            Validator::make([$attribute => $value], [$field => $rules])->validate();
        }
    }

    /** @return list<mixed> */
    public function rules(SettingDefinition $definition): array
    {
        $o = $definition->options ?? [];
        // Lists may legitimately be empty, so array types only need to be present.
        $arrayType = in_array($definition->type, [SettingType::MultiEnum, SettingType::Json, SettingType::KeywordList, SettingType::Weekdays], true);
        $rules = [($o['nullable'] ?? false) === true ? 'nullable' : ($arrayType ? 'present' : 'required')];

        $typeRules = match ($definition->type) {
            SettingType::Int => ['integer', ...$this->bounds($o)],
            SettingType::Decimal => ['numeric', ...$this->bounds($o)],
            SettingType::Bool => ['boolean'],
            SettingType::Enum => ['string', Rule::in($this->choices($o))],
            SettingType::MultiEnum => ['array', ...$this->arraySize($o)],
            SettingType::Time => ['string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            SettingType::TimeRange, SettingType::Json => ['array'],
            SettingType::Weekdays => ['array', 'max:7'],
            SettingType::KeywordList => ['array', ...$this->arraySize($o)],
            SettingType::Duration => ['string', $this->closure(static fn (string $v): bool => preg_match('/^P(?!$)/', $v) === 1 && CarbonInterval::make($v) instanceof CarbonInterval, 'Use an ISO 8601 duration such as PT30M or P7D.')],
            SettingType::Date => ['date_format:Y-m-d'],
            SettingType::Color => ['string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            SettingType::Email => ['string', 'email:rfc', 'max:255'],
            SettingType::Url => ['string', 'url:https,http', 'max:2048'],
            SettingType::Phone => ['string', (new Phone)->international()->country(is_string($o['country'] ?? null) ? $o['country'] : config()->string('remindwise.platform.default_country'))],
            SettingType::Timezone => ['string', 'timezone:all'],
            SettingType::Currency => ['string', 'regex:/^[A-Za-z]{3}$/'],
            SettingType::Locale => ['string', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            SettingType::Rrule => ['string', $this->closure(static function (string $v): bool {
                try {
                    new RRule($v);

                    return true;
                } catch (Throwable) {
                    return false;
                }
            }, 'Enter a valid recurrence rule (RRULE).')],
            SettingType::Cron => ['string', $this->closure(static fn (string $v): bool => CronExpression::isValidExpression($v), 'Enter a valid cron expression.')],
            SettingType::Secret, SettingType::String, SettingType::Text, SettingType::File, SettingType::Image,
            SettingType::EntityRef, SettingType::TemplateRef, SettingType::ProviderRef, SettingType::RoleRef => ['string', 'max:'.($o['max_length'] ?? ($definition->type === SettingType::Text ? 20000 : 1000))],
        };

        if (is_string($o['regex'] ?? null)) {
            $typeRules[] = 'regex:'.$o['regex'];
        }

        $extra = $definition->validation['rules'] ?? [];

        return [...$rules, ...$typeRules, ...(is_array($extra) ? array_values($extra) : [])];
    }

    /** @return array<string, list<mixed>> per-item rules for list and structured types */
    private function nestedRules(SettingDefinition $definition, string $attribute): array
    {
        $o = $definition->options ?? [];

        return match ($definition->type) {
            SettingType::MultiEnum => [$attribute.'.*' => ['string', Rule::in($this->choices($o))]],
            SettingType::KeywordList => [$attribute.'.*' => ['string', 'max:40', 'regex:/^[\pL\pN_-]+$/u']],
            SettingType::Weekdays => [$attribute.'.*' => ['integer', 'between:1,7']],
            SettingType::TimeRange => [
                $attribute.'.start' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
                $attribute.'.end' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $o
     * @return list<string>
     */
    private function choices(array $o): array
    {
        $choices = $o['choices'] ?? [];
        if (! is_array($choices)) {
            return [];
        }

        // Either a list of values or [{value, label}] objects.
        return array_values(array_map(static fn (mixed $c): string => (string) (is_array($c) ? ($c['value'] ?? '') : $c), $choices));
    }

    /**
     * @param  array<string, mixed>  $o
     * @return list<string>
     */
    private function bounds(array $o): array
    {
        return array_values(array_filter([
            is_numeric($o['min'] ?? null) ? 'min:'.$o['min'] : null,
            is_numeric($o['max'] ?? null) ? 'max:'.$o['max'] : null,
            is_numeric($o['step'] ?? null) ? 'multiple_of:'.$o['step'] : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $o
     * @return list<string>
     */
    private function arraySize(array $o): array
    {
        return array_values(array_filter([
            is_numeric($o['min_items'] ?? null) ? 'min:'.$o['min_items'] : null,
            is_numeric($o['max_items'] ?? null) ? 'max:'.$o['max_items'] : null,
        ]));
    }

    private function closure(Closure $check, string $message): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($check, $message): void {
            if (! is_string($value) || ! $check($value)) {
                $fail(__($message));
            }
        };
    }
}

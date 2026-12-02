<?php

declare(strict_types=1);

namespace App\Domain\Settings\Data;

use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Support\Scope;
use App\Domain\Settings\Support\SecretValues;
use App\Support\Time\LocalTime;
use App\Support\Time\TimeRange;
use App\Support\Time\WeekdaySet;
use Carbon\CarbonInterval;
use DateTimeInterface;
use JsonSerializable;
use RRule\RRule;
use UnexpectedValueException;

/** A resolved, typed setting value and where it came from (`source` null = definition default). */
final readonly class ResolvedSetting implements JsonSerializable
{
    public function __construct(
        public SettingDefinition $definition,
        public mixed $value,
        public ?Scope $source,
    ) {}

    public function value(): mixed
    {
        return $this->value;
    }

    public function isDefault(): bool
    {
        return ! $this->source instanceof Scope;
    }

    public function int(): int
    {
        return is_numeric($this->value) ? (int) $this->value : throw $this->wrong('int');
    }

    public function float(): float
    {
        return is_numeric($this->value) ? (float) $this->value : throw $this->wrong('float');
    }

    public function bool(): bool
    {
        return is_bool($this->value) ? $this->value : throw $this->wrong('bool');
    }

    public function string(): string
    {
        return is_string($this->value) ? $this->value : throw $this->wrong('string');
    }

    public function stringOrNull(): ?string
    {
        return $this->value === null ? null : $this->string();
    }

    /** @return array<array-key, mixed> */
    public function array(): array
    {
        return is_array($this->value) ? $this->value : throw $this->wrong('array');
    }

    /** @return list<string> */
    public function list(): array
    {
        return is_array($this->value) ? array_values(array_map(strval(...), $this->value)) : throw $this->wrong('list');
    }

    public function duration(): CarbonInterval
    {
        return $this->value instanceof CarbonInterval ? $this->value : throw $this->wrong('duration');
    }

    public function time(): LocalTime
    {
        return $this->value instanceof LocalTime ? $this->value : throw $this->wrong('time');
    }

    public function timeRange(): TimeRange
    {
        return $this->value instanceof TimeRange ? $this->value : throw $this->wrong('time range');
    }

    public function weekdays(): WeekdaySet
    {
        return $this->value instanceof WeekdaySet ? $this->value : throw $this->wrong('weekdays');
    }

    /** @return RRule<DateTimeInterface> */
    public function rrule(): RRule
    {
        return $this->value instanceof RRule ? $this->value : throw $this->wrong('rrule');
    }

    /**
     * Safe form for props, API and logs: secrets are masked.
     *
     * @return array{key: string, value: mixed, source: string|null, secret: bool}
     */
    public function jsonSerialize(): array
    {
        $secret = $this->definition->isSecret();

        return [
            'key' => $this->definition->key,
            'value' => $secret ? SecretValues::mask($this->value) : $this->value,
            'source' => $this->source?->type->value,
            'secret' => $secret,
        ];
    }

    /** Debug dumps never print the secret. */
    public function __debugInfo(): array
    {
        return $this->jsonSerialize();
    }

    private function wrong(string $wanted): UnexpectedValueException
    {
        return new UnexpectedValueException("Setting [{$this->definition->key}] is {$this->definition->type->value}, not {$wanted}.");
    }
}

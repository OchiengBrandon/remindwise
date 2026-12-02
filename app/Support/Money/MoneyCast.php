<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Casts a pair of columns (`<prefix>_minor` + currency column) to a Money value.
 * Usage: `'price' => MoneyCast::class.':price_minor,currency'`.
 *
 * @implements CastsAttributes<Money, Money>
 */
final readonly class MoneyCast implements CastsAttributes
{
    public function __construct(
        private string $amountColumn,
        private string $currencyColumn = 'currency',
    ) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        $amount = $attributes[$this->amountColumn] ?? null;
        $currency = $attributes[$this->currencyColumn] ?? null;

        if ($amount === null || ! is_string($currency) || $currency === '') {
            return null;
        }

        return new Money((int) $amount, $currency);
    }

    /** @return array<string, int|string|null> */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$this->amountColumn => null];
        }

        if (! $value instanceof Money) {
            throw new InvalidArgumentException("The [{$key}] attribute must be a Money instance.");
        }

        return [$this->amountColumn => $value->amountMinor, $this->currencyColumn => $value->currency];
    }
}

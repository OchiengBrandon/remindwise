<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use JsonSerializable;
use NumberFormatter;

/**
 * Immutable money in integer minor units (CLAUDE.md §4). Currency is ISO 4217;
 * the number of minor digits comes from ICU, never from a literal.
 */
final readonly class Money implements JsonSerializable
{
    public string $currency;

    public function __construct(public int $amountMinor, string $currency)
    {
        $currency = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("Invalid ISO 4217 currency code [{$currency}].");
        }

        $this->currency = $currency;
    }

    public static function of(int $amountMinor, string $currency): self
    {
        return new self($amountMinor, $currency);
    }

    public static function zero(string $currency): self
    {
        return new self(0, $currency);
    }

    /** Parse a major-unit decimal string ("1,250.50") without float rounding. */
    public static function fromDecimal(string $amount, string $currency): self
    {
        $clean = str_replace([',', ' ', "\u{00A0}"], '', trim($amount));

        if (preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $clean, $m) !== 1) {
            throw new InvalidArgumentException("Invalid money amount [{$amount}].");
        }

        $digits = self::minorDigits($currency);
        $fraction = $m[3] ?? '';

        if (strlen($fraction) > $digits) {
            throw new InvalidArgumentException("Amount [{$amount}] has more decimals than {$currency} allows.");
        }

        $minor = (int) ($m[2].str_pad($fraction, $digits, '0'));

        return new self($m[1] === '-' ? -$minor : $minor, $currency);
    }

    public static function minorDigits(string $currency): int
    {
        $formatter = new NumberFormatter('en@currency='.strtoupper($currency), NumberFormatter::CURRENCY);
        $digits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return is_int($digits) ? $digits : 2;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor + $other->amountMinor, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor - $other->amountMinor, $this->currency);
    }

    public function multiply(int $factor): self
    {
        return new self($this->amountMinor * $factor, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->amountMinor, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amountMinor === 0;
    }

    public function isNegative(): bool
    {
        return $this->amountMinor < 0;
    }

    public function isPositive(): bool
    {
        return $this->amountMinor > 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amountMinor === $other->amountMinor;
    }

    /** @return -1|0|1 */
    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amountMinor <=> $other->amountMinor;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compare($other) === 1;
    }

    public function lessThan(self $other): bool
    {
        return $this->compare($other) === -1;
    }

    public function toDecimalString(): string
    {
        $digits = self::minorDigits($this->currency);
        $abs = (string) abs($this->amountMinor);

        if ($digits === 0) {
            return ($this->amountMinor < 0 ? '-' : '').$abs;
        }

        $abs = str_pad($abs, $digits + 1, '0', STR_PAD_LEFT);

        return ($this->amountMinor < 0 ? '-' : '').substr($abs, 0, -$digits).'.'.substr($abs, -$digits);
    }

    /** Locale-aware display, e.g. "KES 1,250.50" (en) — locale comes from settings at the call site. */
    public function format(string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatted = $formatter->formatCurrency((float) $this->toDecimalString(), $this->currency);

        return $formatted === false ? $this->currency.' '.$this->toDecimalString() : $formatted;
    }

    /** @return array{amount_minor: int, currency: string} */
    public function jsonSerialize(): array
    {
        return ['amount_minor' => $this->amountMinor, 'currency' => $this->currency];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new CurrencyMismatchException($this->currency, $other->currency);
        }
    }
}

<?php

declare(strict_types=1);

use App\Support\Money\CurrencyMismatchException;
use App\Support\Money\Money;

it('does exact arithmetic in minor units', function (): void {
    $a = Money::of(125_050, 'kes');

    expect($a->currency)->toBe('KES')
        ->and($a->add(Money::of(50, 'KES'))->amountMinor)->toBe(125_100)
        ->and($a->subtract(Money::of(125_051, 'KES'))->isNegative())->toBeTrue()
        ->and($a->multiply(3)->amountMinor)->toBe(375_150)
        ->and($a->negate()->amountMinor)->toBe(-125_050)
        ->and(Money::zero('KES')->isZero())->toBeTrue()
        ->and($a->greaterThan(Money::of(1, 'KES')))->toBeTrue()
        ->and($a->equals(Money::of(125_050, 'KES')))->toBeTrue();
});

it('parses and prints decimals using the currency minor digits', function (string $input, string $currency, int $minor, string $back): void {
    $money = Money::fromDecimal($input, $currency);

    expect($money->amountMinor)->toBe($minor)->and($money->toDecimalString())->toBe($back);
})->with([
    ['1,250.50', 'KES', 125_050, '1250.50'],
    ['0.05', 'KES', 5, '0.05'],
    ['-3.1', 'USD', -310, '-3.10'],
    ['1500', 'JPY', 1500, '1500'],
    ['2.500', 'BHD', 2500, '2.500'],
]);

it('rejects invalid input and mixing currencies', function (): void {
    expect(fn (): Money => Money::fromDecimal('1.234', 'KES'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Money => Money::fromDecimal('abc', 'KES'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Money => Money::of(1, 'KENYA'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Money => Money::of(1, 'KES')->add(Money::of(1, 'USD')))->toThrow(CurrencyMismatchException::class);
});

it('formats for a locale and serialises for the API', function (): void {
    $money = Money::of(125_050, 'KES');

    expect($money->format('en_KE'))->toContain('1,250.50')
        ->and($money->jsonSerialize())->toBe(['amount_minor' => 125_050, 'currency' => 'KES']);
});

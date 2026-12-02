<?php

declare(strict_types=1);

use App\Models\Model;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Schema::create('conventions_probe', function (Blueprint $table): void {
        $table->ulid('id')->primary();
        $table->string('name');
        $table->bigInteger('price_minor')->nullable();
        $table->char('currency', 3)->nullable();
        $table->timestamps();
    });
});

afterEach(function (): void {
    Schema::dropIfExists('conventions_probe');
});

final class ConventionsProbe extends Model
{
    protected $table = 'conventions_probe';

    protected $fillable = ['name', 'price'];

    protected function casts(): array
    {
        return ['price' => MoneyCast::class.':price_minor,currency'];
    }
}

it('uses ULID primary keys', function (): void {
    $probe = ConventionsProbe::query()->create(['name' => 'a']);

    expect(Str::isUlid($probe->getKey()))->toBeTrue()
        ->and($probe->getIncrementing())->toBeFalse();
});

it('round-trips money through the cast', function (): void {
    $probe = ConventionsProbe::query()->create(['name' => 'a', 'price' => Money::of(99_900, 'KES')]);
    $fresh = ConventionsProbe::query()->findOrFail($probe->getKey());

    expect($fresh->price)->toBeInstanceOf(Money::class)
        ->and($fresh->price->amountMinor)->toBe(99_900)
        ->and($fresh->price->currency)->toBe('KES');
});

it('is strict outside production', function (): void {
    ConventionsProbe::query()->create(['name' => 'a']);
    $partial = ConventionsProbe::query()->select('id')->firstOrFail();

    expect(fn (): mixed => $partial->name)->toThrow(MissingAttributeException::class);
});

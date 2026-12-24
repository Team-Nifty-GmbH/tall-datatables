<?php

use TeamNiftyGmbH\DataTable\Casts\BcFloat;
use TeamNiftyGmbH\DataTable\Casts\Money;
use TeamNiftyGmbH\DataTable\Formatters\PercentageFormatter;
use Tests\Fixtures\Models\Post;

it('casts floats that print in scientific notation', function (string $cast, mixed $value, float $expected): void {
    expect((new $cast())->get(new Post(), 'price', $value, []))->toBe($expected);
})->with([
    [Money::class, -1.3E-8, -1.3E-8],
    [Money::class, 1.0E+15, 1.0E+15],
    [Money::class, '1e3', 1000.0],
    [BcFloat::class, -1.3E-8, -1.3E-8],
    [BcFloat::class, 1.0E+15, 1.0E+15],
    [BcFloat::class, '1e3', 1000.0],
]);

it('keeps casting plain numbers as before', function (string $cast, mixed $value, float $expected): void {
    expect((new $cast())->get(new Post(), 'price', $value, []))->toBe($expected);
})->with([
    [Money::class, '12.50', 12.5],
    [Money::class, '12.00', 12.0],
    [Money::class, 7, 7.0],
    [Money::class, null, 0.0],
    [Money::class, 'abc', 0.0],
    [BcFloat::class, '0.12345', 0.12345],
    [BcFloat::class, '-3', -3.0],
]);

it('formats a percentage from a float that prints in scientific notation', function (): void {
    expect((new PercentageFormatter())->format(1.0E-5))->toBe('0,00 %')
        ->and((new PercentageFormatter())->format('2e-1'))->toBe('20 %')
        ->and((new PercentageFormatter())->format(0.07))->toBe('7 %')
        ->and((new PercentageFormatter())->format('0.125'))->toBe('12,50 %');
});

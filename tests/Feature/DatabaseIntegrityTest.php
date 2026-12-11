<?php

use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects a negative product price at database level', function (): void {
    expect(fn () => Product::factory()->create([
        'price_type' => 'fixed',
        'price' => -1,
    ]))->toThrow(QueryException::class);
});

it('requires a price when the product price type is fixed', function (): void {
    expect(fn () => Product::factory()->create([
        'price_type' => 'fixed',
        'price' => null,
    ]))->toThrow(QueryException::class);
});

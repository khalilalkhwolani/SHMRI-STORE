<?php

use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('records stock adjustments and updates the product balance atomically', function (): void {
    $product = Product::factory()->create(['stock_quantity' => 4]);

    $movement = app(InventoryService::class)->adjust($product, 6, null, 'استلام كمية');

    expect($product->fresh()->stock_quantity)->toBe(10)
        ->and($movement->quantity_delta)->toBe(6)
        ->and($movement->type)->toBe('in');
});

it('prevents the stock balance from becoming negative', function (): void {
    $product = Product::factory()->create(['stock_quantity' => 2]);

    expect(fn () => app(InventoryService::class)->adjust($product, -3, null, 'خصم غير صالح'))
        ->toThrow(ValidationException::class);

    expect($product->fresh()->stock_quantity)->toBe(2);
});

<?php

use App\Models\Inquiry;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores a valid product inquiry', function (): void {
    $product = Product::factory()->create();

    $this->post('/inquiries', [
        'product_id' => $product->id,
        'name' => 'عميل تجريبي',
        'phone' => '0500000000',
        'email' => 'customer@example.test',
        'quantity' => 10,
        'message' => 'أحتاج معرفة تفاصيل العبوة.',
        'website' => '',
    ])->assertRedirect();

    expect(Inquiry::query()->count())->toBe(1);
    $this->assertDatabaseHas('inquiries', ['product_id' => $product->id, 'status' => 'new']);
});

it('rejects inquiry without contact details', function (): void {
    $this->from('/contact')->post('/inquiries', [
        'name' => '',
        'phone' => '',
        'website' => '',
    ])->assertSessionHasErrors(['name', 'phone']);

    expect(Inquiry::query()->count())->toBe(0);
});

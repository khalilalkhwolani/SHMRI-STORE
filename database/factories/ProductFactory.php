<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = fake()->words(3, true);

        return [
            'category_id' => Category::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 9999),
            'sku' => 'SHM-'.fake()->unique()->numerify('#####'),
            'short_description' => fake()->sentence(),
            'description' => fake()->paragraph(),
            'specifications' => ['المادة' => 'حسب مواصفات المورد'],
            'unit_label' => 'كرتون',
            'price' => null,
            'currency' => 'SAR',
            'price_type' => 'inquiry',
            'stock_quantity' => 0,
            'low_stock_threshold' => 5,
            'status' => ProductStatus::Published->value,
            'is_featured' => false,
            'published_at' => now(),
        ];
    }
}

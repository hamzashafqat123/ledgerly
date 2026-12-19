<?php

namespace Database\Factories;

use App\Models\Organisation;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'unit_price' => fake()->numberBetween(1000, 100000),
            'currency' => 'GBP',
            'tax_rate_bp' => 2000,
        ];
    }
}

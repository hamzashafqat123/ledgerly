<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::factory(),
            'name' => fake()->company(),
            'email' => fake()->companyEmail(),
            'address' => fake()->streetAddress()."\n".fake()->city(),
            'currency' => 'GBP',
        ];
    }
}

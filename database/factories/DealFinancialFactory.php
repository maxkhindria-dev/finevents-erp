<?php

namespace Database\Factories;

use App\Models\Deal;
use App\Models\DealFinancial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DealFinancial>
 */
class DealFinancialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'value' => (string) (fake()->numberBetween(20, 400) * 1000),
            'probability' => fake()->randomElement([10, 25, 50, 75]),
            'expected_margin' => (string) fake()->numberBetween(15, 45),
        ];
    }
}

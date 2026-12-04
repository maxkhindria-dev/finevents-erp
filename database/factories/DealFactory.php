<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<Deal>
 */
class DealFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'title' => fake()->randomElement(['Investor day', 'Annual conference', 'Roadshow', 'Client dinner']).' '.fake()->year(),
            'deal_stage_id' => fn () => (int) DB::table('deal_stages')->orderBy('position')->value('id'),
        ];
    }

    public function stage(string $name): static
    {
        return $this->state(['deal_stage_id' => fn () => (int) DB::table('deal_stages')->where('name', $name)->value('id')]);
    }
}

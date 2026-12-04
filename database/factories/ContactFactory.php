<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'full_name' => fake()->name(),
            'job_title' => fake()->randomElement(['Head of Events', 'Marketing Director', 'Chief of Staff', 'IR Manager']),
            'email' => fake()->unique()->userName().'@client.example.test',
        ];
    }
}

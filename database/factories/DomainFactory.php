<?php

namespace Database\Factories;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Domain>
 */
class DomainFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Website::factory(),
            'domain' => fake()->unique()->domainName(),
            'protocol' => Domain::PROTOCOL_HTTPS,
            'verified_at' => fake()->boolean(70) ? now() : null,
            'is_primary' => false,
            'ssl_enabled' => fake()->boolean(80),
            'status' => 1,
        ];
    }
}

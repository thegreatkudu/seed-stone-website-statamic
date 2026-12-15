<?php

namespace Database\Factories;

use App\Models\SiteVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteVisit>
 */
class SiteVisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visited_on' => fake()->dateTimeBetween('-30 days')->format('Y-m-d'),
            'visitor_hash' => hash('sha256', fake()->uuid()),
            'country' => fake()->randomElement(['TZ', 'TZ', 'TZ', 'KE', 'UG', 'US', 'GB', null]),
            'page_views' => fake()->numberBetween(1, 8),
        ];
    }

    /**
     * A visit from a given country.
     */
    public function from(?string $country): static
    {
        return $this->state(fn (): array => ['country' => $country]);
    }

    /**
     * A visit on a given number of days ago.
     */
    public function daysAgo(int $days): static
    {
        return $this->state(fn (): array => ['visited_on' => now()->subDays($days)->toDateString()]);
    }
}

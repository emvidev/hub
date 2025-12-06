<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $services = [
            ['name' => 'Web Hosting', 'category' => 'Hosting', 'type' => 'Shared'],
            ['name' => 'VPS Hosting', 'category' => 'Hosting', 'type' => 'VPS'],
            ['name' => 'Dedicated Server', 'category' => 'Hosting', 'type' => 'Dedicated'],
            ['name' => 'SSL Certificate', 'category' => 'Security', 'type' => 'Standard'],
            ['name' => 'Domain Registration', 'category' => 'Domain', 'type' => 'Annual'],
            ['name' => 'Email Hosting', 'category' => 'Email', 'type' => 'Business'],
            ['name' => 'CDN Service', 'category' => 'Performance', 'type' => 'Global'],
            ['name' => 'Backup Service', 'category' => 'Security', 'type' => 'Automated'],
        ];

        $service = fake()->randomElement($services);

        return [
            'name' => $service['name'],
            'service_category' => $service['category'],
            'type' => $service['type'],
        ];
    }
}

<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Service;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
        ]);

        // Get the admin user
        $admin = User::where('email', 'admin@emvi.dev')->first();

        // Create 8 services (hosting, security, etc.)
        $services = collect([
            ['name' => 'Web Hosting', 'service_category' => 'Hosting', 'type' => 'Shared'],
            ['name' => 'VPS Hosting', 'service_category' => 'Hosting', 'type' => 'VPS'],
            ['name' => 'Dedicated Server', 'service_category' => 'Hosting', 'type' => 'Dedicated'],
            ['name' => 'SSL Certificate', 'service_category' => 'Security', 'type' => 'Standard'],
            ['name' => 'Domain Registration', 'service_category' => 'Domain', 'type' => 'Annual'],
            ['name' => 'Email Hosting', 'service_category' => 'Email', 'type' => 'Business'],
            ['name' => 'CDN Service', 'service_category' => 'Performance', 'type' => 'Global'],
            ['name' => 'Backup Service', 'service_category' => 'Security', 'type' => 'Automated'],
        ])->map(fn ($service) => Service::create($service));

        // Create 10 plans distributed across services
        $billingCycles = ['monthly', 'quarterly', 'semi-annually', 'annually'];
        $planNames = ['Starter', 'Professional', 'Business', 'Enterprise', 'Premium', 'Basic', 'Advanced', 'Ultimate', 'Standard', 'Plus'];

        $plans = collect($planNames)->map(function ($name, $index) use ($services, $billingCycles) {
            return Plan::create([
                'name' => $name.' Plan',
                'price' => fake()->randomFloat(2, 9.99, 299.99),
                'billing_cycle' => fake()->randomElement($billingCycles),
                'service_id' => $services->random()->id,
                'is_active' => fake()->boolean(90),
                'options' => [
                    'disk_space' => fake()->randomElement(['10GB', '50GB', '100GB', 'Unlimited']),
                    'bandwidth' => fake()->randomElement(['100GB', '500GB', '1TB', 'Unlimited']),
                    'email_accounts' => fake()->randomElement([5, 10, 25, 50, 'Unlimited']),
                ],
            ]);
        });

        // Create 10 clients
        $clients = Client::factory(10)->create();

        // Create 10 websites for these clients
        $websites = collect();
        $clients->each(function ($client) use ($admin, &$websites) {
            $website = Website::create([
                'domain' => fake()->unique()->domainName(),
                'status' => fake()->randomElement(['active', 'inactive', 'suspended', 'pending']),
                'owner_id' => $admin->id,
                'client_id' => $client->id,
            ]);
            $websites->push($website);
        });

        // Attach services to websites (many-to-many)
        $websites->each(function ($website) use ($services) {
            $website->services()->attach(
                $services->random(rand(1, 3))->pluck('id'),
                [
                    'start_date' => now()->subDays(rand(1, 365)),
                    'end_date' => fake()->boolean(70) ? now()->addDays(rand(30, 730)) : null,
                ]
            );
        });

        // Create 10 invoices for these websites
        $prefixes = ['INV', 'BILL', 'REC'];
        $statuses = ['draft', 'pending', 'paid', 'overdue', 'cancelled'];
        $types = ['recurring', 'one-time', 'deposit'];

        $websites->each(function ($website) use ($prefixes, $statuses, $types) {
            Invoice::create([
                'prefix' => fake()->randomElement($prefixes),
                'number' => fake()->unique()->numerify('######'),
                'currency' => fake()->randomElement(['USD', 'EUR', 'GBP']),
                'website_id' => $website->id,
                'type' => fake()->randomElement($types),
                'due_date' => fake()->dateTimeBetween('now', '+60 days'),
                'client_meta' => [
                    'billing_name' => fake()->name(),
                    'billing_email' => fake()->safeEmail(),
                    'billing_address' => fake()->address(),
                ],
                'status' => fake()->randomElement($statuses),
            ]);
        });
    }
}

<?php

namespace Database\Factories;

use App\Models\Charge;
use App\Models\Invoice;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'charge_id' => Charge::factory(),
            'number' => 'INV-2026-0001',
            'issued_on' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'snapshot' => [
                'business_name' => 'Demo Studio',
                'business_address' => null,
                'business_phone' => null,
                'registration_number' => null,
                'logo_path' => null,
                'show_logo' => true,
                'brand_color' => '#18181b',
                'client_name' => 'Demo Client',
                'client_address' => null,
                'client_contact_name' => 'Alex',
                'client_email' => 'alex@example.test',
                'purchase_title' => 'Website Care',
                'line_label' => 'Full payment',
                'amount_minor' => 100000,
                'currency' => 'USD',
                'payment_instructions' => null,
                'payment_link' => null,
                'footer_note' => null,
            ],
            'status' => Invoice::STATUS_ISSUED,
        ];
    }
}

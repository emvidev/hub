<?php

namespace Database\Factories;

use App\Models\InvoiceSettings;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceSettings>
 */
class InvoiceSettingsFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'enabled' => false,
            'template' => InvoiceSettings::TEMPLATE_PAYMENT_FIRST,
            'prefix' => 'INV-',
            'number_format' => InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ,
            'sequence_padding' => 4,
            'sequence_reset' => InvoiceSettings::RESET_YEARLY,
            'next_sequence' => 1,
            'show_logo' => true,
        ];
    }

    public function enabled(): static
    {
        return $this->state(fn (): array => [
            'enabled' => true,
            'consent_accepted_at' => now(),
            'consent_version' => InvoiceSettings::CONSENT_VERSION,
        ]);
    }
}

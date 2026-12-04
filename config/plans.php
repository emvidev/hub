<?php

return [
    'free' => [
        'clients' => 25,
        'catalog_items' => 25,
        'active_purchases' => 50,
        'hub_invoices_per_month' => 10,
        'invoice_styles' => ['payment_first'],
        'hub_branding' => true,
    ],
    'pro' => [
        'price_idr' => 99000,
        'clients' => null,
        'catalog_items' => null,
        'active_purchases' => null,
        'hub_invoices_per_month' => null,
        'invoice_styles' => ['classic', 'payment_first', 'minimal'],
        'hub_branding' => false,
    ],
];

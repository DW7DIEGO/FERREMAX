<?php

return [
    'delivery_cities' => array_values(array_filter(array_map('trim', explode(',', env('FERREMAX_DELIVERY_CITIES', ''))))),
    'wompi_return' => env('WOMPI_RETURN_URL'),
    'wompi_enabled' => env('WOMPI_SANDBOX_ENABLED', false),
    'wompi_public' => env('WOMPI_PUBLIC_KEY'),
    'wompi_private' => env('WOMPI_PRIVATE_KEY'),
    'wompi_integrity' => env('WOMPI_INTEGRITY_SECRET'),
    'wompi_events' => env('WOMPI_EVENTS_SECRET'),
    'trial_payments' => env('FERREMAX_TRIAL_PAYMENTS', false),
    'session_hours' => env('FERREMAX_SESSION_HOURS', 12),
];

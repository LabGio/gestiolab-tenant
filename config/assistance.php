<?php

return [
    // Ticket SENZA abbonamento
    'callout_fee' => (float) env('ASSISTANCE_CALLOUT_FEE', 40.00),
    'callout_included_minutes' => (int) env('ASSISTANCE_CALLOUT_INCLUDED_MINUTES', 30),
    'hourly_rate' => (float) env('ASSISTANCE_HOURLY_RATE', 40.00),

    // Notifiche
    'expiring_days_threshold' => (int) env('ASSISTANCE_EXPIRING_DAYS_THRESHOLD', 14),
    'remaining_minutes_low_threshold' => (int) env('ASSISTANCE_REMAINING_MINUTES_LOW_THRESHOLD', 60),
];

<?php

return [
    /*
    | Business dates (due dates, closures, overdue days, pickup deadlines) are
    | calculated in the library's local time zone. Timestamps are stored in UTC.
    */
    'timezone' => env('LIBRARY_TIMEZONE', 'Asia/Amman'),

    // Members are reminded this many days before an item is due.
    'due_soon_days' => (int) env('LIBRARY_DUE_SOON_DAYS', 2),

    // Currency used for fines. Amounts are stored in minor units (fils).
    'currency' => 'JOD',
    'currency_minor_units' => 3,

    // Scheduled maintenance runs at most this often, and on wake-up when stale.
    'maintenance_interval_minutes' => (int) env('LIBRARY_MAINTENANCE_INTERVAL', 60),

    // Password for every demo account. Required when seeding in production.
    'demo_password' => env('DEMO_PASSWORD'),
];

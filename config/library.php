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

    // Behind a hosting proxy (Render), trust the X-Forwarded-* headers set by the
    // immediate peer only, so client IPs and HTTPS are seen correctly but cannot be forged
    // by adding headers further up the chain.
    'trust_proxy' => (bool) env('TRUST_PROXY', false),

    // Password for every demo account. Required when seeding in production.
    'demo_password' => env('DEMO_PASSWORD'),

    // A public demonstration: the shared demo accounts are protected from
    // changes, and `demo:prepare` may seed an empty database or reset a stale
    // demo one (never any other database). Never enable this for a real library.
    'demo_mode' => (bool) env('DEMO_MODE', false),

    // In demo mode, the demo data is rebuilt at start-up once it is this old.
    'demo_reset_hours' => (int) env('DEMO_RESET_HOURS', 24),

    // Set this to a new value (any text) on the host to rebuild the demo once
    // at the next start, without waiting for DEMO_RESET_HOURS.
    'demo_reset_token' => (string) env('DEMO_RESET_TOKEN', ''),

    // On a public demonstration, list the demo accounts on the sign-in page so
    // visitors can try each role. Never enable this for a real library.
    'show_demo_accounts' => (bool) env('DEMO_SHOW_ACCOUNTS', false),
];

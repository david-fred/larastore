<?php

return [
    // Times are stored in UTC. Screens and customer pages show them in this zone.
    'timezone' => env('STORE_TIMEZONE', 'Africa/Lagos'),

    // How long stock is held for a checkout before it is released
    'reservation_minutes' => (int) env('STOCK_RESERVATION_MINUTES', 30),
];

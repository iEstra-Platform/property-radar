<?php

return [
    'enabled' => (bool) env('DEMO_SEED_ENABLED', false),
    'profile' => env('DEMO_SEED_PROFILE', 'standard'),
    'seed' => (int) env('DEMO_RANDOM_SEED', 20261201),
    'payment_enabled' => (bool) env('DEMO_PAYMENT_ENABLED', false),
];

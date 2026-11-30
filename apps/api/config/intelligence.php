<?php

return [
    'comparison_max_items' => (int) env('INTELLIGENCE_COMPARISON_MAX_ITEMS', 4),
    'history_max_days' => (int) env('INTELLIGENCE_HISTORY_MAX_DAYS', 1825),
    'market_max_days' => (int) env('INTELLIGENCE_MARKET_MAX_DAYS', 1095),
    'market_cache_seconds' => (int) env('INTELLIGENCE_MARKET_CACHE_SECONDS', 900),
    'score_version' => '1.0.0',
    'profiles' => [
        'first_time_buyer' => ['price' => 30, 'payment' => 30, 'completeness' => 20, 'confidence' => 20],
        'rental_investor' => ['price' => 20, 'payment' => 10, 'rental' => 35, 'completeness' => 15, 'confidence' => 20],
        'property_flipper' => ['price' => 35, 'payment' => 15, 'rental' => 15, 'completeness' => 15, 'confidence' => 20],
        'ofw_buyer' => ['price' => 25, 'payment' => 25, 'completeness' => 25, 'confidence' => 25],
        'land_investor' => ['price' => 35, 'payment' => 10, 'completeness' => 25, 'confidence' => 30],
    ],
];

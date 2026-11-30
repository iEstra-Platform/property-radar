<?php

$planFeatures = json_decode((string) env('BILLING_PLAN_FEATURES_JSON', '{}'), true) ?: [];

return [
    'provider' => env('BILLING_PROVIDER', 'paymongo'),
    'environment' => env('PAYMONGO_ENVIRONMENT', 'test'),
    'secret_key' => env('PAYMONGO_SECRET_KEY'),
    'webhook_secrets' => ['test' => env('PAYMONGO_WEBHOOK_SECRET_TEST', env('PAYMONGO_WEBHOOK_SECRET')), 'live' => env('PAYMONGO_WEBHOOK_SECRET_LIVE')],
    'payment_method_types' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYMONGO_PAYMENT_METHOD_TYPES', ''))))),
    'api_base' => 'https://api.paymongo.com',
    'checkout_success_url' => env('BILLING_CHECKOUT_SUCCESS_URL', env('APP_URL').'/account/billing?checkout=return'),
    'checkout_cancel_url' => env('BILLING_CHECKOUT_CANCEL_URL', env('APP_URL').'/pricing?checkout=cancelled'),
    'webhook_tolerance_seconds' => (int) env('PAYMONGO_WEBHOOK_TOLERANCE_SECONDS', 300),
    'plans' => [
        'free' => ['name' => 'Free', 'monthly_minor' => (int) env('BILLING_FREE_MONTHLY_MINOR', 0), 'annual_minor' => (int) env('BILLING_FREE_ANNUAL_MINOR', 0), 'features' => ['saved_properties' => true, 'saved_developments' => true, 'saved_searches.limit' => 3, 'alerts.minimum_interval_minutes' => 1440, 'ai.allowance' => 0, 'organization.members.limit' => 5, 'property.listings.limit' => 0, 'api.requests.limit' => 1000]],
        'investor-pro' => ['name' => 'Investor Pro', 'monthly_minor' => (int) env('BILLING_INVESTOR_PRO_MONTHLY_MINOR', 49900), 'annual_minor' => (int) env('BILLING_INVESTOR_PRO_ANNUAL_MINOR', (int) env('BILLING_INVESTOR_PRO_MONTHLY_MINOR', 49900) * 12), 'features' => $planFeatures['investor-pro'] ?? ['saved_properties' => true, 'saved_developments' => true, 'saved_searches.limit' => 25, 'alerts.minimum_interval_minutes' => 60, 'ai.allowance' => 100, 'organization.members.limit' => 5, 'property.listings.limit' => 0, 'api.requests.limit' => 5000]],
        'broker-pro' => ['name' => 'Broker Pro', 'monthly_minor' => (int) env('BILLING_BROKER_PRO_MONTHLY_MINOR', 149900), 'annual_minor' => (int) env('BILLING_BROKER_PRO_ANNUAL_MINOR', (int) env('BILLING_BROKER_PRO_MONTHLY_MINOR', 149900) * 12), 'features' => $planFeatures['broker-pro'] ?? ['saved_properties' => true, 'saved_developments' => true, 'saved_searches.limit' => 50, 'alerts.minimum_interval_minutes' => 15, 'ai.allowance' => 250, 'organization.members.limit' => 10, 'property.listings.limit' => 100, 'api.requests.limit' => 20000]],
        'developer' => ['name' => 'Developer', 'monthly_minor' => (int) env('BILLING_DEVELOPER_MONTHLY_MINOR', 499900), 'annual_minor' => (int) env('BILLING_DEVELOPER_ANNUAL_MINOR', (int) env('BILLING_DEVELOPER_MONTHLY_MINOR', 499900) * 12), 'features' => $planFeatures['developer'] ?? ['saved_properties' => true, 'saved_developments' => true, 'saved_searches.limit' => 50, 'alerts.minimum_interval_minutes' => 15, 'ai.allowance' => 250, 'organization.members.limit' => 25, 'property.listings.limit' => 100, 'api.requests.limit' => 20000]],
        'service-partner' => ['name' => 'Service Partner', 'monthly_minor' => (int) env('BILLING_SERVICE_PARTNER_MONTHLY_MINOR', 199900), 'annual_minor' => (int) env('BILLING_SERVICE_PARTNER_ANNUAL_MINOR', (int) env('BILLING_SERVICE_PARTNER_MONTHLY_MINOR', 199900) * 12), 'features' => $planFeatures['service-partner'] ?? ['saved_properties' => true, 'saved_developments' => true, 'saved_searches.limit' => 25, 'alerts.minimum_interval_minutes' => 60, 'ai.allowance' => 50, 'organization.members.limit' => 10, 'property.listings.limit' => 0, 'api.requests.limit' => 10000]],
    ],
];

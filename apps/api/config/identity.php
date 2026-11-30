<?php

return [
    'password_minimum' => (int) env('PASSWORD_MINIMUM', 12),
    'recent_auth_seconds' => (int) env('RECENT_AUTH_SECONDS', 900),
    'session_absolute_minutes' => (int) env('SESSION_ABSOLUTE_MINUTES', 720),
    'auth_rate' => (int) env('AUTH_RATE_LIMIT', 5),
    'invitation_days' => (int) env('ORGANIZATION_INVITATION_DAYS', 7),
    'dummy_password_hash' => '$2y$12$sg8sjRZUhIaf2jbAXkT8V.ZVY4ghyQj2Jru9rnaO.5gxvWkDg6lSq',
    'default_role' => 'buyer',
    'permissions' => [
        'admin.access', 'users.read', 'users.status', 'users.sessions', 'users.roles',
        'organizations.read', 'organizations.manage', 'roles.read', 'roles.manage',
        'activity.read', 'verification.read', 'verification.review', 'audit.read',
    ],
    'roles' => [
        'platform-owner' => ['name' => 'Platform owner', 'rank' => 100, 'owner' => true, 'privileged' => true, 'permissions' => ['*']],
        'platform-administrator' => ['name' => 'Platform administrator', 'rank' => 80, 'privileged' => true, 'permissions' => ['admin.access', 'users.read', 'users.status', 'users.sessions', 'users.roles', 'organizations.read', 'organizations.manage', 'roles.read', 'roles.manage', 'activity.read', 'verification.read', 'verification.review', 'audit.read']],
        'finance-administrator' => ['name' => 'Finance administrator', 'rank' => 60, 'privileged' => true, 'permissions' => ['admin.access', 'users.read', 'organizations.read', 'roles.read', 'audit.read']],
        'content-administrator' => ['name' => 'Content administrator', 'rank' => 50, 'privileged' => true, 'permissions' => ['admin.access', 'users.read', 'organizations.read', 'verification.read', 'verification.review']],
        'support-administrator' => ['name' => 'Support administrator', 'rank' => 40, 'privileged' => true, 'permissions' => ['admin.access', 'users.read', 'users.status', 'users.sessions', 'organizations.read', 'activity.read', 'verification.read']],
        'buyer' => ['name' => 'Buyer', 'rank' => 0, 'privileged' => false, 'permissions' => []],
        'broker' => ['name' => 'Broker', 'rank' => 0, 'privileged' => false, 'permissions' => []],
        'developer' => ['name' => 'Developer', 'rank' => 0, 'privileged' => false, 'permissions' => []],
        'service-provider' => ['name' => 'Service provider', 'rank' => 0, 'privileged' => false, 'permissions' => []],
    ],
    'organization_types' => ['brokerage', 'developer', 'service-provider'],
    'organization_owner_permissions' => ['members.read', 'members.manage', 'organization.update', 'verification.request'],
    'organization_roles' => [
        'manager' => ['members.read', 'members.manage', 'organization.update', 'verification.request'],
        'member' => ['members.read'],
    ],
    'notification_categories' => ['property_updates', 'development_updates', 'product_updates'],
    'free_entitlements' => [
        'saved_properties' => ['type' => 'boolean', 'value' => true, 'period' => 'none'],
        'saved_searches.limit' => ['type' => 'limit', 'value' => (int) env('FREE_SAVED_SEARCH_LIMIT', 3), 'period' => 'none'],
        'alerts.minimum_interval_minutes' => ['type' => 'frequency', 'value' => (int) env('FREE_ALERT_INTERVAL_MINUTES', 1440), 'period' => 'none'],
        'ai.allowance' => ['type' => 'limit', 'value' => (int) env('FREE_AI_ALLOWANCE', 0), 'period' => 'month'],
        'organization.members.limit' => ['type' => 'limit', 'value' => (int) env('FREE_ORGANIZATION_MEMBER_LIMIT', 5), 'period' => 'none'],
        'property.listings.limit' => ['type' => 'limit', 'value' => (int) env('FREE_PROPERTY_LISTING_LIMIT', 0), 'period' => 'none'],
        'api.requests.limit' => ['type' => 'limit', 'value' => (int) env('FREE_API_REQUEST_LIMIT', 1000), 'period' => 'day'],
    ],
];

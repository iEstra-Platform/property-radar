<?php

return [
    'map' => ['latitude' => (float) env('CATALOG_MAP_LATITUDE', 10.3157), 'longitude' => (float) env('CATALOG_MAP_LONGITUDE', 123.8854), 'zoom' => (int) env('CATALOG_MAP_ZOOM', 12), 'tile_url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'), 'attribution' => env('MAP_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>')],
    'public_page_size' => 24, 'public_max_page_size' => 50,
    'admin_page_sizes' => [25, 50, 100], 'bulk_limit' => 100,
    // Names are matched against existing geography; HUCs may belong directly to the region.
    'home_locations' => [
        'province' => 'Cebu',
        'regions' => ['Central Visayas', 'Region VII', 'Region VII (Central Visayas)'],
        'independent_cities' => ['Cebu City', 'City of Cebu', 'Mandaue City', 'City of Mandaue', 'Lapu-Lapu City', 'City of Lapu-Lapu'],
        'cities' => ['Cebu City', 'City of Cebu', 'Mandaue City', 'City of Mandaue', 'Lapu-Lapu City', 'City of Lapu-Lapu', 'Talisay City', 'City of Talisay', 'Consolacion', 'Liloan'],
    ],
    'map_limit' => (int) env('CATALOG_MAP_RESULT_LIMIT', 200), 'map_max_span' => (float) env('CATALOG_MAP_MAX_SPAN', 3), 'map_grid_cells' => (int) env('CATALOG_MAP_GRID_CELLS', 16),
    'public_coordinate_grid' => (float) env('CATALOG_PUBLIC_COORDINATE_GRID', 0.02),
    'media_max_kb' => (int) env('CATALOG_MEDIA_MAX_KB', 5120), 'media_max_dimension' => (int) env('CATALOG_MEDIA_MAX_DIMENSION', 3000),
    'media_disk' => env('CATALOG_MEDIA_DISK', 's3'),
    'types' => [
        'house-and-lot' => ['House and lot', 'residential'],
        'condominium-unit' => ['Condominium unit', 'residential'],
        'townhouse' => ['Townhouse', 'residential'], 'apartment' => ['Apartment', 'residential'],
        'vacant-lot' => ['Vacant lot', 'land'], 'agricultural-land' => ['Agricultural land', 'land'],
        'commercial-property' => ['Commercial property', 'commercial'], 'industrial-property' => ['Industrial property', 'commercial'],
    ],
    'permissions' => ['catalog.read', 'catalog.manage', 'catalog.verify', 'catalog.taxonomy', 'catalog.bulk'],
    'default_grants' => ['platform-owner', 'platform-administrator', 'content-administrator'],
    'transitions' => [
        'draft' => ['pending_verification', 'archived'],
        'pending_verification' => ['published', 'rejected', 'draft', 'archived'],
        'published' => ['unavailable', 'expired', 'archived', 'pending_verification'],
        'unavailable' => ['pending_verification', 'archived'],
        'expired' => ['pending_verification', 'archived'],
        'archived' => ['draft'], 'rejected' => ['draft', 'archived'],
    ],
];

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE intelligence_market_daily (
 id BIGSERIAL PRIMARY KEY, observed_on DATE NOT NULL, city_id BIGINT REFERENCES geography_cities(id) ON DELETE RESTRICT,
 property_type_id BIGINT REFERENCES property_types(id) ON DELETE RESTRICT, transaction_type VARCHAR(16) NOT NULL CHECK(transaction_type IN ('sale','rent')),
 listing_count INTEGER NOT NULL CHECK(listing_count >= 0), median_asking_price_minor BIGINT, median_price_per_sqm_minor BIGINT,
 new_listing_count INTEGER NOT NULL DEFAULT 0, price_reduction_count INTEGER NOT NULL DEFAULT 0, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 UNIQUE(observed_on,city_id,property_type_id,transaction_type)
);
CREATE INDEX intelligence_market_daily_lookup_idx ON intelligence_market_daily(transaction_type,city_id,property_type_id,observed_on DESC);
CREATE TABLE intelligence_saved_searches (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 name VARCHAR(120) NOT NULL, application VARCHAR(20) NOT NULL CHECK(application IN ('property','condo')), filters JSONB NOT NULL,
 alert_frequency VARCHAR(12) NOT NULL DEFAULT 'daily' CHECK(alert_frequency IN ('immediate','daily','weekly','off')),
 active BOOLEAN NOT NULL DEFAULT TRUE, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX intelligence_saved_search_user_idx ON intelligence_saved_searches(user_id,created_at DESC,id DESC);
CREATE TABLE intelligence_alert_deliveries (
 id BIGSERIAL PRIMARY KEY, saved_search_id BIGINT NOT NULL REFERENCES intelligence_saved_searches(id) ON DELETE RESTRICT,
 user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, event_key VARCHAR(220) NOT NULL,
 resource_type VARCHAR(24) NOT NULL CHECK(resource_type IN ('listing','development')), resource_id BIGINT NOT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'queued' CHECK(status IN ('queued','sent','failed','skipped')),
 scheduled_at TIMESTAMPTZ NOT NULL, sent_at TIMESTAMPTZ, failure_code VARCHAR(80), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 UNIQUE(saved_search_id,event_key)
);
CREATE INDEX intelligence_alert_queue_idx ON intelligence_alert_deliveries(status,scheduled_at,id);
SQL);
    }

    public function down(): void
    {
        foreach (['intelligence_alert_deliveries', 'intelligence_saved_searches', 'intelligence_market_daily'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};

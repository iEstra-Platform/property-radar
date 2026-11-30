<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE organization_business_profiles (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(),
 organization_id BIGINT NOT NULL UNIQUE REFERENCES organizations(id) ON DELETE RESTRICT,
 display_name VARCHAR(180) NOT NULL, slug VARCHAR(220) NOT NULL UNIQUE,
 description TEXT, website_url TEXT, service_areas JSONB NOT NULL DEFAULT '[]',
 categories JSONB NOT NULL DEFAULT '[]', status VARCHAR(24) NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','pending_review','published','rejected')),
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX business_profile_public_idx ON organization_business_profiles(status,slug) WHERE status='published';
CREATE TABLE property_inquiries (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(),
 listing_id BIGINT NOT NULL REFERENCES property_listings(id) ON DELETE RESTRICT,
 recipient_organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE RESTRICT,
 buyer_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 message TEXT NOT NULL,
 consent_text VARCHAR(500) NOT NULL,
 consent_version VARCHAR(32) NOT NULL,
 consented_at TIMESTAMPTZ NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'new' CHECK(status IN ('new','in_progress','responded','closed','spam')),
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 CHECK(length(message) <= 20000)
);
CREATE INDEX property_inquiry_org_cursor_idx ON property_inquiries(recipient_organization_id,created_at DESC,id DESC);
CREATE INDEX property_inquiry_buyer_cursor_idx ON property_inquiries(buyer_id,created_at DESC,id DESC);
CREATE INDEX property_inquiry_duplicate_check_idx ON property_inquiries(listing_id,buyer_id,created_at DESC);
CREATE TABLE marketing_consents (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(),
 user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 category VARCHAR(40) NOT NULL CHECK(category IN ('property_newsletter','new_projects','price_changes','market_reports')),
 consented_at TIMESTAMPTZ NOT NULL, withdrawn_at TIMESTAMPTZ,
 source VARCHAR(80) NOT NULL, policy_version VARCHAR(32) NOT NULL,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 UNIQUE(user_id,category)
);
CREATE INDEX marketing_consent_active_idx ON marketing_consents(category,user_id) WHERE withdrawn_at IS NULL;
SQL);
    }

    public function down(): void
    {
        foreach (['marketing_consents', 'property_inquiries', 'organization_business_profiles'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};

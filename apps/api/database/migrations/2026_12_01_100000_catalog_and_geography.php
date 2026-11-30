<?php

use App\Modules\Catalog\Application\CatalogConfiguration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION catalog_ulid() RETURNS CHAR(26) LANGUAGE plpgsql VOLATILE AS $$
DECLARE alphabet TEXT := '0123456789abcdefghjkmnpqrstvwxyz'; milliseconds BIGINT := floor(extract(epoch FROM clock_timestamp())*1000); result TEXT := ''; entropy BIT(80) := ('x'||substr(md5(gen_random_uuid()::text),1,20))::bit(80); i INTEGER;
BEGIN
 FOR i IN 1..10 LOOP result := substr(alphabet,(milliseconds%32)::integer+1,1)||result; milliseconds := milliseconds/32; END LOOP;
 FOR i IN 0..15 LOOP result := result||substr(alphabet,substring(entropy FROM i*5+1 FOR 5)::integer+1,1); END LOOP;
 RETURN result;
END; $$;
CREATE TABLE geography_regions (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), name VARCHAR(160) NOT NULL, psgc_code VARCHAR(10) UNIQUE, official_source_url TEXT, revision_date DATE);
CREATE TABLE geography_provinces (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), region_id BIGINT NOT NULL REFERENCES geography_regions(id) ON DELETE RESTRICT, name VARCHAR(160) NOT NULL, psgc_code VARCHAR(10) UNIQUE, official_source_url TEXT, revision_date DATE);
CREATE TABLE geography_cities (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), region_id BIGINT NOT NULL REFERENCES geography_regions(id) ON DELETE RESTRICT, province_id BIGINT REFERENCES geography_provinces(id) ON DELETE RESTRICT, name VARCHAR(160) NOT NULL, psgc_code VARCHAR(10) UNIQUE, official_source_url TEXT, revision_date DATE);
CREATE TABLE geography_barangays (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), city_id BIGINT NOT NULL REFERENCES geography_cities(id) ON DELETE RESTRICT, name VARCHAR(160) NOT NULL, psgc_code VARCHAR(10) UNIQUE, official_source_url TEXT, revision_date DATE);
CREATE TABLE property_types (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), key VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, category VARCHAR(24) NOT NULL CHECK(category IN ('residential','land','commercial')), active BOOLEAN NOT NULL DEFAULT TRUE);
CREATE TABLE property_sources (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), name VARCHAR(160) NOT NULL, website_url TEXT NOT NULL, reuse_authorization TEXT NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE);
CREATE TABLE property_features (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), key VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE);
CREATE TABLE properties (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), canonical_reference VARCHAR(120) NOT NULL UNIQUE, slug VARCHAR(220) NOT NULL UNIQUE, title VARCHAR(160) NOT NULL, property_type_id BIGINT NOT NULL REFERENCES property_types(id) ON DELETE RESTRICT, lot_area NUMERIC(14,2) CHECK(lot_area>=0), floor_area NUMERIC(14,2) CHECK(floor_area>=0), bedrooms SMALLINT CHECK(bedrooms BETWEEN 0 AND 100), bathrooms SMALLINT CHECK(bathrooms BETWEEN 0 AND 100), development_public_id CHAR(26), building_public_id CHAR(26), unit_type_public_id CHAR(26), created_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, archived_at TIMESTAMPTZ);
CREATE TABLE property_locations (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), property_id BIGINT NOT NULL UNIQUE REFERENCES properties(id) ON DELETE RESTRICT, region_id BIGINT NOT NULL REFERENCES geography_regions(id) ON DELETE RESTRICT, province_id BIGINT REFERENCES geography_provinces(id) ON DELETE RESTRICT, city_id BIGINT NOT NULL REFERENCES geography_cities(id) ON DELETE RESTRICT, barangay_id BIGINT REFERENCES geography_barangays(id) ON DELETE RESTRICT, private_address TEXT, private_point geography(Point,4326), public_point geometry(Point,4326), coordinate_precision VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(coordinate_precision IN ('unknown','approximate','exact')), coordinate_confidence NUMERIC(4,3) CHECK(coordinate_confidence BETWEEN 0 AND 1), publication_authorization TEXT, CHECK(coordinate_precision <> 'exact' OR publication_authorization IS NOT NULL));
CREATE TABLE property_media (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), property_id BIGINT NOT NULL REFERENCES properties(id) ON DELETE RESTRICT, original_key TEXT NOT NULL, thumbnail_key TEXT, display_key TEXT, alt VARCHAR(180) NOT NULL, reuse_authorization TEXT NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','ready','failed','removed')), sort_order INTEGER NOT NULL DEFAULT 0);
CREATE TABLE property_listings (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), property_id BIGINT NOT NULL REFERENCES properties(id) ON DELETE RESTRICT, source_id BIGINT NOT NULL REFERENCES property_sources(id) ON DELETE RESTRICT, organization_id BIGINT REFERENCES organizations(id) ON DELETE RESTRICT, external_reference VARCHAR(160) NOT NULL, original_url TEXT NOT NULL, title VARCHAR(180) NOT NULL, description TEXT, transaction_type VARCHAR(16) NOT NULL CHECK(transaction_type IN ('sale','rent','auction')), status VARCHAR(24) NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','pending_verification','published','unavailable','expired','archived','rejected')), asking_price_minor BIGINT CHECK(asking_price_minor BETWEEN 0 AND 900000000000000), currency CHAR(3) NOT NULL DEFAULT 'PHP' CHECK(currency='PHP'), price_sort BIGINT GENERATED ALWAYS AS (COALESCE(asking_price_minor,9223372036854775807)) STORED, price_sort_high BIGINT GENERATED ALWAYS AS (COALESCE(-asking_price_minor,9223372036854775807)) STORED, foreclosed BOOLEAN NOT NULL DEFAULT FALSE, bank_acquired BOOLEAN NOT NULL DEFAULT FALSE, government_acquired BOOLEAN NOT NULL DEFAULT FALSE, resale BOOLEAN NOT NULL DEFAULT FALSE, distressed BOOLEAN NOT NULL DEFAULT FALSE, distress_evidence_url TEXT, last_checked_at TIMESTAMPTZ, published_at TIMESTAMPTZ, expires_at TIMESTAMPTZ, created_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(source_id,external_reference), CHECK(NOT distressed OR distress_evidence_url IS NOT NULL));
CREATE TABLE listing_price_history (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL REFERENCES property_listings(id) ON DELETE RESTRICT, amount_minor BIGINT CHECK(amount_minor BETWEEN 0 AND 900000000000000), currency CHAR(3) NOT NULL DEFAULT 'PHP', reason VARCHAR(500) NOT NULL, actor_id BIGINT REFERENCES users(id) ON DELETE RESTRICT, recorded_at TIMESTAMPTZ NOT NULL DEFAULT NOW());
CREATE TABLE listing_status_history (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL REFERENCES property_listings(id) ON DELETE RESTRICT, previous_status VARCHAR(24), status VARCHAR(24) NOT NULL, reason VARCHAR(500) NOT NULL, actor_id BIGINT REFERENCES users(id) ON DELETE RESTRICT, recorded_at TIMESTAMPTZ NOT NULL DEFAULT NOW());
CREATE TABLE listing_contacts (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL UNIQUE REFERENCES property_listings(id) ON DELETE RESTRICT, name VARCHAR(160), email VARCHAR(254), phone VARCHAR(40), publication_authorized BOOLEAN NOT NULL DEFAULT FALSE);
CREATE TABLE listing_verifications (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL REFERENCES property_listings(id) ON DELETE RESTRICT, status VARCHAR(24) NOT NULL CHECK(status IN ('verified','rejected')), evidence_url TEXT NOT NULL, reason VARCHAR(500) NOT NULL, checked_at TIMESTAMPTZ NOT NULL, reviewer_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT);
CREATE TABLE auctions (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL UNIQUE REFERENCES property_listings(id) ON DELETE RESTRICT, institution VARCHAR(160) NOT NULL, minimum_bid_minor BIGINT NOT NULL CHECK(minimum_bid_minor BETWEEN 0 AND 900000000000000), appraised_value_minor BIGINT CHECK(appraised_value_minor BETWEEN 0 AND 900000000000000), appraisal_source_url TEXT, payment_terms TEXT, source_document_url TEXT, restrictions TEXT, CHECK(appraised_value_minor IS NULL OR appraisal_source_url IS NOT NULL));
CREATE TABLE auction_schedules (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), auction_id BIGINT NOT NULL REFERENCES auctions(id) ON DELETE RESTRICT, starts_at TIMESTAMPTZ, deadline_at TIMESTAMPTZ NOT NULL, venue VARCHAR(300), status VARCHAR(16) NOT NULL DEFAULT 'scheduled' CHECK(status IN ('scheduled','cancelled','completed')), CHECK(starts_at IS NULL OR deadline_at >= starts_at));
CREATE TABLE acquired_asset_inventory (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL UNIQUE REFERENCES property_listings(id) ON DELETE RESTRICT, institution VARCHAR(160) NOT NULL, inventory_reference VARCHAR(160), occupancy_status VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(occupancy_status IN ('unknown','occupied','vacant')), property_condition VARCHAR(120), payment_terms TEXT, source_document_url TEXT, restrictions TEXT, appraised_value_minor BIGINT CHECK(appraised_value_minor BETWEEN 0 AND 900000000000000), appraisal_source_url TEXT, CHECK(appraised_value_minor IS NULL OR appraisal_source_url IS NOT NULL));
CREATE TABLE listing_reports (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), listing_id BIGINT NOT NULL REFERENCES property_listings(id) ON DELETE RESTRICT, reporter_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, category VARCHAR(32) NOT NULL CHECK(category IN ('price','location','availability','details','duplicate','other')), statement VARCHAR(1000) NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','resolved','dismissed')), review_reason VARCHAR(500), reviewed_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, reviewed_at TIMESTAMPTZ);
CREATE TABLE catalog_bulk_batches (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), actor_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, idempotency_key UUID NOT NULL, listing_ids JSONB NOT NULL, target_status VARCHAR(24) NOT NULL, reason VARCHAR(500) NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','completed','failed')), processed_count INTEGER NOT NULL DEFAULT 0, completed_at TIMESTAMPTZ, UNIQUE(actor_id,idempotency_key));
CREATE TABLE property_feature_values (property_id BIGINT NOT NULL REFERENCES properties(id) ON DELETE RESTRICT, feature_id BIGINT NOT NULL REFERENCES property_features(id) ON DELETE RESTRICT, value VARCHAR(160), PRIMARY KEY(property_id,feature_id));
CREATE INDEX catalog_idx_0 ON geography_provinces (region_id);
CREATE INDEX catalog_idx_1 ON geography_cities (region_id,province_id);
CREATE INDEX catalog_idx_2 ON geography_barangays (city_id);
CREATE INDEX catalog_idx_3 ON property_locations (city_id,property_id);
CREATE INDEX catalog_idx_4 ON property_locations (barangay_id,property_id);
CREATE INDEX catalog_idx_5 ON property_locations (region_id,property_id);
CREATE INDEX catalog_idx_6 ON property_locations (province_id,property_id);
CREATE INDEX catalog_idx_7 ON properties (property_type_id,archived_at,id);
CREATE INDEX catalog_idx_8 ON properties (created_at,id);
CREATE INDEX catalog_idx_9 ON property_media (property_id,status,sort_order,id);
CREATE INDEX catalog_idx_10 ON property_listings (property_id,status,id);
CREATE INDEX catalog_idx_11 ON property_listings (source_id,status,id);
CREATE INDEX catalog_idx_12 ON property_listings (organization_id,id);
CREATE INDEX catalog_idx_13 ON listing_price_history (listing_id,recorded_at,id);
CREATE INDEX catalog_idx_14 ON listing_status_history (listing_id,recorded_at,id);
CREATE INDEX catalog_idx_15 ON listing_verifications (listing_id,checked_at,id);
CREATE INDEX catalog_idx_16 ON auctions (institution,id);
CREATE INDEX catalog_idx_17 ON auction_schedules (deadline_at,id);
CREATE INDEX catalog_idx_18 ON auction_schedules (auction_id,status,deadline_at);
CREATE INDEX catalog_idx_19 ON acquired_asset_inventory (institution,id);
CREATE INDEX catalog_idx_20 ON listing_reports (status,created_at,id);
CREATE INDEX catalog_idx_21 ON listing_reports (listing_id,reporter_id,status);
CREATE INDEX catalog_idx_22 ON catalog_bulk_batches (actor_id,created_at,id);
CREATE INDEX catalog_public_location_gist ON property_locations USING gist (public_point);
CREATE INDEX catalog_private_location_gist ON property_locations USING gist (private_point);
CREATE INDEX geography_regions_name_search ON geography_regions USING gin (name gin_trgm_ops);
CREATE INDEX geography_provinces_name_search ON geography_provinces USING gin (name gin_trgm_ops);
CREATE INDEX geography_cities_name_search ON geography_cities USING gin (name gin_trgm_ops);
CREATE INDEX geography_barangays_name_search ON geography_barangays USING gin (name gin_trgm_ops);
CREATE INDEX catalog_title_search ON property_listings USING gin (title gin_trgm_ops);
CREATE INDEX catalog_property_title_search ON properties USING gin (title gin_trgm_ops);
CREATE INDEX catalog_feed_recent ON property_listings (published_at DESC,id DESC) WHERE status='published';
CREATE INDEX catalog_feed_transaction ON property_listings (transaction_type,published_at DESC,id DESC) WHERE status='published';
CREATE INDEX catalog_feed_price ON property_listings (price_sort,id) WHERE status='published';
CREATE INDEX catalog_feed_price_high ON property_listings (price_sort_high,id) WHERE status='published';
CREATE INDEX catalog_feed_foreclosure ON property_listings (published_at DESC,id DESC) WHERE status='published' AND foreclosed;
CREATE UNIQUE INDEX listing_one_pending_report ON listing_reports (listing_id,reporter_id) WHERE status='pending';
CREATE VIEW geographic_places AS
 SELECT public_id,name,psgc_code,'region'::text AS level,NULL::char(26) AS parent_id,official_source_url,revision_date FROM geography_regions
 UNION ALL SELECT p.public_id,p.name,p.psgc_code,'province',r.public_id,p.official_source_url,p.revision_date FROM geography_provinces p JOIN geography_regions r ON r.id=p.region_id
 UNION ALL SELECT c.public_id,c.name,c.psgc_code,'city',COALESCE(p.public_id,r.public_id),c.official_source_url,c.revision_date FROM geography_cities c JOIN geography_regions r ON r.id=c.region_id LEFT JOIN geography_provinces p ON p.id=c.province_id
 UNION ALL SELECT b.public_id,b.name,b.psgc_code,'barangay',c.public_id,b.official_source_url,b.revision_date FROM geography_barangays b JOIN geography_cities c ON c.id=b.city_id;
CREATE TRIGGER price_history_immutable BEFORE UPDATE OR DELETE ON listing_price_history FOR EACH ROW EXECUTE FUNCTION prevent_audit_mutation();
CREATE TRIGGER status_history_immutable BEFORE UPDATE OR DELETE ON listing_status_history FOR EACH ROW EXECUTE FUNCTION prevent_audit_mutation();
SQL);
        app(CatalogConfiguration::class)->sync();
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS geographic_places');
        DB::statement('DROP TABLE IF EXISTS property_feature_values');
        DB::statement('DROP TABLE IF EXISTS catalog_bulk_batches');
        DB::statement('DROP TABLE IF EXISTS listing_reports');
        DB::statement('DROP TABLE IF EXISTS acquired_asset_inventory');
        DB::statement('DROP TABLE IF EXISTS auction_schedules');
        DB::statement('DROP TABLE IF EXISTS auctions');
        DB::statement('DROP TABLE IF EXISTS listing_verifications');
        DB::statement('DROP TABLE IF EXISTS listing_contacts');
        DB::statement('DROP TABLE IF EXISTS listing_status_history');
        DB::statement('DROP TABLE IF EXISTS listing_price_history');
        DB::statement('DROP TABLE IF EXISTS property_listings');
        DB::statement('DROP TABLE IF EXISTS property_media');
        DB::statement('DROP TABLE IF EXISTS property_locations');
        DB::statement('DROP TABLE IF EXISTS properties');
        DB::statement('DROP TABLE IF EXISTS property_features');
        DB::statement('DROP TABLE IF EXISTS property_sources');
        DB::statement('DROP TABLE IF EXISTS property_types');
        DB::statement('DROP TABLE IF EXISTS geography_barangays');
        DB::statement('DROP TABLE IF EXISTS geography_cities');
        DB::statement('DROP TABLE IF EXISTS geography_provinces');
        DB::statement('DROP TABLE IF EXISTS geography_regions');
        DB::statement('DROP FUNCTION IF EXISTS catalog_ulid()');
    }
};

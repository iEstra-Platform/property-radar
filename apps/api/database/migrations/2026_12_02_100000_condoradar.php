<?php

use App\Modules\Identity\Application\IdentityConfiguration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE condo_developers (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 name VARCHAR(180) NOT NULL, slug VARCHAR(220) NOT NULL UNIQUE, official_website TEXT, description TEXT, status VARCHAR(24) NOT NULL DEFAULT 'active' CHECK(status IN ('active','inactive','unverified'))
);
CREATE TABLE condo_developments (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 developer_id BIGINT NOT NULL REFERENCES condo_developers(id) ON DELETE RESTRICT, name VARCHAR(200) NOT NULL, slug VARCHAR(240) NOT NULL UNIQUE,
 city_id BIGINT REFERENCES geography_cities(id) ON DELETE RESTRICT, address TEXT, public_point geometry(Point,4326), coordinate_precision VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(coordinate_precision IN ('unknown','approximate','exact')),
 description TEXT, claimed_tower_count SMALLINT CHECK(claimed_tower_count >= 0), verified_tower_count SMALLINT CHECK(verified_tower_count >= 0), claimed_unit_count INTEGER CHECK(claimed_unit_count >= 0), verified_unit_count INTEGER CHECK(verified_unit_count >= 0),
 announced_at DATE, launch_at DATE, construction_started_at DATE, target_turnover_at DATE, actual_turnover_at DATE,
 status VARCHAR(32) NOT NULL DEFAULT 'unknown' CHECK(status IN ('announced','upcoming_launch','pre_selling','under_construction','completed','ready_for_occupancy','turnover_ongoing','operational','cancelled','unknown')),
 status_source_id BIGINT, is_published BOOLEAN NOT NULL DEFAULT FALSE, last_verified_at TIMESTAMPTZ
);
CREATE TABLE condo_towers (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, name VARCHAR(140) NOT NULL, status VARCHAR(32) NOT NULL DEFAULT 'unknown' CHECK(status IN ('announced','upcoming_launch','pre_selling','under_construction','completed','ready_for_occupancy','turnover_ongoing','operational','cancelled','unknown')),
 launch_at DATE, construction_started_at DATE, target_turnover_at DATE, actual_turnover_at DATE, UNIQUE(development_id,name)
);
CREATE TABLE condo_development_phases (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, tower_id BIGINT REFERENCES condo_towers(id) ON DELETE RESTRICT, name VARCHAR(140) NOT NULL, status VARCHAR(32) NOT NULL DEFAULT 'unknown' CHECK(status IN ('announced','upcoming_launch','pre_selling','under_construction','completed','ready_for_occupancy','turnover_ongoing','operational','cancelled','unknown')),
 target_turnover_at DATE, actual_turnover_at DATE, UNIQUE(development_id,tower_id,name)
);
CREATE TABLE condo_unit_types (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, tower_id BIGINT REFERENCES condo_towers(id) ON DELETE RESTRICT, name VARCHAR(140) NOT NULL, bedrooms SMALLINT CHECK(bedrooms BETWEEN 0 AND 100), bathrooms NUMERIC(4,1) CHECK(bathrooms BETWEEN 0 AND 100), floor_area_sqm NUMERIC(10,2) CHECK(floor_area_sqm >= 0), layout_description TEXT, UNIQUE(development_id,tower_id,name)
);
CREATE TABLE condo_units (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 unit_type_id BIGINT NOT NULL REFERENCES condo_unit_types(id) ON DELETE RESTRICT, tower_id BIGINT NOT NULL REFERENCES condo_towers(id) ON DELETE RESTRICT, unit_reference VARCHAR(100) NOT NULL, floor_label VARCHAR(40), source_reference TEXT NOT NULL, verified_at TIMESTAMPTZ, UNIQUE(tower_id,unit_reference)
);
CREATE TABLE condo_amenities (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), name VARCHAR(120) NOT NULL UNIQUE);
CREATE TABLE condo_development_amenities (development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, amenity_id BIGINT NOT NULL REFERENCES condo_amenities(id) ON DELETE RESTRICT, claim_type VARCHAR(16) NOT NULL CHECK(claim_type IN ('marketing','verified')), source_url TEXT NOT NULL, verified_at TIMESTAMPTZ, PRIMARY KEY(development_id,amenity_id));
CREATE TABLE condo_sources (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), name VARCHAR(180) NOT NULL, url TEXT NOT NULL, source_type VARCHAR(24) NOT NULL CHECK(source_type IN ('developer','government','news','other')), reuse_authorization TEXT NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE);
ALTER TABLE condo_developments ADD CONSTRAINT condo_development_source_fk FOREIGN KEY(status_source_id) REFERENCES condo_sources(id) ON DELETE RESTRICT;
CREATE TABLE condo_source_references (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, development_id BIGINT REFERENCES condo_developments(id) ON DELETE RESTRICT, resource_type VARCHAR(32) NOT NULL, resource_id BIGINT NOT NULL, source_url TEXT NOT NULL, claim_type VARCHAR(16) NOT NULL CHECK(claim_type IN ('marketing','verified')), effective_at DATE, verified_at TIMESTAMPTZ, notes TEXT);
CREATE INDEX condo_source_resource_idx ON condo_source_references(resource_type,resource_id,id);
CREATE TABLE condo_project_media (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, object_key TEXT NOT NULL, thumbnail_key TEXT, alt VARCHAR(180) NOT NULL, reuse_authorization TEXT NOT NULL, source_url TEXT, status VARCHAR(24) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','ready','failed','removed')), sort_order SMALLINT NOT NULL DEFAULT 0);
CREATE TABLE condo_project_documents (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, title VARCHAR(180) NOT NULL, document_type VARCHAR(32) NOT NULL CHECK(document_type IN ('brochure','license_to_sell','permit','floor_plan','other')), document_url TEXT NOT NULL, source_id BIGINT REFERENCES condo_sources(id) ON DELETE RESTRICT, published_at DATE, verified_at TIMESTAMPTZ, claim_type VARCHAR(16) NOT NULL DEFAULT 'marketing' CHECK(claim_type IN ('marketing','verified')));
CREATE TABLE condo_license_to_sell_records (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, license_number VARCHAR(100), issuing_authority VARCHAR(180) NOT NULL, document_id BIGINT REFERENCES condo_project_documents(id) ON DELETE RESTRICT, issued_at DATE, status VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(status IN ('unknown','submitted','verified','rejected','expired')), verified_at TIMESTAMPTZ, verification_source_url TEXT);
CREATE TABLE condo_construction_updates (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, tower_id BIGINT REFERENCES condo_towers(id) ON DELETE RESTRICT, source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, update_date DATE NOT NULL, summary VARCHAR(1000) NOT NULL, progress_percent NUMERIC(5,2) CHECK(progress_percent BETWEEN 0 AND 100), verified_at TIMESTAMPTZ, CHECK(verified_at IS NULL OR progress_percent IS NOT NULL));
CREATE TABLE condo_turnover_schedules (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, tower_id BIGINT REFERENCES condo_towers(id) ON DELETE RESTRICT, phase_id BIGINT REFERENCES condo_development_phases(id) ON DELETE RESTRICT, target_date DATE, actual_date DATE, status VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(status IN ('unknown','scheduled','ongoing','completed','delayed')), source_id BIGINT REFERENCES condo_sources(id) ON DELETE RESTRICT, verified_at TIMESTAMPTZ);
CREATE TABLE condo_offers (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), unit_type_id BIGINT NOT NULL REFERENCES condo_unit_types(id) ON DELETE RESTRICT, unit_id BIGINT REFERENCES condo_units(id) ON DELETE RESTRICT, property_listing_id BIGINT REFERENCES property_listings(id) ON DELETE RESTRICT, source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, title VARCHAR(180) NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(status IN ('available','reserved','sold','withdrawn','unknown')), price_minor BIGINT CHECK(price_minor BETWEEN 0 AND 900000000000000), currency CHAR(3) NOT NULL DEFAULT 'PHP' CHECK(currency='PHP'), effective_at DATE, verified_at TIMESTAMPTZ, source_url TEXT NOT NULL, CHECK(unit_id IS NULL OR unit_type_id IS NOT NULL));
CREATE INDEX condo_offers_available_idx ON condo_offers(unit_type_id,status,price_minor) WHERE status='available';
CREATE INDEX condo_offers_listing_idx ON condo_offers(property_listing_id) WHERE property_listing_id IS NOT NULL;
CREATE TABLE condo_promotions (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, offer_id BIGINT REFERENCES condo_offers(id) ON DELETE RESTRICT, title VARCHAR(180) NOT NULL, details TEXT, valid_from DATE, valid_until DATE, source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, source_url TEXT NOT NULL, verified_at TIMESTAMPTZ, CHECK(valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from));
CREATE TABLE condo_payment_schedules (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), offer_id BIGINT NOT NULL REFERENCES condo_offers(id) ON DELETE RESTRICT, total_contract_price_minor BIGINT CHECK(total_contract_price_minor BETWEEN 0 AND 900000000000000), reservation_fee_minor BIGINT CHECK(reservation_fee_minor BETWEEN 0 AND 900000000000000), required_equity_minor BIGINT CHECK(required_equity_minor BETWEEN 0 AND 900000000000000), equity_period_months SMALLINT CHECK(equity_period_months BETWEEN 0 AND 600), monthly_equity_minor BIGINT CHECK(monthly_equity_minor BETWEEN 0 AND 900000000000000), remaining_balance_minor BIGINT CHECK(remaining_balance_minor BETWEEN 0 AND 900000000000000), financing_method VARCHAR(40), disclosed_fees JSONB NOT NULL DEFAULT '[]', promotion_valid_until DATE, source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, source_url TEXT NOT NULL, effective_at DATE NOT NULL, verified_at TIMESTAMPTZ, superseded_at TIMESTAMPTZ);
CREATE OR REPLACE FUNCTION protect_condo_payment_schedule() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN
 IF TG_OP='DELETE' THEN RAISE EXCEPTION 'Condominium payment schedules are historical records'; END IF;
 IF OLD.superseded_at IS NOT NULL OR NEW.superseded_at IS NULL OR (to_jsonb(NEW)-'superseded_at'-'updated_at') IS DISTINCT FROM (to_jsonb(OLD)-'superseded_at'-'updated_at') THEN RAISE EXCEPTION 'Create a new version instead of editing a payment schedule'; END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER condo_payment_schedule_history BEFORE UPDATE OR DELETE ON condo_payment_schedules FOR EACH ROW EXECUTE FUNCTION protect_condo_payment_schedule();
CREATE INDEX condo_payment_offer_idx ON condo_payment_schedules(offer_id,effective_at DESC,id DESC);
CREATE TABLE condo_offer_price_history (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), offer_id BIGINT NOT NULL REFERENCES condo_offers(id) ON DELETE RESTRICT, price_minor BIGINT CHECK(price_minor BETWEEN 0 AND 900000000000000), currency CHAR(3) NOT NULL DEFAULT 'PHP', source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, effective_at DATE NOT NULL, recorded_at TIMESTAMPTZ NOT NULL DEFAULT NOW());
CREATE INDEX condo_offer_price_history_idx ON condo_offer_price_history(offer_id,recorded_at DESC,id DESC);
CREATE TABLE condo_inventory_snapshots (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), unit_type_id BIGINT NOT NULL REFERENCES condo_unit_types(id) ON DELETE RESTRICT, available_count INTEGER CHECK(available_count >= 0), source_id BIGINT NOT NULL REFERENCES condo_sources(id) ON DELETE RESTRICT, observed_at TIMESTAMPTZ NOT NULL, verified_at TIMESTAMPTZ);
CREATE INDEX condo_inventory_latest_idx ON condo_inventory_snapshots(unit_type_id,observed_at DESC,id DESC);
CREATE TABLE condo_development_status_history (id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, tower_id BIGINT REFERENCES condo_towers(id) ON DELETE RESTRICT, phase_id BIGINT REFERENCES condo_development_phases(id) ON DELETE RESTRICT, previous_status VARCHAR(32), status VARCHAR(32) NOT NULL, source_id BIGINT REFERENCES condo_sources(id) ON DELETE RESTRICT, reason VARCHAR(500) NOT NULL, actor_id BIGINT REFERENCES users(id) ON DELETE RESTRICT, recorded_at TIMESTAMPTZ NOT NULL DEFAULT NOW());
CREATE INDEX condo_status_history_idx ON condo_development_status_history(development_id,recorded_at DESC,id DESC);
CREATE TABLE condo_development_summaries (development_id BIGINT PRIMARY KEY REFERENCES condo_developments(id) ON DELETE RESTRICT, min_verified_price_minor BIGINT, max_verified_price_minor BIGINT, min_verified_monthly_equity_minor BIGINT, available_unit_type_count INTEGER NOT NULL DEFAULT 0, latest_verified_construction_at DATE, turnover_summary VARCHAR(180), refreshed_at TIMESTAMPTZ NOT NULL DEFAULT NOW());
CREATE TABLE saved_development_references (user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, development_id BIGINT NOT NULL REFERENCES condo_developments(id) ON DELETE RESTRICT, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), PRIMARY KEY(user_id,development_id));
CREATE INDEX saved_development_user_cursor_idx ON saved_development_references(user_id,created_at DESC,development_id DESC);
CREATE INDEX condo_development_public_feed_idx ON condo_developments(status,city_id,id DESC) WHERE is_published;
CREATE INDEX condo_development_name_search ON condo_developments USING gin(name gin_trgm_ops);
CREATE INDEX condo_developer_name_search ON condo_developers USING gin(name gin_trgm_ops);
CREATE INDEX condo_tower_development_idx ON condo_towers(development_id,status,id);
CREATE INDEX condo_phase_development_idx ON condo_development_phases(development_id,status,id);
CREATE INDEX condo_unit_type_development_idx ON condo_unit_types(development_id,tower_id,id);
CREATE INDEX condo_construction_update_idx ON condo_construction_updates(development_id,update_date DESC,id DESC);
CREATE INDEX condo_turnover_idx ON condo_turnover_schedules(development_id,target_date,id);
CREATE INDEX condo_document_idx ON condo_project_documents(development_id,document_type,id);
CREATE INDEX condo_public_point_gist ON condo_developments USING gist(public_point);
CREATE TRIGGER condo_offer_price_history_immutable BEFORE UPDATE OR DELETE ON condo_offer_price_history FOR EACH ROW EXECUTE FUNCTION prevent_audit_mutation();
CREATE TRIGGER condo_development_status_history_immutable BEFORE UPDATE OR DELETE ON condo_development_status_history FOR EACH ROW EXECUTE FUNCTION prevent_audit_mutation();
SQL);
        app(IdentityConfiguration::class)->sync();
        DB::statement("INSERT INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE r.key IN ('platform-owner','platform-administrator','content-administrator') AND p.key IN ('condo.read','condo.manage','condo.verify') ON CONFLICT DO NOTHING");
    }

    public function down(): void
    {
        foreach (['saved_development_references', 'condo_development_status_history', 'condo_development_summaries', 'condo_inventory_snapshots', 'condo_offer_price_history', 'condo_payment_schedules', 'condo_promotions', 'condo_offers', 'condo_turnover_schedules', 'condo_construction_updates', 'condo_license_to_sell_records', 'condo_project_documents', 'condo_project_media', 'condo_source_references', 'condo_development_amenities', 'condo_amenities', 'condo_units', 'condo_unit_types', 'condo_development_phases', 'condo_towers', 'condo_developments', 'condo_developers', 'condo_sources'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
        DB::statement('DROP FUNCTION IF EXISTS protect_condo_payment_schedule()');
    }
};

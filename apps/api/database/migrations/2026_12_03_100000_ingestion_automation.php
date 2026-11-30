<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE TABLE ingestion_sources (
            id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(),
            name VARCHAR(180) NOT NULL, category VARCHAR(32) NOT NULL CHECK(category IN ('government','bank','developer','broker','licensed_api','partner','other')),
            official_url TEXT NOT NULL, source_owner VARCHAR(180), adapter_type VARCHAR(24) NOT NULL CHECK(adapter_type IN ('rest','rss','html','pdf','excel','csv','partner_webhook','browser')),
            access_method VARCHAR(32) NOT NULL CHECK(access_method IN ('public','partner_api','partner_feed','manual_upload','authorized_browser')),
            reuse_permission_status VARCHAR(24) NOT NULL DEFAULT 'pending' CHECK(reuse_permission_status IN ('pending','authorized','denied','expired')),
            permission_evidence_url TEXT, permission_reviewed_at TIMESTAMPTZ, allowed_data_scope JSONB NOT NULL DEFAULT '[]'::jsonb,
            collection_frequency_minutes INTEGER NOT NULL DEFAULT 1440 CHECK(collection_frequency_minutes BETWEEN 15 AND 43200),
            rate_limit_requests INTEGER NOT NULL DEFAULT 1 CHECK(rate_limit_requests BETWEEN 1 AND 600), rate_limit_window_seconds INTEGER NOT NULL DEFAULT 60 CHECK(rate_limit_window_seconds BETWEEN 1 AND 86400),
            enabled BOOLEAN NOT NULL DEFAULT FALSE, paused_at TIMESTAMPTZ, adapter_config JSONB NOT NULL DEFAULT '{}'::jsonb,
            authentication_config_reference VARCHAR(180), etag VARCHAR(500), last_modified VARCHAR(500), checkpoint JSONB NOT NULL DEFAULT '{}'::jsonb,
            next_run_at TIMESTAMPTZ, last_successful_run_at TIMESTAMPTZ, last_failed_run_at TIMESTAMPTZ, last_content_change_at TIMESTAMPTZ,
            health_status VARCHAR(24) NOT NULL DEFAULT 'unknown' CHECK(health_status IN ('unknown','healthy','degraded','failing','paused','disabled')),
            circuit_open_until TIMESTAMPTZ, consecutive_failures SMALLINT NOT NULL DEFAULT 0 CHECK(consecutive_failures >= 0),
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )");
        DB::statement('CREATE INDEX ingestion_sources_schedule_idx ON ingestion_sources(enabled,next_run_at,id) WHERE enabled=TRUE');
        DB::statement('CREATE INDEX ingestion_sources_health_idx ON ingestion_sources(health_status,updated_at DESC,id)');

        DB::statement("CREATE TABLE ingestion_runs (
            id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), source_id BIGINT NOT NULL REFERENCES ingestion_sources(id) ON DELETE RESTRICT,
            status VARCHAR(24) NOT NULL CHECK(status IN ('queued','running','completed','partial','failed','cancelled')),
            trigger_type VARCHAR(16) NOT NULL CHECK(trigger_type IN ('schedule','manual','retry','webhook')), request_id VARCHAR(100),
            started_at TIMESTAMPTZ, completed_at TIMESTAMPTZ, heartbeat_at TIMESTAMPTZ, checkpoint JSONB NOT NULL DEFAULT '{}'::jsonb,
            records_seen INTEGER NOT NULL DEFAULT 0 CHECK(records_seen >= 0), records_changed INTEGER NOT NULL DEFAULT 0 CHECK(records_changed >= 0), records_rejected INTEGER NOT NULL DEFAULT 0 CHECK(records_rejected >= 0),
            error_code VARCHAR(80), safe_error_message VARCHAR(500), retry_of BIGINT REFERENCES ingestion_runs(id) ON DELETE RESTRICT,
            created_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )");
        DB::statement('CREATE INDEX ingestion_runs_source_time_idx ON ingestion_runs(source_id,created_at DESC,id DESC)');
        DB::statement('CREATE INDEX ingestion_runs_status_time_idx ON ingestion_runs(status,created_at DESC,id DESC)');

        DB::statement("CREATE TABLE ingestion_raw_records (
            id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), source_id BIGINT NOT NULL REFERENCES ingestion_sources(id) ON DELETE RESTRICT,
            run_id BIGINT NOT NULL REFERENCES ingestion_runs(id) ON DELETE RESTRICT, source_record_id VARCHAR(240), source_url TEXT NOT NULL,
            collected_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), source_effective_at DATE, content_hash CHAR(64) NOT NULL, extractor_version VARCHAR(80) NOT NULL,
            payload JSONB, document_object_key TEXT, media_type VARCHAR(120), byte_size INTEGER NOT NULL DEFAULT 0 CHECK(byte_size BETWEEN 0 AND 10485760),
            processing_status VARCHAR(24) NOT NULL DEFAULT 'captured' CHECK(processing_status IN ('captured','extracted','rejected','review','expired')),
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(source_id,content_hash)
        )");
        DB::statement('CREATE INDEX ingestion_raw_status_idx ON ingestion_raw_records(processing_status,collected_at DESC,id DESC)');
        DB::statement('CREATE INDEX ingestion_raw_source_id_idx ON ingestion_raw_records(source_id,source_record_id) WHERE source_record_id IS NOT NULL');
        DB::statement('CREATE INDEX ingestion_raw_run_idx ON ingestion_raw_records(run_id,id)');

        DB::statement("CREATE TABLE ingestion_candidates (
            id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), raw_record_id BIGINT NOT NULL REFERENCES ingestion_raw_records(id) ON DELETE RESTRICT,
            domain VARCHAR(16) NOT NULL CHECK(domain IN ('property','condo')), candidate_type VARCHAR(40) NOT NULL, normalized_payload JSONB NOT NULL,
            extraction_confidence NUMERIC(5,4) NOT NULL CHECK(extraction_confidence BETWEEN 0 AND 1), extractor_version VARCHAR(80) NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'pending_review' CHECK(status IN ('pending_review','approved','rejected','published','conflict','duplicate')),
            review_reason VARCHAR(500), reviewed_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, reviewed_at TIMESTAMPTZ,
            target_resource_type VARCHAR(40), target_resource_id BIGINT, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )");
        DB::statement('CREATE INDEX ingestion_candidates_review_idx ON ingestion_candidates(status,created_at DESC,id DESC)');
        DB::statement('CREATE INDEX ingestion_candidates_domain_idx ON ingestion_candidates(domain,candidate_type,status,id)');

        DB::statement('CREATE TABLE ingestion_field_provenance (
            id BIGSERIAL PRIMARY KEY, candidate_id BIGINT NOT NULL REFERENCES ingestion_candidates(id) ON DELETE RESTRICT, field_path VARCHAR(180) NOT NULL,
            evidence_text VARCHAR(1200) NOT NULL, evidence_url TEXT NOT NULL, source_effective_at DATE, confidence NUMERIC(5,4) NOT NULL CHECK(confidence BETWEEN 0 AND 1),
            extractor_version VARCHAR(80) NOT NULL, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(candidate_id,field_path)
        )');
        DB::statement('CREATE INDEX ingestion_provenance_candidate_idx ON ingestion_field_provenance(candidate_id,id)');

        DB::statement("CREATE TABLE ingestion_duplicate_candidates (
            id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), left_candidate_id BIGINT NOT NULL REFERENCES ingestion_candidates(id) ON DELETE RESTRICT,
            right_candidate_id BIGINT NOT NULL REFERENCES ingestion_candidates(id) ON DELETE RESTRICT, matching_stage VARCHAR(24) NOT NULL CHECK(matching_stage IN ('source_id','exact','location_project','similarity')),
            similarity NUMERIC(5,4), status VARCHAR(16) NOT NULL DEFAULT 'open' CHECK(status IN ('open','same','different','merged')),
            reviewed_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, reviewed_at TIMESTAMPTZ, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), CHECK(left_candidate_id < right_candidate_id), UNIQUE(left_candidate_id,right_candidate_id)
        )");
        DB::statement('CREATE INDEX ingestion_duplicate_review_idx ON ingestion_duplicate_candidates(status,created_at DESC,id DESC)');
        DB::statement("CREATE TABLE ingestion_conflicts (
            id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), candidate_id BIGINT NOT NULL REFERENCES ingestion_candidates(id) ON DELETE RESTRICT,
            target_resource_type VARCHAR(40), target_resource_id BIGINT, field_path VARCHAR(180) NOT NULL, current_value JSONB, proposed_value JSONB NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'open' CHECK(status IN ('open','accepted','rejected')), reason VARCHAR(500), reviewed_by BIGINT REFERENCES users(id) ON DELETE RESTRICT,
            reviewed_at TIMESTAMPTZ, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )");
        DB::statement('CREATE INDEX ingestion_conflict_review_idx ON ingestion_conflicts(status,created_at DESC,id DESC)');

        DB::statement("CREATE TABLE ingestion_ai_budgets (
            id BIGSERIAL PRIMARY KEY, period VARCHAR(8) NOT NULL CHECK(period IN ('day','month')), provider VARCHAR(80) NOT NULL, model VARCHAR(120) NOT NULL,
            max_requests INTEGER NOT NULL CHECK(max_requests >= 0), max_tokens BIGINT NOT NULL CHECK(max_tokens >= 0), max_estimated_cost_minor BIGINT NOT NULL CHECK(max_estimated_cost_minor >= 0),
            enabled BOOLEAN NOT NULL DEFAULT FALSE, updated_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(period,provider,model)
        )");
        DB::statement("CREATE TABLE ingestion_ai_usage (
            id BIGSERIAL PRIMARY KEY, provider VARCHAR(80) NOT NULL, model VARCHAR(120) NOT NULL, request_count INTEGER NOT NULL DEFAULT 1 CHECK(request_count >= 0),
            input_tokens BIGINT NOT NULL DEFAULT 0 CHECK(input_tokens >= 0), output_tokens BIGINT NOT NULL DEFAULT 0 CHECK(output_tokens >= 0), estimated_cost_minor BIGINT NOT NULL DEFAULT 0 CHECK(estimated_cost_minor >= 0),
            duration_ms INTEGER NOT NULL DEFAULT 0 CHECK(duration_ms >= 0), status VARCHAR(16) NOT NULL CHECK(status IN ('success','failed','blocked_budget')),
            candidate_id BIGINT REFERENCES ingestion_candidates(id) ON DELETE RESTRICT, occurred_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )");
        DB::statement('CREATE INDEX ingestion_ai_usage_time_idx ON ingestion_ai_usage(occurred_at DESC,id DESC)');
        DB::statement('CREATE INDEX ingestion_ai_usage_provider_idx ON ingestion_ai_usage(provider,model,occurred_at DESC,id DESC)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_ingestion_history_mutation() RETURNS trigger AS $$
            BEGIN RAISE EXCEPTION 'ingestion evidence and AI usage are append only'; END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER ingestion_raw_immutable BEFORE UPDATE OR DELETE ON ingestion_raw_records FOR EACH ROW EXECUTE FUNCTION reject_ingestion_history_mutation();
            CREATE TRIGGER ingestion_provenance_immutable BEFORE UPDATE OR DELETE ON ingestion_field_provenance FOR EACH ROW EXECUTE FUNCTION reject_ingestion_history_mutation();
            CREATE TRIGGER ingestion_ai_usage_immutable BEFORE UPDATE OR DELETE ON ingestion_ai_usage FOR EACH ROW EXECUTE FUNCTION reject_ingestion_history_mutation();
        SQL);
    }

    public function down(): void
    {
        foreach (['ingestion_ai_usage', 'ingestion_ai_budgets', 'ingestion_conflicts', 'ingestion_duplicate_candidates', 'ingestion_field_provenance', 'ingestion_candidates', 'ingestion_raw_records', 'ingestion_runs', 'ingestion_sources'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table} CASCADE");
        }
        DB::statement('DROP FUNCTION IF EXISTS reject_ingestion_history_mutation()');
    }
};

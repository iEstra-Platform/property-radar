<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE reporting_exports (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(),
 requested_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 report_key VARCHAR(40) NOT NULL CHECK(report_key IN ('transactions','failed-payments','outstanding-invoices')),
 filters JSONB NOT NULL DEFAULT '{}'::jsonb,
 status VARCHAR(16) NOT NULL DEFAULT 'queued' CHECK(status IN ('queued','running','completed','failed','expired')),
 object_key TEXT, failure_code VARCHAR(80), started_at TIMESTAMPTZ, completed_at TIMESTAMPTZ, expires_at TIMESTAMPTZ,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX reporting_exports_owner_idx ON reporting_exports(requested_by,created_at DESC,id DESC);
CREATE INDEX reporting_exports_expiry_idx ON reporting_exports(status,expires_at,id);
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS reporting_exports');
    }
};

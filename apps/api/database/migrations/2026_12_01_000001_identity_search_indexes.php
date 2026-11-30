<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE UNIQUE INDEX users_email_case_unique ON users (lower(email))');
        DB::statement('CREATE INDEX users_name_search ON users USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX users_email_search ON users USING gin (email gin_trgm_ops)');
        DB::statement('CREATE INDEX organizations_name_search ON organizations USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX audit_action_search ON audit_events USING gin (action gin_trgm_ops)');
    }

    public function down(): void
    {
        foreach (['users_email_case_unique', 'users_name_search', 'users_email_search', 'organizations_name_search', 'audit_action_search'] as $index) {
            DB::statement('DROP INDEX IF EXISTS '.$index);
        }
    }
};

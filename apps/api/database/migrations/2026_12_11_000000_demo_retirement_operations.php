<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_retirement_operations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('batch_id')->constrained('demo_seed_batches')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('operation_key', 120)->unique();
            $table->string('target_profile', 24)->nullable();
            $table->unsignedBigInteger('target_seed')->nullable();
            $table->ulid('replacement_batch_id')->nullable()->unique();
            $table->timestampTz('created_at');
        });

        Schema::create('demo_retirement_operation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('operation_id')->constrained('demo_retirement_operations')->restrictOnDelete();
            $table->string('event', 32);
            $table->string('domain', 48)->nullable();
            $table->jsonb('outcome')->default('{}');
            $table->timestampTz('created_at');
            $table->index(['operation_id', 'id']);
        });

        DB::unprepared("CREATE OR REPLACE FUNCTION reject_demo_operation_history_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Demo operation history is append-only'; END; $$");
        DB::unprepared('DROP TRIGGER IF EXISTS demo_retirement_operations_append_only ON demo_retirement_operations');
        DB::unprepared('DROP TRIGGER IF EXISTS demo_retirement_operation_events_append_only ON demo_retirement_operation_events');
        DB::unprepared('CREATE TRIGGER demo_retirement_operations_append_only BEFORE UPDATE OR DELETE ON demo_retirement_operations FOR EACH ROW EXECUTE FUNCTION reject_demo_operation_history_mutation()');
        DB::unprepared('CREATE TRIGGER demo_retirement_operation_events_append_only BEFORE UPDATE OR DELETE ON demo_retirement_operation_events FOR EACH ROW EXECUTE FUNCTION reject_demo_operation_history_mutation()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS demo_retirement_operation_events_append_only ON demo_retirement_operation_events');
        DB::unprepared('DROP TRIGGER IF EXISTS demo_retirement_operations_append_only ON demo_retirement_operations');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_demo_operation_history_mutation()');
        Schema::dropIfExists('demo_retirement_operation_events');
        Schema::dropIfExists('demo_retirement_operations');
    }
};

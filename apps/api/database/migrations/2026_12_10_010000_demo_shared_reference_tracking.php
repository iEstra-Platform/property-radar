<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_seed_records', function (Blueprint $table) {
            $table->dropUnique(['resource', 'record_id']);
            $table->unique(['batch_id', 'resource', 'record_id']);
        });
        DB::statement('CREATE UNIQUE INDEX demo_seed_records_owned_unique ON demo_seed_records (resource, record_id) WHERE created_by_batch');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX demo_seed_records_owned_unique');
        Schema::table('demo_seed_records', function (Blueprint $table) {
            $table->dropUnique(['batch_id', 'resource', 'record_id']);
            $table->unique(['resource', 'record_id']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_seed_batches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('profile', 24);
            $table->unsignedBigInteger('random_seed');
            $table->string('generator_version', 40);
            $table->date('reference_date');
            $table->string('status', 24)->index();
            $table->jsonb('counts')->default('{}');
            $table->text('failure')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();
        });
        Schema::create('demo_seed_records', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('batch_id')->constrained('demo_seed_batches')->restrictOnDelete();
            $table->string('resource', 80);
            $table->string('record_id', 120);
            $table->boolean('created_by_batch')->default(true);
            $table->timestampTz('removed_at')->nullable();
            $table->unique(['resource', 'record_id']);
            $table->index(['batch_id', 'resource']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_seed_records');
        Schema::dropIfExists('demo_seed_batches');
    }
};

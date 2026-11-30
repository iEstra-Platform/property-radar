<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE properties ADD COLUMN revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0)');
        DB::statement('ALTER TABLE property_listings ADD COLUMN verified_property_revision BIGINT');
        DB::statement('ALTER TABLE listing_verifications ADD COLUMN property_revision BIGINT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE listing_verifications DROP COLUMN property_revision');
        DB::statement('ALTER TABLE property_listings DROP COLUMN verified_property_revision');
        DB::statement('ALTER TABLE properties DROP COLUMN revision');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE property_listings ADD COLUMN rental_period VARCHAR(12) CHECK (rental_period IS NULL OR (transaction_type = 'rent' AND rental_period IN ('day','week','month','year')))");
    }

    public function down(): void
    {
        throw new RuntimeException('Rental-period rollback requires a reviewed, data-preserving migration.');
    }
};

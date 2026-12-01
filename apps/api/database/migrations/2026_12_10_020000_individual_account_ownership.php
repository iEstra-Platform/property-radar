<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE organization_business_profiles ALTER COLUMN organization_id DROP NOT NULL;
ALTER TABLE organization_business_profiles ADD COLUMN owner_user_id BIGINT REFERENCES users(id) ON DELETE RESTRICT;
ALTER TABLE organization_business_profiles ADD COLUMN business_type VARCHAR(24) CHECK (business_type IN ('brokerage','developer','service-provider'));
CREATE UNIQUE INDEX business_profile_account_owner_idx ON organization_business_profiles(owner_user_id) WHERE owner_user_id IS NOT NULL;
ALTER TABLE property_listings ADD COLUMN contact_user_id BIGINT REFERENCES users(id) ON DELETE RESTRICT;
CREATE INDEX property_listing_contact_user_idx ON property_listings(contact_user_id,id) WHERE contact_user_id IS NOT NULL;
ALTER TABLE property_inquiries ALTER COLUMN recipient_organization_id DROP NOT NULL;
ALTER TABLE property_inquiries ADD COLUMN recipient_user_id BIGINT REFERENCES users(id) ON DELETE RESTRICT;
CREATE INDEX property_inquiry_recipient_cursor_idx ON property_inquiries(recipient_user_id,created_at DESC,id DESC) WHERE recipient_user_id IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        // Account-owned and legacy records must not be destroyed by rollback.
        throw new RuntimeException('Account ownership migration requires a reviewed data-preserving rollback.');
    }
};

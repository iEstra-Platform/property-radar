<?php

namespace Tests\Feature;

use App\Modules\Catalog\Application\CatalogTaxonomy;
use App\Modules\Catalog\Application\ListingWriter;
use App\Modules\Catalog\Application\PropertyWriter;
use App\Modules\Geography\Application\Places;
use App\Modules\Identity\Infrastructure\User;
use App\Modules\Marketplace\Infrastructure\PropertyInquiryReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use InteractsWithIdentity, RefreshDatabase;

    private const PASSWORD = 'Fixture-password-123!';

    private User $owner;

    private User $reviewer;

    private string $city;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withCredentials();
        $this->withHeader('Origin', 'http://localhost:8080');
        $this->owner = $this->person('platform-owner');
        $this->login($this->owner, true);
        $this->reviewer = $this->person('content-administrator', ['two_factor_confirmed_at' => now()]);
        $region = app(Places::class)->save($this->owner, ['name' => 'Explicit marketplace fixture region', 'level' => 'region', 'reason' => 'Isolated marketplace fixture']);
        $this->city = app(Places::class)->save($this->owner, ['name' => 'Explicit marketplace fixture city', 'level' => 'city', 'parent_id' => $region, 'reason' => 'Isolated marketplace fixture']);
        $this->source = app(CatalogTaxonomy::class)->save($this->owner, 'sources', ['name' => 'Explicit marketplace fixture source', 'website_url' => 'https://example.com', 'reuse_authorization' => 'Fixture-only source authorization evidence, not a real source.', 'active' => true, 'reason' => 'Isolated marketplace fixture']);
    }

    private function organization(string $name = 'Explicit fixture brokerage', string $type = 'brokerage', ?User $owner = null): string
    {
        $owner ??= $this->owner;
        $id = strtolower((string) Str::ulid());
        $internal = DB::table('organizations')->insertGetId(['public_id' => $id, 'name' => $name, 'type' => $type, 'owner_id' => $owner->id, 'status' => 'active', 'verification_status' => 'verified', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organization_members')->insert(['organization_id' => $internal, 'user_id' => $owner->id, 'role' => 'owner', 'created_at' => now()]);

        return $id;
    }

    private function listing(User $contact): string
    {
        $property = app(PropertyWriter::class)->save($this->owner, [
            'canonical_reference' => 'fixture-'.Str::ulid(), 'title' => 'Explicit fixture property', 'property_type_id' => DB::table('property_types')->where('key', 'house-and-lot')->value('public_id'),
            'lot_area' => '120.00', 'place_id' => $this->city, 'coordinate_precision' => 'unknown', 'reason' => 'Isolated marketplace listing fixture',
        ]);
        $listing = app(ListingWriter::class)->save($this->owner, [
            'property_id' => $property, 'source_id' => $this->source, 'contact_user_id' => $contact->public_id, 'external_reference' => 'fixture-'.Str::ulid(),
            'original_url' => 'https://example.com/listing', 'title' => 'Explicit fixture brokerage listing', 'transaction_type' => 'sale', 'asking_price_minor' => 150000000,
            'foreclosed' => false, 'bank_acquired' => false, 'government_acquired' => false, 'resale' => true, 'distressed' => false, 'reason' => 'Isolated marketplace listing fixture',
        ]);
        app(ListingWriter::class)->transition($this->owner, $listing, 'pending_verification', 'Submit explicit listing fixture for review');
        app(ListingWriter::class)->verify($this->reviewer, $listing, 'verified', 'https://example.com/listing', 'Independently check explicit listing fixture');
        app(ListingWriter::class)->transition($this->owner, $listing, 'published', 'Publish explicit listing fixture for test');

        return $listing;
    }

    public function test_inquiries_are_visible_only_to_the_explicit_recipient(): void
    {
        $contact = $this->person();
        $listing = $this->listing($contact);
        $buyer = $this->person();
        $this->postJson('/api/v1/auth/logout');
        $this->login($buyer);
        $payload = ['message' => 'I would like to ask about availability and viewing.'];
        $this->postJson('/api/v1/properties/listings/'.$listing.'/inquiries', $payload)->assertUnprocessable();
        $id = $this->postJson('/api/v1/properties/listings/'.$listing.'/inquiries', $payload + ['consent' => true])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('property_inquiries', ['public_id' => $id, 'buyer_id' => $buyer->id, 'recipient_user_id' => $contact->id, 'consent_version' => '2026-12-01-account']);
        $this->assertNotSame($payload['message'], DB::table('property_inquiries')->where('public_id', $id)->value('message'));
        $this->getJson('/api/v1/account/business/inquiries/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/account/business/inquiries/'.$id, ['status' => 'closed', 'reason' => 'Attempt unauthorized access'])->assertNotFound();
        $this->postJson('/api/v1/properties/listings/'.$listing.'/inquiries', $payload + ['consent' => true])->assertStatus(429);
        $this->postJson('/api/v1/auth/logout');
        $this->login($contact);
        $this->getJson('/api/v1/account/business/inquiries/'.$id)->assertOk()->assertJsonPath('data.buyer_email', $buyer->email);
        $this->patchJson('/api/v1/account/business/inquiries/'.$id, ['status' => 'in_progress', 'reason' => 'Begin responding to fixture inquiry'])->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'marketplace.inquiry_status_changed', 'target_id' => $id]);
        Notification::assertSentOnDemand(PropertyInquiryReceived::class);
    }

    public function test_business_profile_is_account_owned_and_requires_review(): void
    {
        $payload = ['business_type' => 'service-provider', 'display_name' => 'Explicit fixture services', 'slug' => 'explicit-fixture-services', 'description' => 'Development-only test profile.', 'website_url' => 'https://example.com', 'service_areas' => ['Cebu City'], 'categories' => ['cleaning'], 'reason' => 'Create isolated profile for review test', 'owner_user_id' => $this->reviewer->id];
        $this->putJson('/api/v1/account/business/profile', $payload)->assertOk()->assertJsonPath('data.status', 'pending_review');
        $profile = DB::table('organization_business_profiles')->where('slug', 'explicit-fixture-services')->firstOrFail();
        $this->assertSame($this->owner->id, $profile->owner_user_id);
        $this->getJson('/api/v1/marketplace/service-providers')->assertJsonCount(0, 'data');
        $this->patchJson('/api/v1/admin/marketplace/business-profiles/'.$profile->public_id.'/review', ['status' => 'published', 'reason' => 'Approve isolated fixture profile'])->assertOk();
        $this->getJson('/api/v1/marketplace/service-providers')->assertJsonPath('data.0.display_name', 'Explicit fixture services');
        $this->assertDatabaseHas('audit_events', ['action' => 'marketplace.business_profile_reviewed', 'target_id' => $profile->public_id]);
        $other = $this->person();
        $this->postJson('/api/v1/auth/logout');
        $this->login($other);
        $this->getJson('/api/v1/account/business/profile')->assertOk()->assertJsonPath('data.profile', null);
        $this->putJson('/api/v1/account/business/profile', $payload)->assertUnprocessable();
    }

    public function test_legacy_inquiry_is_preserved_without_automatically_granting_access(): void
    {
        $organization = $this->organization();
        $listing = $this->listing($this->owner);
        $buyer = $this->person();
        $legacy = DB::table('property_inquiries')->insertGetId([
            'listing_id' => DB::table('property_listings')->where('public_id', $listing)->value('id'),
            'recipient_organization_id' => DB::table('organizations')->where('public_id', $organization)->value('id'),
            'buyer_id' => $buyer->id, 'message' => encrypt('Historical consented inquiry'),
            'consent_text' => 'Legacy organization consent', 'consent_version' => 'legacy',
            'consented_at' => now(), 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $publicId = DB::table('property_inquiries')->where('id', $legacy)->value('public_id');
        $this->getJson('/api/v1/account/business/inquiries/'.$publicId)->assertNotFound();
        $this->assertDatabaseHas('property_inquiries', ['id' => $legacy, 'recipient_user_id' => null, 'consent_version' => 'legacy']);
        $legacyProfile = DB::table('organization_business_profiles')->insertGetId([
            'organization_id' => DB::table('organizations')->where('public_id', $organization)->value('id'),
            'display_name' => 'Legacy fixture profile', 'slug' => 'legacy-fixture-profile',
            'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('organization_business_profiles')->where('id', $legacyProfile)->value('public_id');
        $this->patchJson('/api/v1/admin/marketplace/business-profiles/'.$profileId.'/review', ['status' => 'published', 'reason' => 'Attempt legacy profile publication'])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/marketplace/business-profiles/'.$profileId.'/review', ['status' => 'rejected', 'reason' => 'Reject unassigned legacy profile'])->assertOk();
    }

    public function test_marketing_preferences_are_opt_in_and_withdrawable(): void
    {
        $categories = ['property_newsletter' => true, 'new_projects' => false, 'price_changes' => true, 'market_reports' => false];
        $this->putJson('/api/v1/account/marketing-consents', ['consents' => $categories, 'policy_version' => '2026-12-01'])->assertOk();
        $this->getJson('/api/v1/account/marketing-consents')->assertOk()->assertJsonPath('data.property_newsletter.subscribed', true)->assertJsonPath('data.new_projects.subscribed', false);
        $categories['property_newsletter'] = false;
        $this->putJson('/api/v1/account/marketing-consents', ['consents' => $categories, 'policy_version' => '2026-12-01'])->assertOk();
        $this->getJson('/api/v1/account/marketing-consents')->assertOk()->assertJsonPath('data.property_newsletter.subscribed', false);
        $this->assertDatabaseHas('audit_events', ['action' => 'marketing.consent_preferences_updated', 'actor_id' => $this->owner->id]);
    }
}

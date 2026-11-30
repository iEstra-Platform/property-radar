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

    private function listing(string $organization): string
    {
        $property = app(PropertyWriter::class)->save($this->owner, [
            'canonical_reference' => 'fixture-'.Str::ulid(), 'title' => 'Explicit fixture property', 'property_type_id' => DB::table('property_types')->where('key', 'house-and-lot')->value('public_id'),
            'lot_area' => '120.00', 'place_id' => $this->city, 'coordinate_precision' => 'unknown', 'reason' => 'Isolated marketplace listing fixture',
        ]);
        $listing = app(ListingWriter::class)->save($this->owner, [
            'property_id' => $property, 'source_id' => $this->source, 'organization_id' => $organization, 'external_reference' => 'fixture-'.Str::ulid(),
            'original_url' => 'https://example.com/listing', 'title' => 'Explicit fixture brokerage listing', 'transaction_type' => 'sale', 'asking_price_minor' => 150000000,
            'foreclosed' => false, 'bank_acquired' => false, 'government_acquired' => false, 'resale' => true, 'distressed' => false, 'reason' => 'Isolated marketplace listing fixture',
        ]);
        app(ListingWriter::class)->transition($this->owner, $listing, 'pending_verification', 'Submit explicit listing fixture for review');
        app(ListingWriter::class)->verify($this->reviewer, $listing, 'verified', 'https://example.com/listing', 'Independently check explicit listing fixture');
        app(ListingWriter::class)->transition($this->owner, $listing, 'published', 'Publish explicit listing fixture for test');

        return $listing;
    }

    public function test_property_inquiries_require_consent_and_are_isolated_to_recipient_organization(): void
    {
        $buyer = $this->person();
        $organization = $this->organization(owner: $buyer);
        $listing = $this->listing($organization);
        $this->postJson('/api/v1/auth/logout');
        $this->login($buyer);
        $payload = ['message' => 'I would like to ask about the current availability and viewing schedule.'];
        $this->postJson('/api/v1/properties/listings/'.$listing.'/inquiries', $payload)->assertUnprocessable();
        $response = $this->postJson('/api/v1/properties/listings/'.$listing.'/inquiries', $payload + ['consent' => true])->assertCreated();
        $id = $response->json('data.id');
        $this->assertDatabaseHas('property_inquiries', ['public_id' => $id, 'buyer_id' => $buyer->id, 'consent_version' => '2026-12-01-iestra', 'status' => 'new']);
        $this->assertNotSame($payload['message'], DB::table('property_inquiries')->where('public_id', $id)->value('message'));
        $this->assertDatabaseHas('audit_events', ['action' => 'marketplace.property_inquiry_created', 'target_id' => $id]);
        Notification::assertSentOnDemand(PropertyInquiryReceived::class);
        $this->postJson('/api/v1/properties/listings/'.$listing.'/inquiries', $payload + ['consent' => true])->assertStatus(429);
        $this->getJson('/api/v1/organizations/'.$organization.'/portal/inquiries/'.$id)->assertOk()->assertJsonPath('data.buyer_email', $buyer->email)->assertJsonPath('data.consent_version', '2026-12-01-iestra');
        $this->patchJson('/api/v1/organizations/'.$organization.'/portal/inquiries/'.$id, ['status' => 'in_progress', 'reason' => 'Begin responding to explicit test inquiry'])->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'marketplace.inquiry_status_changed', 'target_id' => $id]);
        $other = $this->person();
        $otherOrg = strtolower((string) Str::ulid());
        $otherOrgId = DB::table('organizations')->insertGetId(['public_id' => $otherOrg, 'name' => 'Other explicit fixture organization', 'type' => 'brokerage', 'owner_id' => $other->id, 'status' => 'active', 'verification_status' => 'verified', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organization_members')->insert(['organization_id' => $otherOrgId, 'user_id' => $other->id, 'role' => 'owner', 'created_at' => now()]);
        $this->postJson('/api/v1/auth/logout');
        $this->login($other);
        $this->getJson('/api/v1/organizations/'.$otherOrg.'/portal/inquiries/'.$id)->assertNotFound();
    }

    public function test_business_profiles_require_review_and_verified_organization_before_publication(): void
    {
        $organization = $this->organization('Explicit fixture service provider', 'service-provider');
        $payload = ['display_name' => 'Explicit fixture services', 'slug' => 'explicit-fixture-services', 'description' => 'Development-only test profile.', 'website_url' => 'https://example.com', 'service_areas' => ['Cebu City'], 'categories' => ['cleaning'], 'reason' => 'Create isolated profile for review test'];
        $response = $this->putJson('/api/v1/organizations/'.$organization.'/portal/profile', $payload)->assertOk()->assertJsonPath('data.status', 'pending_review');
        $profile = DB::table('organization_business_profiles')->where('slug', 'explicit-fixture-services')->firstOrFail();
        $this->getJson('/api/v1/marketplace/service-providers')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson('/api/v1/admin/marketplace/business-profiles/'.$profile->public_id.'/review', ['status' => 'published', 'reason' => 'Approve isolated fixture profile'])->assertOk();
        $this->getJson('/api/v1/marketplace/service-providers')->assertOk()->assertJsonPath('data.0.display_name', 'Explicit fixture services');
        $this->assertDatabaseHas('audit_events', ['action' => 'marketplace.business_profile_reviewed', 'target_id' => $profile->public_id]);
        $this->getJson('/api/v1/admin/marketplace/business-profiles?per_page=25&page=1')->assertOk()->assertJsonPath('pagination.per_page', 25);
        $this->getJson('/api/v1/admin/marketplace/business-profiles?per_page=101')->assertUnprocessable();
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

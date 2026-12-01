<?php

namespace Tests\Feature;

use App\Modules\CondoRadar\Infrastructure\RefreshDevelopmentSummary;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

final class CondoRadarTest extends TestCase
{
    use InteractsWithIdentity, RefreshDatabase;

    private const PASSWORD = 'Fixture-password-123!';

    private User $owner;

    private string $source;

    private string $developer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
        $this->withHeader('Origin', 'http://localhost:8080');
        $this->owner = $this->person('platform-owner');
        $this->login($this->owner, true);
        $this->source = $this->source();
        $this->developer = $this->developer();
    }

    private function source(): string
    {
        $id = DB::table('condo_sources')->insertGetId(['name' => 'Explicit development fixture source', 'url' => 'https://example.com/fixture', 'source_type' => 'developer', 'reuse_authorization' => 'Isolated development fixture only; no real project data.', 'active' => true]);

        return DB::table('condo_sources')->where('id', $id)->value('public_id');
    }

    private function developer(): string
    {
        $id = DB::table('condo_developers')->insertGetId(['name' => 'Explicit fixture developer', 'slug' => 'fixture-developer-'.strtolower((string) Str::ulid()), 'official_website' => 'https://example.com', 'status' => 'active']);

        return DB::table('condo_developers')->where('id', $id)->value('public_id');
    }

    private function development(array $attributes = []): string
    {
        $developerId = DB::table('condo_developers')->where('public_id', $this->developer)->value('id');
        $sourceId = DB::table('condo_sources')->where('public_id', $this->source)->value('id');
        $id = DB::table('condo_developments')->insertGetId($attributes + ['developer_id' => $developerId, 'status_source_id' => $sourceId, 'name' => 'Explicit fixture development', 'slug' => 'fixture-development-'.strtolower((string) Str::ulid()), 'status' => 'pre_selling', 'is_published' => true, 'last_verified_at' => now()]);
        DB::table('condo_development_summaries')->insert(['development_id' => $id, 'min_verified_price_minor' => 12500000000, 'max_verified_price_minor' => 17000000000, 'min_verified_monthly_equity_minor' => 25000000, 'available_unit_type_count' => 2, 'latest_verified_construction_at' => '2026-11-01', 'turnover_summary' => 'Dec 2028']);

        return DB::table('condo_developments')->where('id', $id)->value('public_id');
    }

    public function test_public_cursor_feed_filters_and_bounds_results(): void
    {
        for ($i = 0; $i < 26; $i++) {
            $this->development(['name' => 'Fixture project '.$i, 'slug' => 'fixture-project-'.$i]);
        }
        $first = $this->getJson('/api/v1/condos?per_page=24&status=pre_selling')->assertOk()->assertJsonCount(24, 'data');
        $cursor = $first->json('pagination.next_cursor');
        $this->assertNotEmpty($cursor);
        $this->getJson('/api/v1/condos?per_page=24&status=pre_selling&cursor='.urlencode($cursor))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/condos?per_page=51')->assertUnprocessable();
        $this->getJson('/api/v1/condos?status=not-a-status')->assertUnprocessable();
        $this->getJson('/api/v1/condos?min_price=16000000000&max_price=13000000000')->assertUnprocessable();
        $this->assertTrue(Str::isUlid($first->json('data.0.id')));
    }

    public function test_cebu_market_feed_is_bounded_ordered_and_requires_an_active_source(): void
    {
        $region = DB::table('geography_regions')->insertGetId(['name' => 'Fixture region']);
        $province = DB::table('geography_provinces')->insertGetId(['region_id' => $region, 'name' => 'Cebu']);
        $city = DB::table('geography_cities')->insertGetId(['region_id' => $region, 'province_id' => $province, 'name' => 'Fixture Cebu city']);
        $outside = DB::table('geography_cities')->insertGetId(['region_id' => $region, 'name' => 'Outside fixture city']);
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = $this->development(['city_id' => $city, 'name' => 'Cebu fixture '.$i]);
        }
        $this->development(['city_id' => $outside]);
        $this->development(['city_id' => $city, 'is_published' => false]);
        $result = $this->getJson('/api/v1/condos?market=cebu&per_page=6')->assertOk()->assertJsonCount(6, 'data');
        $this->assertSame(array_reverse(array_slice($ids, 1)), array_column($result->json('data'), 'id'));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/condos?market=cebu&per_page=1')->assertOk();
        $queryCount = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson('/api/v1/condos?market=cebu&per_page=6')->assertOk();
        $this->assertSame($queryCount, count(DB::getQueryLog()));
        DB::disableQueryLog();
        DB::table('condo_sources')->where('public_id', $this->source)->update(['active' => false]);
        $this->getJson('/api/v1/condos?market=cebu&per_page=6')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/condos?market=unapproved')->assertUnprocessable();
    }

    public function test_detail_and_saved_development_use_public_ids_and_isolate_unpublished_projects(): void
    {
        $id = $this->development();
        $unpublished = $this->development(['is_published' => false, 'slug' => 'private-fixture-'.strtolower((string) Str::ulid())]);
        $slug = DB::table('condo_developments')->where('public_id', $id)->value('slug');
        $this->getJson('/api/v1/condos/'.$slug)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.status_source', 'Explicit development fixture source');
        $privateSlug = DB::table('condo_developments')->where('public_id', $unpublished)->value('slug');
        $this->getJson('/api/v1/condos/'.$privateSlug)->assertNotFound();
        $this->postJson('/api/v1/condos/'.$id.'/save')->assertCreated();
        $this->getJson('/api/v1/condos/saved')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $otherBuyer = $this->person('buyer');
        $this->login($otherBuyer);
        $this->getJson('/api/v1/condos/'.$slug)->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson('/api/v1/condos/saved')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/condos/'.$id.'/save')->assertOk();
        $this->getJson('/api/v1/condos/saved')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('saved_development_references', ['user_id' => $this->owner->id, 'development_id' => DB::table('condo_developments')->where('public_id', $id)->value('id')]);
        $this->assertDatabaseMissing('saved_development_references', ['user_id' => $otherBuyer->id, 'development_id' => DB::table('condo_developments')->where('public_id', $id)->value('id')]);
        $this->deleteJson('/api/v1/condos/'.$id.'/save')->assertOk();
        $this->getJson('/api/v1/condos/saved')->assertJsonCount(0, 'data');
    }

    public function test_revoked_development_source_is_hidden_across_public_surfaces(): void
    {
        $id = $this->development();
        $development = DB::table('condo_developments')->where('public_id', $id)->first();
        $media = DB::table('condo_project_media')->insertGetId(['development_id' => $development->id, 'object_key' => 'fixture/original', 'thumbnail_key' => 'fixture/thumb', 'alt' => 'Fixture image', 'reuse_authorization' => 'Isolated fixture permission', 'status' => 'ready']);
        $mediaId = DB::table('condo_project_media')->where('id', $media)->value('public_id');
        $this->postJson('/api/v1/condos/'.$id.'/save')->assertCreated();
        DB::table('condo_sources')->where('public_id', $this->source)->update(['active' => false]);
        $this->getJson('/api/v1/condos')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/condos/'.$development->slug)->assertNotFound();
        $this->getJson('/api/v1/condos/'.$development->slug.'/sections/towers')->assertNotFound();
        $this->get('/api/v1/condos/media/'.$mediaId)->assertNotFound();
        $this->getJson('/api/v1/condos/saved')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/condos/'.$id.'/save')->assertNotFound();
        $this->getJson('/api/v1/condos/developers')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_source_revocation_invalidates_summary_and_excludes_its_claims(): void
    {
        $id = $this->development();
        $developmentId = DB::table('condo_developments')->where('public_id', $id)->value('id');
        $slug = DB::table('condo_developments')->where('id', $developmentId)->value('slug');
        $sourceId = DB::table('condo_sources')->insertGetId(['name' => 'Offer fixture source', 'url' => 'https://example.test/offer', 'source_type' => 'developer', 'reuse_authorization' => 'Explicit isolated test permission', 'active' => true]);
        $sourcePublic = DB::table('condo_sources')->where('id', $sourceId)->value('public_id');
        $unit = DB::table('condo_unit_types')->insertGetId(['development_id' => $developmentId, 'name' => 'Fixture unit']);
        DB::table('condo_offers')->insert(['unit_type_id' => $unit, 'source_id' => $sourceId, 'title' => 'Fixture offer', 'status' => 'available', 'price_minor' => 123000, 'currency' => 'PHP', 'source_url' => 'https://example.test/offer', 'verified_at' => now()]);
        (new RefreshDevelopmentSummary($developmentId))->handle();
        $this->getJson('/api/v1/condos/'.$slug)->assertOk()->assertJsonPath('data.min_verified_price_minor', 123000);
        $this->putJson('/api/v1/admin/condo/sources/'.$sourcePublic, ['name' => 'Offer fixture source', 'url' => 'https://example.test/offer', 'source_type' => 'developer', 'reuse_authorization' => 'Explicit isolated test permission', 'active' => false, 'reason' => 'Revoke isolated fixture source'])->assertOk();
        $this->assertDatabaseMissing('condo_development_summaries', ['development_id' => $developmentId]);
        $this->getJson('/api/v1/condos/'.$slug.'/sections/offers')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/condos/'.$slug)->assertOk()->assertJsonPath('data.min_verified_price_minor', null);
        (new RefreshDevelopmentSummary($developmentId))->handle();
        $this->getJson('/api/v1/condos/'.$slug)->assertOk()->assertJsonPath('data.min_verified_price_minor', null);
    }

    public function test_admin_roles_reason_audit_and_status_history_are_enforced(): void
    {
        $newDeveloper = $this->postJson('/api/v1/admin/condo/developers', ['name' => 'Another fixture developer', 'slug' => 'another-fixture-developer', 'official_website' => 'https://example.com', 'status' => 'active', 'reason' => 'Add explicitly isolated development source'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/condo/developments', ['developer' => $newDeveloper, 'status_source' => $this->source, 'name' => 'Admin-created fixture', 'slug' => 'admin-created-fixture', 'status' => 'announced', 'is_published' => true, 'reason' => 'Verified fixture source and status'])->assertCreated();
        $this->assertDatabaseHas('condo_development_status_history', ['status' => 'announced', 'reason' => 'Verified fixture source and status', 'actor_id' => $this->owner->id]);
        $event = DB::table('audit_events')->where('action', 'condoradar.created')->orderByDesc('id')->first();
        $this->assertNotNull($event);
        $this->assertSame('Verified fixture source and status', $event->reason);
        $this->getJson('/api/v1/admin/condo/developments?per_page=25')->assertOk()->assertJsonPath('pagination.page', 1);
        $this->getJson('/api/v1/admin/condo/developments?per_page=10')->assertUnprocessable();
        $this->getJson('/api/v1/admin/condo/developments?sort=unapproved_column')->assertUnprocessable();
        $buyer = $this->person();
        $this->postJson('/api/v1/auth/logout');
        $this->login($buyer);
        $this->getJson('/api/v1/admin/condo/developments')->assertForbidden();
    }

    public function test_payment_schedule_versions_cannot_be_rewritten_or_deleted(): void
    {
        $this->development();
        $developmentId = DB::table('condo_developments')->where('slug', 'like', 'fixture-development-%')->value('id');
        $type = DB::table('condo_unit_types')->insertGetId(['development_id' => $developmentId, 'name' => 'Explicit fixture unit type', 'bedrooms' => 1, 'floor_area_sqm' => '45.00']);
        $sourceId = DB::table('condo_sources')->where('public_id', $this->source)->value('id');
        $offer = DB::table('condo_offers')->insertGetId(['unit_type_id' => $type, 'source_id' => $sourceId, 'title' => 'Explicit fixture offer', 'status' => 'available', 'price_minor' => 12500000000, 'currency' => 'PHP', 'effective_at' => '2026-11-30', 'verified_at' => now(), 'source_url' => 'https://example.com/fixture']);
        $schedule = DB::table('condo_payment_schedules')->insertGetId(['offer_id' => $offer, 'total_contract_price_minor' => 12500000000, 'monthly_equity_minor' => 25000000, 'equity_period_months' => 60, 'source_id' => $sourceId, 'source_url' => 'https://example.com/fixture/payment', 'effective_at' => '2026-11-30', 'verified_at' => now()]);
        DB::statement('SAVEPOINT condo_update_guard');
        try {
            DB::table('condo_payment_schedules')->where('id', $schedule)->update(['monthly_equity_minor' => 1]);
            $this->fail('Payment schedule update was permitted.');
        } catch (QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT condo_update_guard');
        }
        DB::statement('SAVEPOINT condo_delete_guard');
        try {
            DB::table('condo_payment_schedules')->where('id', $schedule)->delete();
            $this->fail('Payment schedule deletion was permitted.');
        } catch (QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT condo_delete_guard');
        }
        $this->assertSame(25000000, (int) DB::table('condo_payment_schedules')->where('id', $schedule)->value('monthly_equity_minor'));
    }
}

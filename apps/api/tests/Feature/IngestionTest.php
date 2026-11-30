<?php

namespace Tests\Feature;

use App\Modules\Identity\Infrastructure\User;
use App\Modules\Ingestion\Application\SourceCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\InteractsWithIdentity;
use Tests\TestCase;

class IngestionTest extends TestCase
{
    use InteractsWithIdentity, RefreshDatabase;

    private const PASSWORD = 'Fixture-password-123!';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials()->withHeader('Origin', 'http://localhost:8080');
        $this->owner = $this->person('platform-owner');
        $this->login($this->owner, true);
    }

    public function test_sources_are_disabled_until_permission_is_reviewed_and_every_change_is_audited(): void
    {
        $id = $this->postJson('/api/v1/admin/ingestion/sources', [
            'name' => 'Explicit test fixture feed', 'category' => 'partner', 'official_url' => 'https://fixture.invalid/feed.csv',
            'adapter_type' => 'csv', 'access_method' => 'partner_feed', 'allowed_data_scope' => ['test_fixture'],
            'collection_frequency_minutes' => 1440, 'rate_limit_requests' => 1, 'rate_limit_window_seconds' => 60,
            'reason' => 'Isolated permission review test',
        ])->assertCreated()->assertJsonPath('data.enabled', false)->json('data.id');

        $this->postJson("/api/v1/admin/ingestion/sources/{$id}/enabled", ['enabled' => true, 'reason' => 'Should stay disabled'])->assertUnprocessable();
        $this->postJson("/api/v1/admin/ingestion/sources/{$id}/permission-review", [
            'status' => 'authorized', 'permission_evidence_url' => 'https://fixture.invalid/authorization', 'reason' => 'Explicit isolated test evidence',
        ])->assertOk();
        $this->postJson("/api/v1/admin/ingestion/sources/{$id}/enabled", ['enabled' => true, 'reason' => 'Enable authorized fixture'])->assertOk();

        $source = DB::table('ingestion_sources')->where('public_id', $id)->first();
        $this->assertTrue($source->enabled);
        $this->assertSame('authorized', $source->reuse_permission_status);
        $this->assertSame(3, DB::table('audit_events')->where('target_id', $id)->count());
        $this->assertSame('Enable authorized fixture', DB::table('audit_events')->where('action', 'ingestion.source_enabled_changed')->value('reason'));
    }

    public function test_ingestion_admin_api_is_permission_protected_and_page_size_is_bounded(): void
    {
        $this->postJson('/api/v1/auth/logout');
        $buyer = $this->person();
        $this->login($buyer);
        $this->getJson('/api/v1/admin/ingestion/sources')->assertForbidden();

        $this->postJson('/api/v1/auth/logout');
        $reviewer = $this->person('content-administrator');
        $this->login($reviewer, true);
        $this->getJson('/api/v1/admin/ingestion/sources?per_page=200')->assertUnprocessable();
        $this->getJson('/api/v1/admin/ingestion/sources?per_page=25')->assertOk()->assertJsonPath('pagination.per_page', 25);
    }

    public function test_duplicate_review_is_reasoned_and_never_performs_an_automatic_merge(): void
    {
        $source = DB::table('ingestion_sources')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'name' => 'Explicit isolated fixture', 'category' => 'partner',
            'official_url' => 'https://fixture.invalid', 'adapter_type' => 'csv', 'access_method' => 'partner_feed',
            'reuse_permission_status' => 'authorized', 'permission_reviewed_at' => now(), 'allowed_data_scope' => '[]',
            'enabled' => false, 'health_status' => 'disabled', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('ingestion_runs')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $source, 'status' => 'completed', 'trigger_type' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $rawA = DB::table('ingestion_raw_records')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $source, 'run_id' => $run, 'source_record_id' => 'fixture-1', 'source_url' => 'https://fixture.invalid/item', 'content_hash' => hash('sha256', 'a'), 'extractor_version' => 'fixture', 'payload' => '{}', 'byte_size' => 2]);
        $rawB = DB::table('ingestion_raw_records')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $source, 'run_id' => $run, 'source_record_id' => 'fixture-2', 'source_url' => 'https://fixture.invalid/item', 'content_hash' => hash('sha256', 'b'), 'extractor_version' => 'fixture', 'payload' => '{}', 'byte_size' => 2]);
        $candidateA = DB::table('ingestion_candidates')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'raw_record_id' => $rawA, 'domain' => 'property', 'candidate_type' => 'listing', 'normalized_payload' => '{"name":"Fixture property"}', 'extraction_confidence' => 0.8, 'extractor_version' => 'fixture', 'created_at' => now(), 'updated_at' => now()]);
        $candidateB = DB::table('ingestion_candidates')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'raw_record_id' => $rawB, 'domain' => 'property', 'candidate_type' => 'listing', 'normalized_payload' => '{"name":"Fixture property"}', 'extraction_confidence' => 0.8, 'extractor_version' => 'fixture', 'created_at' => now(), 'updated_at' => now()]);
        $duplicate = strtolower((string) Str::ulid());
        DB::table('ingestion_duplicate_candidates')->insert(['public_id' => $duplicate, 'left_candidate_id' => min($candidateA, $candidateB), 'right_candidate_id' => max($candidateA, $candidateB), 'matching_stage' => 'exact', 'similarity' => 1, 'status' => 'open', 'created_at' => now()]);

        $this->postJson("/api/v1/admin/ingestion/duplicates/{$duplicate}/review", ['decision' => 'same', 'reason' => 'Fixture comparison confirms same entity'])->assertOk();
        $this->assertSame('same', DB::table('ingestion_duplicate_candidates')->where('public_id', $duplicate)->value('status'));
        $this->assertSame(0, DB::table('ingestion_candidates')->whereIn('id', [$candidateA, $candidateB])->where('status', 'published')->count());
    }

    public function test_collection_is_idempotent_and_stores_field_level_provenance(): void
    {
        Http::fake(['*' => Http::response('{"data":[{"id":"fixture-1","name":"Fixture property","price":150000}]}', 200, ['Content-Type' => 'application/json'])]);
        $sourceId = DB::table('ingestion_sources')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'name' => 'Explicit isolated HTTP fixture', 'category' => 'partner',
            'official_url' => 'https://8.8.8.8/fixture-feed', 'adapter_type' => 'rest', 'access_method' => 'partner_feed',
            'reuse_permission_status' => 'authorized', 'permission_reviewed_at' => now(), 'allowed_data_scope' => '["fixture"]',
            'adapter_config' => '{"domain":"property","candidate_type":"listing","field_map":{"name":"name","asking_price_minor":"price"},"required_fields":["name"]}',
            'enabled' => true, 'health_status' => 'unknown', 'rate_limit_requests' => 60, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([1, 2] as $attempt) {
            $runId = DB::table('ingestion_runs')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $sourceId, 'status' => 'queued', 'trigger_type' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
            app(SourceCollector::class)->collect($runId);
        }

        $this->assertSame(1, DB::table('ingestion_raw_records')->where('source_id', $sourceId)->count());
        $this->assertSame(1, DB::table('ingestion_candidates')->count());
        $this->assertSame(2, DB::table('ingestion_field_provenance')->count());
        $this->assertSame('pending_review', DB::table('ingestion_candidates')->value('status'));
        $this->assertSame(2, Http::recorded()->count());
    }

    public function test_collector_blocks_private_network_targets_before_sending_a_request(): void
    {
        Http::fake();
        $source = DB::table('ingestion_sources')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'name' => 'Explicit loopback SSRF fixture', 'category' => 'partner',
            'official_url' => 'https://127.0.0.1/metadata', 'adapter_type' => 'rest', 'access_method' => 'partner_feed',
            'reuse_permission_status' => 'authorized', 'permission_reviewed_at' => now(), 'allowed_data_scope' => '[]',
            'enabled' => true, 'health_status' => 'unknown', 'rate_limit_requests' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('ingestion_runs')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'source_id' => $source, 'status' => 'queued', 'trigger_type' => 'manual',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            app(SourceCollector::class)->collect($run);
            $this->fail('Expected loopback URL to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Private or reserved network addresses are blocked', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_collector_blocks_ipv6_loopback_targets_before_sending_a_request(): void
    {
        Http::fake();
        $source = DB::table('ingestion_sources')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'name' => 'Explicit IPv6 loopback SSRF fixture', 'category' => 'partner',
            'official_url' => 'https://[::1]/metadata', 'adapter_type' => 'rest', 'access_method' => 'partner_feed',
            'reuse_permission_status' => 'authorized', 'permission_reviewed_at' => now(), 'allowed_data_scope' => '[]',
            'enabled' => true, 'health_status' => 'unknown', 'rate_limit_requests' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('ingestion_runs')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'source_id' => $source, 'status' => 'queued', 'trigger_type' => 'manual',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            app(SourceCollector::class)->collect($run);
            $this->fail('Expected IPv6 loopback URL to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Private or reserved network addresses are blocked', $exception->getMessage());
        }

        Http::assertNothingSent();
    }
}

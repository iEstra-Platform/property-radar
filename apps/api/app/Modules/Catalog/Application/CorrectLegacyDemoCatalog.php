<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** One-time repair of the original, identifiable synthetic catalog generator. */
final class CorrectLegacyDemoCatalog
{
    public function __construct(private DemoGuard $guard, private SecurityAudit $audit) {}

    /** @return array{corrected:int,skipped:int} */
    public function run(User $actor, bool $dryRun): array
    {
        $this->guard->assertSafe();
        CatalogAccess::authorize($actor, 'catalog.manage');
        CatalogAccess::authorize($actor, 'catalog.verify');

        return DB::transaction(function () use ($actor, $dryRun) {
            if (! DB::selectOne('SELECT pg_try_advisory_xact_lock(73120) AS locked')->locked) {
                throw new RuntimeException('Another demo operation is running.');
            }
            $batch = DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->lockForUpdate()->first();
            if (! $batch) {
                throw new RuntimeException('A completed demo batch is required.');
            }
            $records = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'properties')->where('created_by_batch', true)->whereNull('removed_at')->orderBy('record_id')->limit(501)->pluck('record_id');
            if ($records->count() > 500) {
                throw new RuntimeException('Batch exceeds the reviewed correction bound.');
            }
            $corrected = 0;
            $skipped = 0;
            foreach ($records as $publicId) {
                $property = DB::table('properties')->where('public_id', $publicId)->lockForUpdate()->first();
                $listing = $property ? DB::table('property_listings')->where('property_id', $property->id)->lockForUpdate()->get() : collect();
                if (! $property || $listing->count() !== 1) {
                    $skipped++;

                    continue;
                }
                $listing = $listing->first();
                $referencePrefix = 'demo-'.substr($batch->id, -10).'-property-';
                $suffix = str_starts_with($property->canonical_reference, $referencePrefix) ? substr($property->canonical_reference, strlen($referencePrefix)) : '';
                $i = ctype_digit($suffix) ? (int) $suffix : 0;
                $type = DB::table('property_types')->where('id', $property->property_type_id)->first();
                $registeredListing = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'property_listings')->where('record_id', $listing->public_id)->where('created_by_batch', true)->whereNull('removed_at')->exists();
                $registeredSource = DB::table('property_sources')->where('id', $listing->source_id)->where('website_url', 'https://demo.example.test')->where('active', true)->whereRaw('length(trim(reuse_authorization)) > 0')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'property_sources')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))->exists();
                $oldPrice = $i % 5 === 0 ? null : 150000000 + $i * 17000000;
                $price = $listing->asking_price_minor === null ? null : (int) $listing->asking_price_minor;
                $original = $i > 0 && $i <= 24 && $type && $type->active && $registeredListing && $registeredSource
                    && $property->archived_at === null && DB::table('property_locations')->where('property_id', $property->id)->exists()
                    && $property->title === 'Demo — fictional property '.$i && $property->revision === 1 && $property->created_at === $property->updated_at
                    && (float) $property->lot_area === (float) (80 + $i * 5) && (float) $property->floor_area === (float) (55 + $i * 3)
                    && $property->bedrooms === $i % 5 && $property->bathrooms === 1 + $i % 3
                    && $listing->external_reference === $property->canonical_reference && $listing->title === 'Demo — fictional listing '.$i
                    && $listing->original_url === 'https://demo.example.test/fictional/'.$i && $listing->status === 'published'
                    && $listing->created_at === $listing->updated_at && $listing->created_by !== $actor->id
                    && $listing->transaction_type === ($i % 3 === 0 ? 'rent' : 'sale') && $listing->rental_period === null && $price === $oldPrice
                    && DB::table('listing_verifications')->where('listing_id', $listing->id)->count() === 1
                    && DB::table('listing_verifications')->where('listing_id', $listing->id)->where('status', 'verified')->where('property_revision', 1)->where('reason', 'Fictional local fixture verification.')->exists()
                    && DB::table('listing_price_history')->where('listing_id', $listing->id)->count() === 1
                    && DB::table('listing_price_history')->where('listing_id', $listing->id)->where('reason', 'Fictional local fixture price.')->where('amount_minor', $oldPrice)->exists()
                    && DB::table('listing_status_history')->where('listing_id', $listing->id)->count() === 1;
                if (! $original) {
                    $skipped++;

                    continue;
                }
                $residential = $type->category === 'residential';
                $floor = $type->category === 'land' || $i % 7 === 0 ? null : 55 + $i * 3;
                $bedrooms = $residential && $i % 6 !== 0 ? $i % 5 : null;
                $bathrooms = $residential ? 1 + $i % 3 : null;
                $rent = $listing->transaction_type === 'rent';
                $newPrice = $i % 5 === 0 ? null : ($rent ? 1200000 + $i * 100000 : $oldPrice);
                $changed = $property->floor_area !== ($floor === null ? null : number_format($floor, 2, '.', '')) || $property->bedrooms !== $bedrooms || $property->bathrooms !== $bathrooms || $rent;
                if (! $changed) {
                    $skipped++;

                    continue;
                }
                $corrected++;
                if ($dryRun) {
                    continue;
                }
                $reason = 'Correct original fictional local demo fixture facts; no real property verification.';
                $revision = $property->revision + 1;
                DB::table('properties')->where('id', $property->id)->update(['floor_area' => $floor, 'bedrooms' => $bedrooms, 'bathrooms' => $bathrooms, 'revision' => $revision, 'updated_at' => now()]);
                DB::table('property_listings')->where('id', $listing->id)->update(['status' => 'pending_verification', 'last_checked_at' => null, 'verified_property_revision' => null, 'rental_period' => $rent ? 'month' : null, 'asking_price_minor' => $newPrice, 'updated_at' => now()]);
                $this->history($batch->id, 'listing_status_history', ['listing_id' => $listing->id, 'previous_status' => 'published', 'status' => 'pending_verification', 'reason' => $reason, 'actor_id' => $actor->id]);
                if ($price !== $newPrice) {
                    $this->history($batch->id, 'listing_price_history', ['listing_id' => $listing->id, 'amount_minor' => $newPrice, 'reason' => $reason, 'actor_id' => $actor->id]);
                }
                $this->history($batch->id, 'listing_verifications', ['listing_id' => $listing->id, 'status' => 'verified', 'evidence_url' => $listing->original_url, 'reason' => $reason, 'reviewer_id' => $actor->id, 'property_revision' => $revision, 'checked_at' => now()]);
                $this->history($batch->id, 'listing_status_history', ['listing_id' => $listing->id, 'previous_status' => 'pending_verification', 'status' => 'published', 'reason' => $reason, 'actor_id' => $actor->id]);
                DB::table('property_listings')->where('id', $listing->id)->update(['status' => 'published', 'last_checked_at' => now(), 'verified_property_revision' => $revision, 'updated_at' => now()]);
                $this->audit->record($actor, 'demo.catalog_fixture_corrected', 'listing', $listing->public_id, ['asking_price_minor' => $price, 'rental_period' => null, 'floor_area' => $property->floor_area, 'bedrooms' => $property->bedrooms, 'bathrooms' => $property->bathrooms], ['asking_price_minor' => $newPrice, 'rental_period' => $rent ? 'month' : null, 'floor_area' => $floor, 'bedrooms' => $bedrooms, 'bathrooms' => $bathrooms], $reason);
            }

            return ['corrected' => $corrected, 'skipped' => $skipped];
        });
    }

    /** @param array<string,mixed> $values */
    private function history(string $batch, string $table, array $values): void
    {
        $public = strtolower((string) Str::ulid());
        DB::table($table)->insert($values + ['public_id' => $public]);
        DB::table('demo_seed_records')->insert(['batch_id' => $batch, 'resource' => $table, 'record_id' => $public, 'created_by_batch' => true]);
    }
}

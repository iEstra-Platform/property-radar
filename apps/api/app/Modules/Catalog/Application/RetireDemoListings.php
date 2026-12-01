<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Retires only registered listings with no unregistered dependent records. */
final class RetireDemoListings
{
    public function __construct(private DemoGuard $guard, private ListingWriter $writer) {}

    /** @return array{eligible:int,blocked:int,already_archived:int,dry_run:bool} */
    public function run(User $actor, bool $dryRun): array
    {
        $this->guard->assertSafe();
        CatalogAccess::authorize($actor, 'catalog.manage');

        return DB::transaction(function () use ($actor, $dryRun) {
            if (! DB::selectOne('SELECT pg_try_advisory_xact_lock(73120) AS locked')->locked) {
                throw new RuntimeException('Another demo operation is running.');
            }
            $batch = DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->lockForUpdate()->first();
            if (! $batch) {
                throw new RuntimeException('A completed demo batch is required.');
            }
            $registered = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'property_listings')->where('created_by_batch', true)->whereNull('removed_at')->orderBy('record_id')->limit(501)->pluck('record_id');
            if ($registered->count() > 500) {
                throw new RuntimeException('Batch exceeds the reviewed retirement bound.');
            }
            // Follow the catalog's property-then-listing lock order.
            $propertyIds = DB::table('property_listings')->whereIn('public_id', $registered)->distinct()->orderBy('property_id')->pluck('property_id');
            DB::table('properties')->whereIn('id', $propertyIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $rows = DB::table('property_listings')->whereIn('public_id', $registered)->orderBy('id')->lockForUpdate()->get(['id', 'public_id', 'status']);
            if ($rows->count() !== $registered->count()) {
                throw new RuntimeException('A registered listing is missing; review the batch.');
            }
            $blocked = [];
            $foreignKeys = DB::select("SELECT n.nspname AS schema_name,c.relname AS table_name,a.attname AS column_name,target.attname AS target_column,array_length(f.conkey,1) AS key_count FROM pg_constraint f JOIN pg_class c ON c.oid=f.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_attribute a ON a.attrelid=c.oid AND a.attnum=f.conkey[1] JOIN pg_attribute target ON target.attrelid=f.confrelid AND target.attnum=f.confkey[1] WHERE f.contype='f' AND f.confrelid='public.property_listings'::regclass");
            foreach ($foreignKeys as $key) {
                if ($key->schema_name !== 'public' || $key->key_count !== 1 || $key->target_column !== 'id' || ! preg_match('/^[a-z_][a-z0-9_]*$/', $key->table_name) || ! preg_match('/^[a-z_][a-z0-9_]*$/', $key->column_name)) {
                    throw new RuntimeException('Unexpected listing reference requires retirement review.');
                }
                $query = DB::table($key->table_name.' as child')->whereIn('child.'.$key->column_name, $rows->pluck('id'));
                if (in_array($key->table_name, ['listing_verifications', 'listing_price_history', 'listing_status_history'], true)) {
                    $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('demo_seed_records as registry')->where('registry.batch_id', $batch->id)->where('registry.resource', $key->table_name)->where('registry.created_by_batch', true)->whereNull('registry.removed_at')->whereColumn('registry.record_id', 'child.public_id'));
                }
                foreach ($query->distinct()->pluck('child.'.$key->column_name) as $id) {
                    $blocked[(int) $id] = true;
                }
            }
            $edited = DB::table('audit_events')->where('target_type', 'listing')->whereIn('target_id', $registered)->where('action', '<>', 'demo.catalog_fixture_corrected')->distinct()->pluck('target_id')->all();
            $eligible = $rows->filter(fn ($row) => $row->status !== 'archived' && ! isset($blocked[(int) $row->id]) && ! in_array($row->public_id, $edited, true) && in_array('archived', config('catalog.transitions.'.$row->status, []), true));
            $archived = $rows->where('status', 'archived')->count();
            if (! $dryRun && $eligible->isNotEmpty()) {
                $reason = 'Retire registered fictional local demo listings; retain history.';
                $before = (int) DB::table('listing_status_history')->max('id');
                foreach ($eligible->pluck('public_id')->chunk((int) config('catalog.bulk_limit')) as $chunk) {
                    $this->writer->transitionMany($actor, $chunk->all(), 'archived', $reason);
                }
                $history = DB::table('listing_status_history')->where('id', '>', $before)->whereIn('listing_id', $eligible->pluck('id'))->where('actor_id', $actor->id)->where('reason', $reason)->get(['public_id']);
                if ($history->count() !== $eligible->count()) {
                    throw new RuntimeException('Retirement history could not be registered.');
                }
                DB::table('demo_seed_records')->insert($history->map(fn ($row) => ['batch_id' => $batch->id, 'resource' => 'listing_status_history', 'record_id' => $row->public_id, 'created_by_batch' => true])->all());
            }

            return ['eligible' => $eligible->count(), 'blocked' => $rows->count() - $eligible->count() - $archived, 'already_archived' => $archived, 'dry_run' => $dryRun];
        });
    }
}

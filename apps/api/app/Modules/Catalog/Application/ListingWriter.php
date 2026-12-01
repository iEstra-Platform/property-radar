<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ListingWriter
{
    public function __construct(private SecurityAudit $audit) {}

    /** @param array<string,mixed> $input */
    public function save(User $actor, array $input, ?string $id = null): string
    {
        CatalogAccess::authorize($actor, 'catalog.manage');
        $existing = $id ? DB::table('property_listings')->where('public_id', $id)->firstOrFail() : null;
        $money = ['nullable', 'integer', 'min:0', 'max:900000000000000'];
        $data = validator($input, [
            'property_id' => ['required', 'ulid', Rule::exists('properties', 'public_id')->whereNull('archived_at')],
            'source_id' => ['required', 'ulid', Rule::exists('property_sources', 'public_id')->where('active', true)],
            'contact_user_id' => ['nullable', 'ulid', Rule::exists('users', 'public_id')->where('status', 'active')->whereNotNull('email_verified_at')],
            'external_reference' => ['required', 'string', 'max:160'], 'original_url' => ['required', 'url:https', 'max:2000'],
            'title' => ['required', 'string', 'max:180'], 'description' => ['nullable', 'string', 'max:10000'],
            'transaction_type' => ['required', Rule::in(['sale', 'rent', 'auction'])], 'rental_period' => ['nullable', Rule::in(['day', 'week', 'month', 'year']), 'prohibited_unless:transaction_type,rent'], 'asking_price_minor' => $money,
            'expires_at' => ['nullable', 'date', 'after:now'],
            'foreclosed' => ['required', 'boolean'], 'bank_acquired' => ['required', 'boolean'], 'government_acquired' => ['required', 'boolean'], 'resale' => ['required', 'boolean'], 'distressed' => ['required', 'boolean'],
            'distress_evidence_url' => ['nullable', 'url:https', 'max:2000', 'required_if:distressed,true'],
            'contact' => ['nullable', 'array:name,email,phone,publication_authorized'], 'contact.name' => ['nullable', 'string', 'max:160'], 'contact.email' => ['nullable', 'email', 'max:254'], 'contact.phone' => ['nullable', 'string', 'max:40'], 'contact.publication_authorized' => ['required_with:contact', 'boolean'],
            'asset' => ['nullable', 'array:institution,inventory_reference,occupancy_status,property_condition,payment_terms,source_document_url,restrictions,appraised_value_minor,appraisal_source_url'],
            'asset.institution' => ['required_with:asset', 'string', 'max:160'], 'asset.inventory_reference' => ['nullable', 'string', 'max:160'],
            'asset.occupancy_status' => ['required_with:asset', Rule::in(['unknown', 'occupied', 'vacant'])], 'asset.property_condition' => ['nullable', 'string', 'max:120'],
            'asset.payment_terms' => ['nullable', 'string', 'max:4000'], 'asset.source_document_url' => ['nullable', 'url:https', 'max:2000'], 'asset.restrictions' => ['nullable', 'string', 'max:4000'],
            'asset.appraised_value_minor' => $money, 'asset.appraisal_source_url' => ['nullable', 'url:https', 'max:2000', 'required_with:asset.appraised_value_minor'],
            'auction' => ['nullable', 'array:institution,minimum_bid_minor,appraised_value_minor,appraisal_source_url,payment_terms,source_document_url,restrictions,schedules', 'required_if:transaction_type,auction'],
            'auction.institution' => ['required_with:auction', 'string', 'max:160'], 'auction.minimum_bid_minor' => ['required_with:auction', 'integer', 'min:0', 'max:900000000000000'],
            'auction.appraised_value_minor' => $money, 'auction.appraisal_source_url' => ['nullable', 'url:https', 'max:2000', 'required_with:auction.appraised_value_minor'],
            'auction.payment_terms' => ['nullable', 'string', 'max:4000'], 'auction.source_document_url' => ['nullable', 'url:https', 'max:2000'], 'auction.restrictions' => ['nullable', 'string', 'max:4000'],
            'auction.schedules' => ['required_with:auction', 'array', 'min:1', 'max:20'],
            'auction.schedules.*' => ['array:id,starts_at,deadline_at,venue,status'], 'auction.schedules.*.id' => ['nullable', 'ulid', 'distinct'],
            'auction.schedules.*.starts_at' => ['nullable', 'date'], 'auction.schedules.*.deadline_at' => ['required', 'date'],
            'auction.schedules.*.venue' => ['nullable', 'string', 'max:300'], 'auction.schedules.*.status' => ['required', Rule::in(['scheduled', 'cancelled', 'completed'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        foreach ($data['auction']['schedules'] ?? [] as $schedule) {
            if (! empty($schedule['starts_at']) && CarbonImmutable::parse($schedule['deadline_at'])->lessThan(CarbonImmutable::parse($schedule['starts_at']))) {
                throw ValidationException::withMessages(['auction.schedules' => ['Auction deadlines must not precede their start.']]);
            }
        }
        if ($data['foreclosed'] || $data['bank_acquired'] || $data['government_acquired']) {
            abort_unless(! empty($data['asset']), 422, 'Acquired and foreclosed offers require institution and asset information.');
        }
        abort_if($data['transaction_type'] !== 'auction' && ! empty($data['auction']), 422, 'Auction information requires an auction listing.');
        CatalogTaxonomy::safeUrl($data['original_url']);

        return DB::transaction(function () use ($actor, $data, $existing, $id) {
            $property = DB::table('properties')->where('public_id', $data['property_id'])->whereNull('archived_at')->lockForUpdate()->firstOrFail();
            $source = DB::table('property_sources')->where('public_id', $data['source_id'])->where('active', true)->firstOrFail();
            $host = parse_url($data['original_url'], PHP_URL_HOST);
            $approved = parse_url($source->website_url, PHP_URL_HOST);
            abort_unless($host === $approved || (is_string($host) && is_string($approved) && str_ends_with($host, '.'.$approved)), 422, 'The original URL must belong to the selected licensed source.');
            $duplicate = DB::table('property_listings')->where('source_id', $source->id)->where('external_reference', $data['external_reference'])->when($existing, fn ($q) => $q->where('id', '<>', $existing->id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['external_reference' => ['This source advertisement already exists. Edit its existing listing.']]);
            }
            if ($existing) {
                $existing = DB::table('property_listings')->where('id', $existing->id)->lockForUpdate()->firstOrFail();
                abort_if($existing->property_id !== $property->id, 422, 'A listing cannot be moved between physical properties.');
            }
            $public = $id ?? strtolower((string) Str::ulid());
            $row = array_intersect_key($data, array_flip(['external_reference', 'original_url', 'title', 'description', 'transaction_type', 'rental_period', 'asking_price_minor', 'foreclosed', 'bank_acquired', 'government_acquired', 'resale', 'distressed', 'distress_evidence_url', 'expires_at']));
            $row += ['rental_period' => null, 'asking_price_minor' => null, 'description' => null, 'distress_evidence_url' => null, 'expires_at' => null];
            $row['source_id'] = $source->id;
            if (array_key_exists('contact_user_id', $data)) {
                $row['contact_user_id'] = empty($data['contact_user_id']) ? null : DB::table('users')->where('public_id', $data['contact_user_id'])->value('id');
            }
            $row['updated_at'] = now();
            $before = $existing?->status;
            if ($existing) {
                $row['last_checked_at'] = null;
                $row['verified_property_revision'] = null;
                $row['status'] = $before === 'published' ? 'pending_verification' : $before;
                DB::table('property_listings')->where('id', $existing->id)->update($row);
                $internal = $existing->id;
            } else {
                $row['status'] = 'draft';
                $internal = DB::table('property_listings')->insertGetId($row + ['public_id' => $public, 'property_id' => $property->id, 'created_by' => $actor->id]);
            }
            if (! $existing || ($existing->asking_price_minor === null ? null : (int) $existing->asking_price_minor) !== ($row['asking_price_minor'] === null ? null : (int) $row['asking_price_minor'])) {
                DB::table('listing_price_history')->insert(['public_id' => strtolower((string) Str::ulid()), 'listing_id' => $internal, 'amount_minor' => $row['asking_price_minor'], 'reason' => $data['reason'], 'actor_id' => $actor->id]);
            }
            if (! $existing || $before !== $row['status']) {
                $this->history($actor, $internal, $before, $row['status'], $data['reason']);
            }
            if (array_key_exists('contact', $data) && $data['contact'] !== null) {
                DB::table('listing_contacts')->updateOrInsert(['listing_id' => $internal], $data['contact'] + ['public_id' => strtolower((string) Str::ulid()), 'updated_at' => now()]);
            }
            if (! empty($data['asset'])) {
                DB::table('acquired_asset_inventory')->updateOrInsert(['listing_id' => $internal], $data['asset'] + ['public_id' => strtolower((string) Str::ulid()), 'updated_at' => now()]);
            }
            if (! empty($data['auction'])) {
                $auction = $data['auction'];
                $schedules = $auction['schedules'];
                unset($auction['schedules']);
                $oldAuction = DB::table('auctions')->where('listing_id', $internal)->first();
                $auctionId = $oldAuction->id ?? DB::table('auctions')->insertGetId($auction + ['listing_id' => $internal, 'public_id' => strtolower((string) Str::ulid())]);
                if ($oldAuction) {
                    DB::table('auctions')->where('id', $auctionId)->update($auction + ['updated_at' => now()]);
                }
                $known = DB::table('auction_schedules')->where('auction_id', $auctionId)->whereIn('public_id', array_column($schedules, 'id'))->limit(20)->get(['id', 'public_id'])->keyBy('public_id');
                $rows = [];
                $kept = [];
                foreach ($schedules as $schedule) {
                    $scheduleId = $schedule['id'] ?? strtolower((string) Str::ulid());
                    abort_if(isset($schedule['id']) && ! $known->has($scheduleId), 422, 'Choose an existing schedule belonging to this auction.');
                    unset($schedule['id']);
                    $rows[] = $schedule + ['starts_at' => null, 'venue' => null, 'public_id' => $scheduleId, 'auction_id' => $auctionId, 'updated_at' => now()];
                    $kept[] = $scheduleId;
                }
                DB::table('auction_schedules')->where('auction_id', $auctionId)->whereNotIn('public_id', $kept)->update(['status' => 'cancelled', 'updated_at' => now()]);
                DB::table('auction_schedules')->upsert($rows, ['public_id'], ['starts_at', 'deadline_at', 'venue', 'status', 'updated_at']);
            }
            $this->audit->record($actor, $existing ? 'catalog.listing_updated' : 'catalog.listing_created', 'listing', $public, $existing ? ['status' => $existing->status, 'asking_price_minor' => $existing->asking_price_minor, 'title' => $existing->title] : [], ['status' => $row['status'], 'asking_price_minor' => $row['asking_price_minor'], 'title' => $row['title']], $data['reason']);
            if (array_key_exists('contact_user_id', $row) && ($existing?->contact_user_id !== $row['contact_user_id'])) {
                $previousContact = $existing?->contact_user_id ? DB::table('users')->where('id', $existing->contact_user_id)->value('public_id') : null;
                $this->audit->record($actor, 'catalog.listing_contact_changed', 'listing', $public, ['contact_user_id' => $previousContact], ['contact_user_id' => $data['contact_user_id'] ?? null], $data['reason']);
            }

            return $public;
        });
    }

    public function history(User $actor, int $id, ?string $before, string $status, string $reason): void
    {
        DB::table('listing_status_history')->insert(['public_id' => strtolower((string) Str::ulid()), 'listing_id' => $id, 'previous_status' => $before, 'status' => $status, 'reason' => $reason, 'actor_id' => $actor->id]);
    }

    public function verify(User $actor, string $id, string $status, string $evidence, string $reason): void
    {
        CatalogAccess::authorize($actor, 'catalog.verify');
        CatalogTaxonomy::safeUrl($evidence);
        abort_unless(in_array($status, ['verified', 'rejected'], true), 422);
        DB::transaction(function () use ($actor, $id, $status, $evidence, $reason) {
            $reference = DB::table('property_listings')->where('public_id', $id)->firstOrFail(['property_id']);
            $physical = DB::table('properties')->where('id', $reference->property_id)->lockForUpdate()->firstOrFail(['revision']);
            $listing = DB::table('property_listings')->where('public_id', $id)->lockForUpdate()->firstOrFail();
            abort_if($listing->created_by === $actor->id, 403, 'A different administrator must independently verify the listing.');
            DB::table('listing_verifications')->insert(['public_id' => strtolower((string) Str::ulid()), 'listing_id' => $listing->id, 'status' => $status, 'evidence_url' => $evidence, 'reason' => $reason, 'reviewer_id' => $actor->id, 'property_revision' => $physical->revision, 'checked_at' => now()]);
            DB::table('property_listings')->where('id', $listing->id)->update(['last_checked_at' => $status === 'verified' ? now() : null, 'verified_property_revision' => $status === 'verified' ? $physical->revision : null, 'updated_at' => now()]);
            if ($status === 'rejected' && in_array($listing->status, ['pending_verification', 'published'], true)) {
                DB::table('property_listings')->where('id', $listing->id)->update(['status' => 'rejected']);
                $this->history($actor, $listing->id, $listing->status, 'rejected', $reason);
            }
            $this->audit->record($actor, 'catalog.listing_verified', 'listing', $id, ['status' => $listing->status], ['verification_status' => $status], $reason);
        });
    }

    public function transition(User $actor, string $id, string $status, string $reason): void
    {
        $this->transitionMany($actor, [$id], $status, $reason);
    }

    /** @param list<string> $ids */
    public function transitionMany(User $actor, array $ids, string $status, string $reason): int
    {
        CatalogAccess::authorize($actor, 'catalog.manage');
        abort_unless(count($ids) > 0 && count($ids) <= config('catalog.bulk_limit'), 422);

        return DB::transaction(function () use ($actor, $ids, $status, $reason) {
            // Property edits and verification use the same property-then-listing lock order.
            // This keeps a listing from being published while its verified facts change.
            $propertyIds = DB::table('property_listings')->whereIn('public_id', $ids)
                ->orderBy('property_id')->distinct()->pluck('property_id');
            DB::table('properties')->whereIn('id', $propertyIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $rows = DB::table('property_listings as l')->join('properties as p', 'p.id', '=', 'l.property_id')->join('property_sources as s', 's.id', '=', 'l.source_id')->join('property_types as t', 't.id', '=', 'p.property_type_id')
                ->whereIn('l.public_id', $ids)->select(['l.id', 'l.public_id', 'l.status', 'l.last_checked_at', 'l.transaction_type', 'l.expires_at', 'p.archived_at', 'p.revision as property_revision', 'l.verified_property_revision', 's.active as source_active', 't.active as type_active'])
                ->selectRaw("EXISTS(SELECT 1 FROM property_locations pl WHERE pl.property_id=p.id) AS has_location, EXISTS(SELECT 1 FROM auctions a JOIN auction_schedules sch ON sch.auction_id=a.id WHERE a.listing_id=l.id AND sch.status='scheduled' AND sch.deadline_at>NOW()) AS upcoming_auction")
                ->lock('FOR UPDATE OF l')->limit(config('catalog.bulk_limit'))->get();
            abort_unless($rows->count() === count(array_unique($ids)), 404);
            $mayPublish = $status === 'published' && $actor->hasPermission('catalog.verify');
            $history = [];
            foreach ($rows as $row) {
                abort_unless(in_array($status, config('catalog.transitions.'.$row->status, []), true), 422, 'This listing lifecycle transition is not allowed.');
                if ($status === 'published') {
                    abort_unless($mayPublish, 403);
                    abort_unless($row->last_checked_at && $row->verified_property_revision === $row->property_revision && $row->source_active && $row->type_active && ! $row->archived_at && $row->has_location, 422, 'Publication requires current independent verification, a licensed active source, active type and a located property.');
                    abort_if($row->expires_at && $row->expires_at <= now()->toDateTimeString(), 422, 'The listing has expired.');
                    abort_if($row->transaction_type === 'auction' && ! $row->upcoming_auction, 422, 'An auction requires a future scheduled deadline.');
                }
                $history[] = ['public_id' => strtolower((string) Str::ulid()), 'listing_id' => $row->id, 'previous_status' => $row->status, 'status' => $status, 'reason' => $reason, 'actor_id' => $actor->id];
            }
            DB::table('listing_status_history')->insert($history);
            $update = ['status' => $status, 'updated_at' => now()];
            if ($status === 'published') {
                $update['published_at'] = now();
            }
            if ($status === 'pending_verification') {
                $update['last_checked_at'] = null;
                $update['verified_property_revision'] = null;
            }
            DB::table('property_listings')->whereIn('id', $rows->pluck('id'))->update($update);
            $this->audit->record($actor, 'catalog.lifecycle_changed', 'listing_batch', hash('sha256', implode(',', $ids)), [], ['status' => $status], $reason);

            return $rows->count();
        });
    }
}

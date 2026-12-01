<?php

namespace App\Modules\Catalog\Application;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class CatalogRead
{
    public function property(string $id): \stdClass
    {
        $p = DB::table('properties as p')->join('property_types as t', 't.id', '=', 'p.property_type_id')->join('property_locations as loc', 'loc.property_id', '=', 'p.id')
            ->join('geography_cities as c', 'c.id', '=', 'loc.city_id')->leftJoin('geography_barangays as b', 'b.id', '=', 'loc.barangay_id')
            ->where('p.public_id', $id)->first(['p.public_id as id', 'p.title', 'p.canonical_reference', 'p.lot_area', 'p.floor_area', 'p.bedrooms', 'p.bathrooms', 'p.archived_at', 't.public_id as property_type_id', 'loc.private_address', 'loc.coordinate_precision', 'loc.coordinate_confidence', 'loc.publication_authorization', 'p.id as internal', 'c.name as city', 'b.name as barangay', DB::raw('COALESCE(b.public_id,c.public_id) as place_id'), DB::raw('ST_Y(loc.private_point::geometry) as latitude'), DB::raw('ST_X(loc.private_point::geometry) as longitude')]);
        abort_unless($p !== null, 404);
        $p->private_address = $p->private_address ? Crypt::decryptString($p->private_address) : null;
        $p->feature_options = DB::table('property_feature_values as v')->join('property_features as f', 'f.id', '=', 'v.feature_id')->where('property_id', $p->internal)->limit(50)->get(['f.public_id as id', 'f.name']);
        $p->feature_ids = $p->feature_options->pluck('id');
        $p->media = DB::table('property_media')->where('property_id', $p->internal)->orderByDesc('id')->limit(25)->get(['public_id as id', 'alt', 'status', 'sort_order']);
        unset($p->internal);

        return $p;
    }

    public function listing(string $id): \stdClass
    {
        $l = DB::table('property_listings as l')->join('properties as p', 'p.id', '=', 'l.property_id')->join('property_sources as s', 's.id', '=', 'l.source_id')->leftJoin('users as contact', 'contact.id', '=', 'l.contact_user_id')->where('l.public_id', $id)
            ->select(['l.public_id as id', 'p.public_id as property_id', 'p.title as property_title', 's.public_id as source_id', 's.name as source', 'contact.public_id as contact_user_id', 'l.external_reference', 'l.original_url', 'l.title', 'l.description', 'l.transaction_type', 'l.rental_period', 'l.status', 'l.asking_price_minor', 'l.foreclosed', 'l.bank_acquired', 'l.government_acquired', 'l.resale', 'l.distressed', 'l.distress_evidence_url', 'l.last_checked_at', 'l.expires_at', 'l.id as internal'])->firstOrFail();
        $l->contact = DB::table('listing_contacts')->where('listing_id', $l->internal)->first(['name', 'email', 'phone', 'publication_authorized']);
        $l->asset = DB::table('acquired_asset_inventory')->where('listing_id', $l->internal)->first(['institution', 'inventory_reference', 'occupancy_status', 'property_condition', 'payment_terms', 'source_document_url', 'restrictions', 'appraised_value_minor', 'appraisal_source_url']);
        $a = DB::table('auctions')->where('listing_id', $l->internal)->first(['id', 'institution', 'minimum_bid_minor', 'appraised_value_minor', 'appraisal_source_url', 'payment_terms', 'source_document_url', 'restrictions']);
        if ($a) {
            $a->schedules = DB::table('auction_schedules')->where('auction_id', $a->id)->where('status', 'scheduled')->orderBy('deadline_at')->limit(20)->get(['public_id as id', 'starts_at', 'deadline_at', 'venue', 'status']);
            unset($a->id);
        }
        $l->auction = $a;
        $l->transitions = config('catalog.transitions.'.$l->status, []);
        $l->verifications = DB::table('listing_verifications')->where('listing_id', $l->internal)->orderByDesc('checked_at')->limit(5)->get(['public_id as id', 'status', 'evidence_url', 'reason', 'checked_at']);
        unset($l->internal);

        return $l;
    }
}

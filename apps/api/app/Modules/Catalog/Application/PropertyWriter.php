<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Geography\Application\Places;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class PropertyWriter
{
    public function __construct(private Places $places, private SecurityAudit $audit) {}

    /** @param array<string,mixed> $input */
    public function save(User $actor, array $input, ?string $id = null): string
    {
        CatalogAccess::authorize($actor, 'catalog.manage');
        $existing = $id ? DB::table('properties')->where('public_id', $id)->firstOrFail() : null;
        $data = validator($input, [
            'canonical_reference' => ['required', 'string', 'max:120', Rule::unique('properties')->ignore($existing?->id)], 'title' => ['required', 'string', 'max:160'],
            'property_type_id' => ['required', 'ulid', Rule::exists('property_types', 'public_id')->where('active', true)],
            'lot_area' => ['nullable', 'decimal:0,2', 'min:0', 'max:999999999999'], 'floor_area' => ['nullable', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:100'], 'bathrooms' => ['nullable', 'integer', 'min:0', 'max:100'],
            'place_id' => ['required', 'ulid'], 'private_address' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'], 'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'coordinate_precision' => ['required', Rule::in(['unknown', 'approximate', 'exact'])], 'coordinate_confidence' => ['nullable', 'numeric', 'between:0,1'],
            'publication_authorization' => ['nullable', 'string', 'min:10', 'max:2000', 'required_if:coordinate_precision,exact'],
            'feature_ids' => ['sometimes', 'array', 'max:50'], 'feature_ids.*' => ['ulid', 'distinct', Rule::exists('property_features', 'public_id')->where('active', true)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        abort_if($data['coordinate_precision'] !== 'unknown' && (! isset($data['latitude']) || ! isset($data['longitude'])), 422, 'Coordinates are required for a known precision.');
        $hierarchy = $this->places->hierarchy($data['place_id']);

        return DB::transaction(function () use ($actor, $data, $existing, $id, $hierarchy) {
            $public = $id ?? strtolower((string) Str::ulid());
            $before = [];
            $row = array_intersect_key($data, array_flip(['canonical_reference', 'title', 'lot_area', 'floor_area', 'bedrooms', 'bathrooms']));
            $row['property_type_id'] = DB::table('property_types')->where('public_id', $data['property_type_id'])->value('id');
            $row['updated_at'] = now();
            if ($existing) {
                $locked = DB::table('properties')->where('id', $existing->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->archived_at === null, 422, 'Archived physical properties cannot be edited.');
                $before = ['title' => $locked->title];
                DB::table('properties')->where('id', $locked->id)->update($row + ['revision' => DB::raw('revision+1')]);
                $internal = $existing->id;
                // Editing physical facts invalidates every published offer until independently checked again.
                DB::table('listing_status_history')->insertUsing(['listing_id', 'previous_status', 'status', 'reason', 'actor_id'], DB::table('property_listings')->where('property_id', $internal)->where('status', 'published')->select('id')->selectRaw("'published','pending_verification',?,?", [$data['reason'], $actor->id]));
                DB::table('property_listings')->where('property_id', $internal)->where('status', 'published')->update(['status' => 'pending_verification', 'last_checked_at' => null, 'verified_property_revision' => null, 'updated_at' => now()]);
            } else {
                $internal = DB::table('properties')->insertGetId($row + ['public_id' => $public, 'slug' => Str::slug($data['title']).'-'.$public, 'created_by' => $actor->id]);
            }
            $location = $hierarchy + ['private_address' => isset($data['private_address']) ? Crypt::encryptString($data['private_address']) : null, 'coordinate_precision' => $data['coordinate_precision'], 'coordinate_confidence' => $data['coordinate_confidence'] ?? null, 'publication_authorization' => $data['publication_authorization'] ?? null, 'updated_at' => now()];
            $point = isset($data['longitude'],$data['latitude']) ? 'SRID=4326;POINT('.(float) $data['longitude'].' '.(float) $data['latitude'].')' : null;
            if (DB::table('property_locations')->where('property_id', $internal)->exists()) {
                DB::table('property_locations')->where('property_id', $internal)->update($location);
            } else {
                DB::table('property_locations')->insert($location + ['property_id' => $internal, 'public_id' => strtolower((string) Str::ulid())]);
            }
            DB::update("UPDATE property_locations SET private_point=ST_GeogFromText(?), public_point=CASE WHEN coordinate_precision='exact' THEN ST_GeomFromEWKT(?) WHEN coordinate_precision='approximate' THEN ST_SnapToGrid(ST_GeomFromEWKT(?),?) ELSE NULL END WHERE property_id=?", [$point, $point, $point, config('catalog.public_coordinate_grid'), $internal]);
            if (array_key_exists('feature_ids', $data)) {
                $features = DB::table('property_features')->whereIn('public_id', $data['feature_ids'])->pluck('id');
                DB::table('property_feature_values')->where('property_id', $internal)->delete();
                $rows = $features->map(fn ($feature) => ['property_id' => $internal, 'feature_id' => $feature])->all();
                if ($rows !== []) {
                    DB::table('property_feature_values')->insert($rows);
                }
            }
            $this->audit->record($actor, $existing ? 'catalog.property_updated' : 'catalog.property_created', 'property', $public, $before, ['title' => $data['title']], $data['reason']);

            return $public;
        });
    }

    public function archive(User $actor, string $id, string $reason): void
    {
        CatalogAccess::authorize($actor, 'catalog.manage');
        DB::transaction(function () use ($actor, $id, $reason) {
            $property = DB::table('properties')->where('public_id', $id)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('property_listings')->where('property_id', $property->id)->whereNotIn('status', ['draft', 'archived', 'rejected'])->exists(), 422, 'Archive or reject active offers before archiving this property.');
            DB::table('properties')->where('id', $property->id)->update(['archived_at' => now(), 'updated_at' => now()]);
            $this->audit->record($actor, 'catalog.property_archived', 'property', $id, ['status' => 'active'], ['status' => 'archived'], $reason);
        });
    }
}

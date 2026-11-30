<?php

namespace App\Modules\Geography\Application;

use App\Modules\Identity\Application\PrivilegedAccess as CatalogAccess;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Places
{
    private const TABLES = ['region' => 'geography_regions', 'province' => 'geography_provinces', 'city' => 'geography_cities', 'barangay' => 'geography_barangays'];

    public function __construct(private SecurityAudit $audit) {}

    /** @param array<string,mixed> $input */
    public function save(User $actor, array $input, ?string $id = null): string
    {
        CatalogAccess::authorize($actor, 'catalog.taxonomy');
        $data = validator($input, ['name' => ['required', 'string', 'max:160'], 'level' => ['required', Rule::in(array_keys(self::TABLES))], 'psgc_code' => ['nullable', 'regex:/^[0-9]{10}$/'], 'official_source_url' => ['nullable', 'url:https', 'max:2000', 'required_with:psgc_code'], 'revision_date' => ['nullable', 'date_format:Y-m-d', 'required_with:psgc_code'], 'parent_id' => ['nullable', 'ulid', 'required_unless:level,region'], 'reason' => ['required', 'string', 'min:5', 'max:500']])->validate();

        return DB::transaction(function () use ($actor, $data, $id) {
            DB::select('SELECT pg_advisory_xact_lock(73003)');
            $table = self::TABLES[$data['level']];
            $existing = $id ? DB::table($table)->where('public_id', $id)->lockForUpdate()->firstOrFail() : null;
            $parent = empty($data['parent_id']) ? null : DB::table('geographic_places')->where('public_id', $data['parent_id'])->firstOrFail();
            $row = ['name' => $data['name'], 'psgc_code' => $data['psgc_code'] ?? null, 'official_source_url' => $data['official_source_url'] ?? null, 'revision_date' => $data['revision_date'] ?? null, 'updated_at' => now()];
            if ($row['psgc_code'] !== null) {
                if (DB::table('geographic_places')->where('psgc_code', $row['psgc_code'])->when($id, fn ($q) => $q->where('public_id', '<>', $id))->exists()) {
                    throw ValidationException::withMessages(['psgc_code' => ['This geographic identifier already exists.']]);
                }
                $host = parse_url($row['official_source_url'], PHP_URL_HOST);
                abort_unless(is_string($host) && ($host === 'psa.gov.ph' || str_ends_with($host, '.psa.gov.ph')), 422, 'PSGC identifiers require an official PSA source.');
            }
            if ($data['level'] === 'province') {
                abort_unless($parent?->level === 'region', 422);
                $row['region_id'] = DB::table('geography_regions')->where('public_id', $parent->public_id)->value('id');
            }
            if ($data['level'] === 'city') {
                abort_unless(in_array($parent?->level, ['region', 'province'], true), 422);
                $province = $parent->level === 'province' ? DB::table('geography_provinces')->where('public_id', $parent->public_id)->firstOrFail() : null;
                $row['region_id'] = $province->region_id ?? DB::table('geography_regions')->where('public_id', $parent->public_id)->value('id');
                $row['province_id'] = $province?->id;
            }
            if ($data['level'] === 'barangay') {
                abort_unless($parent?->level === 'city', 422);
                $row['city_id'] = DB::table('geography_cities')->where('public_id', $parent->public_id)->value('id');
            }
            if ($existing) {
                foreach (['region_id', 'province_id', 'city_id'] as $key) {
                    if (array_key_exists($key, $row) && $row[$key] !== $existing->{$key}) {
                        throw ValidationException::withMessages(['parent_id' => ['Geographic parent changes require a reviewed migration.']]);
                    }
                }
                DB::table($table)->where('id', $existing->id)->update($row);
                $public = $id;
            } else {
                $public = strtolower((string) Str::ulid());
                DB::table($table)->insert($row + ['public_id' => $public]);
            }
            $this->audit->record($actor, 'geography.saved', 'location', $public, $existing ? ['name' => $existing->name, 'psgc_code' => $existing->psgc_code] : [], ['name' => $row['name'], 'psgc_code' => $row['psgc_code']], $data['reason']);

            return $public;
        });
    }

    /** @return array{region_id:int,province_id:?int,city_id:int,barangay_id:?int} */
    public function hierarchy(string $public): array
    {
        $place = DB::table('geographic_places')->where('public_id', $public)->firstOrFail();
        abort_unless(in_array($place->level, ['city', 'barangay'], true), 422, 'Choose a city, municipality or barangay.');
        $city = DB::table('geography_cities')->where('public_id', $place->level === 'city' ? $place->public_id : $place->parent_id)->firstOrFail();
        $barangay = $place->level === 'barangay' ? DB::table('geography_barangays')->where('public_id', $public)->value('id') : null;

        return ['region_id' => $city->region_id, 'province_id' => $city->province_id, 'city_id' => $city->id, 'barangay_id' => $barangay];
    }

    public function remove(User $actor, string $id, string $reason): void
    {
        CatalogAccess::authorize($actor, 'catalog.taxonomy');
        $place = DB::table('geographic_places')->where('public_id', $id)->firstOrFail();
        try {
            DB::transaction(function () use ($actor, $place, $id, $reason) {
                DB::table(self::TABLES[$place->level])->where('public_id', $id)->delete();
                $this->audit->record($actor, 'geography.removed', 'location', $id, ['name' => $place->name, 'level' => $place->level], ['status' => 'removed'], $reason);
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['location' => ['This location is in use and cannot be removed.']]);
        }
    }
}

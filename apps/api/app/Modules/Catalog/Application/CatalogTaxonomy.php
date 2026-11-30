<?php

namespace App\Modules\Catalog\Application;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CatalogTaxonomy
{
    public function __construct(private SecurityAudit $audit) {}

    /** @param array<string,mixed> $input */
    public function save(User $actor, string $resource, array $input, ?string $id = null): string
    {
        CatalogAccess::authorize($actor, 'catalog.taxonomy');
        $table = match ($resource) {
            'property-types' => 'property_types','sources' => 'property_sources','features' => 'property_features',default => abort(404)
        };
        $existing = $id ? DB::table($table)->where('public_id', $id)->firstOrFail() : null;
        $rules = ['name' => ['required', 'string', 'max:160'], 'active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500']];
        if ($resource === 'sources') {
            $rules += ['website_url' => ['required', 'url:https', 'max:2000'], 'reuse_authorization' => ['required', 'string', 'min:10', 'max:2000']];
        } else {
            $rules += ['key' => ['required', 'alpha_dash:ascii', 'max:80', Rule::unique($table, 'key')->ignore($existing?->id)]];
        }
        if ($resource === 'property-types') {
            $rules['category'] = ['required', Rule::in(['residential', 'land', 'commercial'])];
        }
        $data = validator($input, $rules)->validate();
        $reason = $data['reason'];
        unset($data['reason']);
        if ($resource === 'sources') {
            self::safeUrl($data['website_url']);
        }

        return DB::transaction(function () use ($actor, $table, $data, $existing, $id, $reason) {
            $public = $id ?? strtolower((string) Str::ulid());
            $before = [];
            if ($existing) {
                $current = DB::table($table)->where('id', $existing->id)->lockForUpdate()->firstOrFail();
                $before = ['name' => $current->name, 'active' => $current->active];
                if (isset($current->key)) {
                    $before['key'] = $current->key;
                }
                if (isset($current->category)) {
                    $before['category'] = $current->category;
                }
                DB::table($table)->where('id', $current->id)->update($data + ['updated_at' => now()]);
            } else {
                DB::table($table)->insert($data + ['public_id' => $public]);
            }
            $this->audit->record($actor, 'catalog.taxonomy_saved', $table, $public, $before, ['name' => $data['name'], 'active' => $data['active'], 'key' => $data['key'] ?? null, 'category' => $data['category'] ?? null], $reason);

            return $public;
        });
    }

    public static function safeUrl(string $url): void
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        abort_unless(($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port']) && str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) && ! str_ends_with($host, '.test') && ! str_ends_with($host, '.local') && $host !== 'localhost', 422, 'Use a public HTTPS source URL without credentials.');
    }
}

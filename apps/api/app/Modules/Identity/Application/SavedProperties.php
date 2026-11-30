<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SavedProperties
{
    public function __construct(private FeatureEntitlements $features, private SecurityAudit $audit) {}

    public function set(User $user, string $property, bool $saved): void
    {
        abort_unless($this->features->allows($user, 'saved_properties'), 403);
        DB::transaction(function () use ($user, $property, $saved) {
            $before = DB::table('saved_property_references')->where('user_id', $user->id)->where('property_public_id', $property)->exists();
            if ($saved) {
                DB::table('saved_property_references')->insertOrIgnore(['user_id' => $user->id, 'property_public_id' => $property, 'public_id' => strtolower((string) Str::ulid()), 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('saved_property_references')->where('user_id', $user->id)->where('property_public_id', $property)->delete();
            }
            $this->audit->record($user, $saved ? 'account.property_saved' : 'account.property_unsaved', 'property', $property, ['saved' => $before], ['saved' => $saved]);
        });
    }
}

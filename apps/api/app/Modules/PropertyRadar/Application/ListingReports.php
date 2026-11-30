<?php

namespace App\Modules\PropertyRadar\Application;

use App\Modules\Catalog\Application\CatalogAccess;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ListingReports
{
    public function __construct(private DiscoveryQuery $discovery, private SecurityAudit $audit) {}

    /** @param array<string,mixed> $input */
    public function create(User $user, string $listing, array $input): void
    {
        $data = validator($input, ['category' => ['required', Rule::in(['price', 'location', 'availability', 'details', 'duplicate', 'other'])], 'statement' => ['required', 'string', 'min:10', 'max:1000']])->validate();
        $offer = $this->discovery->published()->where('l.public_id', $listing)->first(['l.id']);
        abort_unless($offer !== null, 404);
        DB::transaction(function () use ($user, $listing, $offer, $data) {
            User::query()->where('id', $user->id)->lockForUpdate()->firstOrFail();
            if (! DB::table('listing_reports')->where('listing_id', $offer->id)->where('reporter_id', $user->id)->where('status', 'pending')->exists()) {
                DB::table('listing_reports')->insert($data + ['listing_id' => $offer->id, 'reporter_id' => $user->id, 'public_id' => strtolower((string) Str::ulid())]);
            }
            $this->audit->record($user, 'propertyradar.inaccuracy_reported', 'listing', $listing);
        });
    }

    public function review(User $actor, string $id, string $status, string $reason): void
    {
        CatalogAccess::authorize($actor, 'catalog.verify');
        abort_unless(in_array($status, ['resolved', 'dismissed'], true), 422);
        DB::transaction(function () use ($actor, $id, $status, $reason) {
            $report = DB::table('listing_reports')->where('public_id', $id)->where('status', 'pending')->lockForUpdate()->firstOrFail();
            abort_if($report->reporter_id === $actor->id, 403, 'Another administrator must review your report.');
            DB::table('listing_reports')->where('id', $report->id)->update(['status' => $status, 'review_reason' => $reason, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'updated_at' => now()]);
            $this->audit->record($actor, 'propertyradar.report_reviewed', 'listing_report', $id, ['status' => $report->status], ['status' => $status], $reason);
        });
    }
}

<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;

final class OrganizationAdministration
{
    public function __construct(private SecurityAudit $audit) {}

    public function status(User $actor, string $id, string $status, string $reason): void
    {
        abort_unless($actor->hasPermission('organizations.manage'), 403);
        DB::transaction(function () use ($actor, $id, $status, $reason) {
            $org = DB::table('organizations')->where('public_id', $id)->lockForUpdate()->firstOrFail();
            DB::table('organizations')->where('id', $org->id)->update(['status' => $status, 'updated_at' => now()]);
            $this->audit->record($actor, 'administration.organization_status_changed', 'organization', $id, ['status' => $org->status], ['status' => $status], $reason);
        });
    }

    public function review(User $actor, string $id, string $status, string $reason): void
    {
        abort_unless($actor->hasPermission('verification.review'), 403);
        DB::transaction(function () use ($actor, $id, $status, $reason) {
            $initial = DB::table('verification_requests')->where('public_id', $id)->firstOrFail();
            $org = DB::table('organizations')->where('id', $initial->organization_id)->lockForUpdate()->firstOrFail();
            $review = DB::table('verification_requests')->where('id', $initial->id)->where('status', 'pending')->lockForUpdate()->firstOrFail();
            abort_if($review->requester_id === $actor->id || DB::table('organization_members')->where('organization_id', $org->id)->where('user_id', $actor->id)->exists(), 403, 'You cannot review your own organization.');
            DB::table('verification_requests')->where('id', $review->id)->update(['status' => $status, 'reviewer_id' => $actor->id, 'review_reason' => $reason, 'reviewed_at' => now(), 'updated_at' => now()]);
            $verification = $status === 'approved' ? 'verified' : 'rejected';
            DB::table('organizations')->where('id', $org->id)->update(['verification_status' => $verification, 'updated_at' => now()]);
            $this->audit->record($actor, 'administration.verification_reviewed', 'organization', $org->public_id, ['verification_status' => $org->verification_status], ['verification_status' => $verification], $reason);
        });
    }
}

<?php

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Application\OrganizationAccess;
use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\OrganizationInvitationMail;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class OrganizationController
{
    public function __construct(private OrganizationAccess $access, private SecurityAudit $audit, private FeatureEntitlements $features) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::page(DB::table('organizations as o')->join('organization_members as m', 'm.organization_id', '=', 'o.id')->where('m.user_id', $request->user()->id)->orderByDesc('o.id')->cursorPaginate(25, ['o.id', 'o.public_id', 'o.name', 'o.type', 'o.status', 'o.verification_status', 'm.role']), ApiResponse::publicIdentifier(...));
    }

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'type' => ['required', Rule::in(config('identity.organization_types'))]]);
        $public = strtolower((string) Str::ulid());
        DB::transaction(function () use ($request, $data, $public) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->features->ensureWithin($user, 'organization.members.limit', 1);
            $id = DB::table('organizations')->insertGetId(['public_id' => $public, 'name' => $data['name'], 'type' => $data['type'], 'owner_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('organization_members')->insert(['organization_id' => $id, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now()]);
            $this->audit->record($user, 'organization.created', 'organization', $public, [], $data);
        });

        return ApiResponse::success(['id' => $public], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $org = $this->access->get($request->user(), $id);
        $owner = User::query()->findOrFail($org->owner_id);

        return ApiResponse::success(['id' => $org->public_id, 'name' => $org->name, 'type' => $org->type, 'status' => $org->status, 'verification_status' => $org->verification_status, 'owner_id' => $owner->public_id, 'active' => $request->session()->get('identity.organization') === $org->public_id, 'is_owner' => $org->owner_id === $request->user()->id, 'permissions' => $org->permissions, 'roles' => array_keys(config('identity.organization_roles'))]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $id, $data) {
            $org = $this->access->get($request->user(), $id, 'organization.update', true);
            DB::table('organizations')->where('id', $org->id)->update(['name' => $data['name'], 'updated_at' => now()]);
            $this->audit->record($request->user(), 'organization.updated', 'organization', $id, ['name' => $org->name], ['name' => $data['name']], $data['reason']);
        });

        return ApiResponse::success(['message' => 'Organization updated.']);
    }

    public function switch(Request $request, string $id): JsonResponse
    {
        $this->access->get($request->user(), $id);
        $request->session()->put('identity.organization', $id);

        return ApiResponse::success(['message' => 'Organization selected.', 'id' => $id]);
    }

    public function members(Request $request, string $id): JsonResponse
    {
        $org = $this->access->get($request->user(), $id);
        $request->validate(['page' => ['integer', 'min:1', 'max:1000']]);

        return ApiResponse::page(DB::table('organization_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('organization_id', $org->id)->orderBy('m.id')->paginate(25, ['u.public_id as id', 'u.name', 'u.email', 'm.role', 'u.status']));
    }

    public function invitations(Request $request, string $id): JsonResponse
    {
        $org = $this->access->get($request->user(), $id, 'members.manage');

        return ApiResponse::page(DB::table('organization_invitations')->where('organization_id', $org->id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->cursorPaginate(25, ['id', 'public_id', 'email', 'role', 'expires_at']), ApiResponse::publicIdentifier(...));
    }

    public function invite(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'role' => ['required', Rule::in(array_keys(config('identity.organization_roles')))]]);
        $token = Str::random(64);
        $org = DB::transaction(function () use ($request, $id, $data, $token) {
            $org = $this->access->get($request->user(), $id, 'members.manage', true);
            $existing = DB::table('organization_members')->join('users', 'users.id', '=', 'organization_members.user_id')->where('organization_id', $org->id)->where('users.email', mb_strtolower($data['email']))->exists();
            abort_if($existing, 409, 'This person is already a member.');
            $pending = DB::table('organization_invitations')->where('organization_id', $org->id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
            abort_if((clone $pending)->where('email', mb_strtolower($data['email']))->exists(), 409, 'An invitation is already pending.');
            $owner = User::query()->findOrFail($org->owner_id);
            $quantity = DB::table('organization_members')->where('organization_id', $org->id)->count() + $pending->count() + 1;
            $this->features->ensureWithin($owner, 'organization.members.limit', $quantity);
            DB::table('organization_invitations')->insert(['public_id' => strtolower((string) Str::ulid()), 'organization_id' => $org->id, 'inviter_id' => $request->user()->id, 'email' => mb_strtolower($data['email']), 'role' => $data['role'], 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(config('identity.invitation_days')), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($request->user(), 'organization.invited', 'organization', $id, [], ['email' => mb_strtolower($data['email'])]);

            return $org;
        });
        Notification::route('mail', $data['email'])->notify(new OrganizationInvitationMail($org->name, $token));

        return ApiResponse::success(['message' => 'Invitation sent.'], 201);
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);
        $id = DB::transaction(function () use ($request, $data) {
            $invitation = DB::table('organization_invitations')->where('token_hash', hash('sha256', $data['token']))->firstOrFail();
            // All membership writers lock the organization first, including invitation acceptance.
            $org = DB::table('organizations')->where('id', $invitation->organization_id)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $invite = DB::table('organization_invitations')->where('id', $invitation->id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($invite->email, $request->user()->email), 403);
            $owner = User::query()->findOrFail($org->owner_id);
            $this->features->ensureWithin($owner, 'organization.members.limit', DB::table('organization_members')->where('organization_id', $org->id)->count() + 1);
            DB::table('organization_members')->insertOrIgnore(['organization_id' => $org->id, 'user_id' => $request->user()->id, 'role' => $invite->role, 'created_at' => now()]);
            DB::table('organization_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            $this->audit->record($request->user(), 'organization.invitation_accepted', 'organization', $org->public_id);

            return $org->public_id;
        });

        return ApiResponse::success(['message' => 'Invitation accepted.', 'id' => $id]);
    }

    public function revokeInvitation(Request $request, string $id, string $invitation): JsonResponse
    {
        DB::transaction(function () use ($request, $id, $invitation) {
            $org = $this->access->get($request->user(), $id, 'members.manage', true);
            $invite = DB::table('organization_invitations')->where('organization_id', $org->id)->where('public_id', $invitation)->whereNull('accepted_at')->firstOrFail();
            DB::table('organization_invitations')->where('id', $invite->id)->update(['revoked_at' => now()]);
            $this->audit->record($request->user(), 'organization.invitation_revoked', 'organization', $id);
        });

        return ApiResponse::success(['message' => 'Invitation revoked.']);
    }

    public function member(Request $request, string $id, string $member): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(config('identity.organization_roles')))], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->changeMember($request, $id, $member, $data['role'], $data['reason']);

        return ApiResponse::success(['message' => 'Member role updated.']);
    }

    public function removeMember(Request $request, string $id, string $member): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->changeMember($request, $id, $member, null, $data['reason']);

        return ApiResponse::success(['message' => 'Member removed.']);
    }

    private function changeMember(Request $request, string $id, string $member, ?string $role, string $reason): void
    {
        DB::transaction(function () use ($request, $id, $member, $role, $reason) {
            $org = $this->access->get($request->user(), $id, 'members.manage', true);
            $user = User::query()->where('public_id', $member)->firstOrFail();
            abort_if($user->id === $org->owner_id, 422, 'Transfer ownership before changing the owner membership.');
            $query = DB::table('organization_members')->where('organization_id', $org->id)->where('user_id', $user->id);
            $row = (clone $query)->firstOrFail();
            if ($role === null) {
                $query->delete();
            } else {
                $query->update(['role' => $role]);
            }
            $this->audit->record($request->user(), $role === null ? 'organization.member_removed' : 'organization.member_updated', 'organization', $id, ['member_id' => $member, 'role_ids' => [$row->role]], ['member_id' => $member, 'role_ids' => $role === null ? [] : [$role]], $reason);
        });
    }

    public function transfer(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'ulid'], 'password' => ['required', 'current_password:web'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $id, $data) {
            $org = $this->access->get($request->user(), $id, 'members.manage', true);
            abort_unless($org->owner_id === $request->user()->id, 403);
            $target = User::query()->where('public_id', $data['user_id'])->where('status', 'active')->whereNotNull('email_verified_at')->lockForUpdate()->firstOrFail();
            abort_if($target->id === $org->owner_id, 422);
            abort_unless(DB::table('organization_members')->where('organization_id', $org->id)->where('user_id', $target->id)->exists(), 422);
            $this->features->ensureWithin($target, 'organization.members.limit', DB::table('organization_members')->where('organization_id', $org->id)->count());
            DB::table('organizations')->where('id', $org->id)->update(['owner_id' => $target->id, 'updated_at' => now()]);
            DB::table('organization_members')->where('organization_id', $org->id)->where('user_id', $org->owner_id)->update(['role' => 'manager']);
            DB::table('organization_members')->where('organization_id', $org->id)->where('user_id', $target->id)->update(['role' => 'owner']);
            $this->audit->record($request->user(), 'organization.ownership_transferred', 'organization', $id, ['owner_id' => $request->user()->public_id], ['owner_id' => $target->public_id], $data['reason']);
        });

        return ApiResponse::success(['message' => 'Ownership transferred.']);
    }

    public function verification(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['statement' => ['required', 'string', 'min:20', 'max:1000']]);
        DB::transaction(function () use ($request, $id, $data) {
            $org = $this->access->get($request->user(), $id, 'verification.request', true);
            abort_if($org->verification_status === 'verified', 409);
            abort_if(DB::table('verification_requests')->where('organization_id', $org->id)->where('status', 'pending')->exists(), 409);
            DB::table('verification_requests')->insert(['public_id' => strtolower((string) Str::ulid()), 'organization_id' => $org->id, 'requester_id' => $request->user()->id, 'statement' => $data['statement'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('organizations')->where('id', $org->id)->update(['verification_status' => 'pending']);
            $this->audit->record($request->user(), 'organization.verification_requested', 'organization', $id);
        });

        return ApiResponse::success(['message' => 'Verification request submitted.'], 201);
    }
}

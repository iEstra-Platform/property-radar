<?php

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Application\AccountSessions;
use App\Modules\Identity\Application\OwnerProtection;
use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class AccountController
{
    public function __construct(private SecurityAudit $audit, private AccountSessions $sessions, private OwnerProtection $owners, private FeatureEntitlements $entitlements) {}

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(['id' => $user->public_id, 'name' => $user->name, 'email' => $user->email, 'email_verified' => $user->hasVerifiedEmail(), 'mfa_enabled' => (bool) $user->two_factor_confirmed_at]);
    }

    public function update(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower($request->input('email'))]);
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email,'.$request->user()->id], 'password' => ['required', 'current_password:web']]);
        $user = $request->user();
        $before = $user->only(['name', 'email']);
        $changed = $user->email !== mb_strtolower($data['email']);
        DB::transaction(function () use ($user, $data, $before, $changed) {
            $user->forceFill(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'email_verified_at' => $changed ? null : $user->email_verified_at])->save();
            $this->audit->record($user, 'account.profile_updated', 'user', $user->public_id, $before, $user->only(['name', 'email']));
            if ($changed) {
                $this->sessions->revokeAll($user);
            }
        });
        if ($changed) {
            $user->sendEmailVerificationNotification();
            $this->sessions->end($request);
        }

        return ApiResponse::success(['message' => $changed ? 'Profile updated. Sign in again and verify your new email.' : 'Profile updated.', 'signed_out' => $changed]);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'current_password:web'], 'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(config('identity.password_minimum'))]]);
        $user = $request->user();
        DB::transaction(function () use ($user, $data) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->forceFill(['password' => $data['password']])->save();
            $this->sessions->revokeAll($locked);
            $this->audit->record($locked, 'account.password_changed', 'user', $locked->public_id);
        });
        $this->sessions->end($request);

        return ApiResponse::success(['message' => 'Password changed. Sign in again.']);
    }

    public function sessions(Request $request): JsonResponse
    {
        $hash = hash('sha256', $request->session()->getId());
        $page = DB::table('account_sessions')->where('user_id', $request->user()->id)->whereNull('revoked_at')->where('last_active_at', '>=', now()->subMinutes(config('session.lifetime')))->orderByDesc('id')->cursorPaginate(25, ['id', 'public_id', 'device', 'created_at', 'last_active_at', 'session_hash']);

        return ApiResponse::page($page, function ($row) use ($hash) {
            $row->current = hash_equals($hash, $row->session_hash);
            unset($row->session_hash);

            return ApiResponse::publicIdentifier($row);
        });
    }

    public function revoke(Request $request, string $id): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        $session = DB::table('account_sessions')->where('public_id', $id)->where('user_id', $request->user()->id)->firstOrFail();
        DB::transaction(function () use ($request, $session, $id) {
            DB::table('account_sessions')->where('id', $session->id)->update(['revoked_at' => now()]);
            $this->audit->record($request->user(), 'account.session_revoked', 'session', $id);
        });
        if (hash_equals($session->session_hash, hash('sha256', $request->session()->getId()))) {
            $this->sessions->end($request);
        }

        return ApiResponse::success(['message' => 'Session revoked.']);
    }

    public function revokeAll(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->sessions->revokeAll($user);
            $this->audit->record($user, 'account.sessions_revoked', 'user', $user->public_id);
        });
        $this->sessions->end($request);

        return ApiResponse::success(['message' => 'All sessions revoked.']);
    }

    public function deactivate(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'current_password:web'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $data) {
            $this->owners->lock();
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->owners->ensureRemovable($user);
            $this->owners->ensureNoActiveOwnedOrganizations($user);
            $user->forceFill(['status' => 'deactivated'])->save();
            $this->sessions->revokeAll($user);
            $this->audit->record($user, 'account.deactivated', 'user', $user->public_id, ['status' => 'active'], ['status' => 'deactivated'], $data['reason']);
        });
        $this->sessions->end($request);

        return ApiResponse::success(['message' => 'Account deactivated.']);
    }

    public function deletion(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'current_password:web'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $data) {
            $this->owners->lock();
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->owners->ensureRemovable($user);
            $this->owners->ensureNoActiveOwnedOrganizations($user);
            if (DB::table('account_deletion_requests')->where('user_id', $user->id)->where('status', 'pending')->exists()) {
                return;
            } DB::table('account_deletion_requests')->insert(['public_id' => strtolower((string) Str::ulid()), 'user_id' => $user->id, 'reason' => $data['reason'], 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($user, 'account.deletion_requested', 'user', $user->public_id, [], [], $data['reason']);
        });

        return ApiResponse::success(['message' => 'Deletion request recorded for privacy review.']);
    }

    public function preferences(Request $request): JsonResponse
    {
        $row = DB::table('notification_preferences')->where('user_id', $request->user()->id)->first();

        return ApiResponse::success(['categories' => $row ? json_decode($row->categories, true) : array_fill_keys(config('identity.notification_categories'), false), 'alert_interval_minutes' => $row->alert_interval_minutes ?? $this->entitlements->minimumInterval($request->user(), 'alerts.minimum_interval_minutes')]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $keys = implode(',', config('identity.notification_categories'));
        $data = $request->validate(['categories' => ['required', 'array:'.$keys], 'categories.*' => ['boolean'], 'alert_interval_minutes' => ['required', 'integer', 'min:'.$this->entitlements->minimumInterval($request->user(), 'alerts.minimum_interval_minutes'), 'max:525600']]);
        DB::transaction(function () use ($request, $data) {
            DB::table('notification_preferences')->updateOrInsert(['user_id' => $request->user()->id], ['categories' => json_encode($data['categories'], JSON_THROW_ON_ERROR), 'alert_interval_minutes' => $data['alert_interval_minutes'], 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($request->user(), 'account.preferences_updated', 'user', $request->user()->public_id, [], $data);
        });

        return ApiResponse::success(['message' => 'Preferences saved.']);
    }

    public function entitlements(Request $request): JsonResponse
    {
        return ApiResponse::success($this->entitlements->forUser($request->user()));
    }

    public function saved(Request $request): JsonResponse
    {
        abort_unless($this->entitlements->allows($request->user(), 'saved_properties'), 403);

        return ApiResponse::page(DB::table('saved_property_references')->where('user_id', $request->user()->id)->orderByDesc('id')->cursorPaginate(25, ['id', 'public_id', 'property_public_id', 'created_at']), ApiResponse::publicIdentifier(...));
    }

    public function activity(Request $request): JsonResponse
    {
        return ApiResponse::page(DB::table('audit_events')->where('actor_id', $request->user()->id)->orderByDesc('occurred_at')->orderByDesc('id')->cursorPaginate(25, ['id', 'public_id', 'action', 'occurred_at']), ApiResponse::publicIdentifier(...));
    }
}

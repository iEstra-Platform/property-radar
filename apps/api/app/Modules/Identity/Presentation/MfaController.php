<?php

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Application\MultiFactor;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MfaController
{
    public function __construct(private MultiFactor $mfa, private SecurityAudit $audit) {}

    private function password(Request $request): void
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
    }

    private function complete(Request $request): void
    {
        $old = hash('sha256', $request->session()->getId());
        $request->session()->regenerate();
        DB::table('account_sessions')->where('session_hash', $old)->update(['session_hash' => hash('sha256', $request->session()->getId())]);
        $request->session()->put(['identity.mfa' => true, 'identity.mfa_at' => now()->getTimestamp()]);
    }

    public function enroll(Request $request): JsonResponse
    {
        $this->password($request);
        $setup = DB::transaction(function () use ($request) {
            $setup = $this->mfa->enroll($request->user());
            $this->audit->record($request->user(), 'mfa.enrollment_started', 'user', $request->user()->public_id);

            return $setup;
        });

        return ApiResponse::success($setup);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null, 409);
        $codes = DB::transaction(function () use ($user, $data) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($locked->two_factor_confirmed_at !== null, 409);
            $this->mfa->verify($locked, $data['code'], false);
            $locked->forceFill(['two_factor_confirmed_at' => now()])->save();
            $codes = $this->mfa->recoveryCodes($locked);
            $this->audit->record($locked, 'mfa.enabled', 'user', $locked->public_id);

            return $codes;
        });
        $this->complete($request);

        return ApiResponse::success(['recovery_codes' => $codes]);
    }

    public function challenge(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        abort_unless($request->user()->two_factor_confirmed_at !== null, 403);
        DB::transaction(function () use ($request, $data) {
            $this->mfa->verify($request->user(), $data['code']);
            $this->audit->record($request->user(), 'mfa.challenge_completed', 'user', $request->user()->public_id);
        });
        $this->complete($request);

        return ApiResponse::success(['message' => 'Authentication confirmed.']);
    }

    public function disable(Request $request): JsonResponse
    {
        $this->password($request);
        abort_if($request->user()->isPrivileged(), 403, 'Privileged administrators must keep MFA enabled.');
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        DB::transaction(function () use ($request, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->mfa->verify($user, $data['code']);
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
            $this->audit->record($user, 'mfa.disabled', 'user', $user->public_id);
        });

        return ApiResponse::success(['message' => 'MFA disabled.']);
    }

    public function recovery(Request $request): JsonResponse
    {
        $this->password($request);
        abort_unless($request->user()->two_factor_confirmed_at !== null, 403);
        $codes = DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $codes = $this->mfa->recoveryCodes($user);
            $this->audit->record($user, 'mfa.recovery_rotated', 'user', $user->public_id);

            return $codes;
        });

        return ApiResponse::success(['recovery_codes' => $codes]);
    }
}

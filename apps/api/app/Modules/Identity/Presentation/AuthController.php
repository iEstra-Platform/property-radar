<?php

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Application\AccountSessions;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use App\Support\Http\ApiResponse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

final class AuthController
{
    public function __construct(private AccountSessions $sessions, private SecurityAudit $audit) {}

    public function options(): JsonResponse
    {
        return ApiResponse::success(['password_minimum' => config('identity.password_minimum'), 'organization_types' => config('identity.organization_types'), 'notification_categories' => config('identity.notification_categories')]);
    }

    public function register(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower($request->input('email'))]);
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'], 'password' => ['required', 'string', 'max:128', 'confirmed', PasswordRule::min(config('identity.password_minimum'))]]);
        $user = DB::transaction(function () use ($data) {
            $user = User::query()->create(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => $data['password']]);
            $role = DB::table('roles')->where('key', config('identity.default_role'))->where('privileged', false)->where('is_owner', false)->firstOrFail();
            DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $role->id]);
            $this->audit->record($user, 'account.registered', 'user', $user->public_id);

            return $user->refresh();
        });
        event(new Registered($user));
        Auth::guard('web')->login($user);
        $this->sessions->start($user, $request);

        return $this->state($request);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string', 'max:128']]);
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();
        // Always perform a password hash comparison, including unknown accounts.
        $hash = $user->password ?? config('identity.dummy_password_hash');
        if (! Hash::check($data['password'], $hash) || ! $user || $user->status !== 'active') {
            $this->audit->record(null, 'authentication.failed', 'authentication', 'login');
            throw ValidationException::withMessages(['email' => ['The supplied credentials could not be verified.']]);
        }
        if (Auth::guard('web')->check()) {
            $this->sessions->end($request);
        }
        Auth::guard('web')->login($user);
        $this->sessions->start($user, $request);
        $this->audit->record($user, 'authentication.logged_in', 'user', $user->public_id);

        return $this->state($request);
    }

    public function state(Request $request): JsonResponse
    {
        $user = $request->user('web');
        if (! $user) {
            return ApiResponse::success(['authenticated' => false]);
        }
        $required = $user->two_factor_confirmed_at || $user->isPrivileged();
        $complete = ! $required || (bool) $request->session()->get('identity.mfa');
        $roles = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('user_id', $user->id)->limit(30)->get(['roles.public_id as id', 'roles.name', 'roles.privileged']);
        $permissions = $complete ? DB::table('user_roles')->join('role_permissions', 'user_roles.role_id', '=', 'role_permissions.role_id')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('user_id', $user->id)->distinct()->limit(100)->pluck('permissions.key')->all() : [];

        return ApiResponse::success(['authenticated' => true, 'mfa_required' => (bool) $required && ! $complete, 'mfa_enrollment_required' => $user->isPrivileged() && ! $user->two_factor_confirmed_at, 'email_verified' => $user->hasVerifiedEmail(), 'user' => $complete ? ['id' => $user->public_id, 'name' => $user->name, 'email' => $user->email, 'status' => $user->status, 'mfa_enabled' => (bool) $user->two_factor_confirmed_at, 'roles' => $roles, 'permissions' => $permissions] : null]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->audit->record($request->user(), 'authentication.logged_out', 'user', $request->user()->public_id);
        $this->sessions->end($request);

        return ApiResponse::success(['message' => 'Signed out.']);
    }

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        Password::sendResetLink(['email' => mb_strtolower($data['email'])]);

        return ApiResponse::success(['message' => 'If the account exists, a password reset link will be sent.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'token' => ['required', 'string', 'max:200'], 'password' => ['required', 'string', 'max:128', 'confirmed', PasswordRule::min(config('identity.password_minimum'))]]);
        $data['email'] = mb_strtolower($data['email']);
        $status = Password::reset($data, function (User $user, string $password) {
            DB::transaction(function () use ($user, $password) {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);
                $user->forceFill(['password' => $password])->save();
                $this->sessions->revokeAll($user);
                $this->audit->record(null, 'account.password_reset', 'user', $user->public_id);
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => ['The password reset link is invalid or expired.']]);
        }

        return ApiResponse::success(['message' => 'Password reset. Sign in with your new password.']);
    }

    public function resend(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return ApiResponse::success(['message' => 'Verification email requested.']);
    }

    public function verify(Request $request, string $id, string $hash): JsonResponse
    {
        $user = $request->user();
        abort_unless(hash_equals($user->public_id, $id) && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            $this->audit->record($user, 'account.email_verified', 'user', $user->public_id);
        }

        return ApiResponse::success(['message' => 'Email verified.']);
    }

    public function confirmPassword(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        $request->session()->put('identity.password_at', now()->getTimestamp());

        return ApiResponse::success(['message' => 'Password confirmed.']);
    }
}

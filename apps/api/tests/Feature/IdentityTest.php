<?php

namespace Tests\Feature;

use App\Modules\Administration\Application\Audit;
use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Identity\Infrastructure\User;
use App\Modules\Identity\Infrastructure\VerificationMail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Fixture-password-123!';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withCredentials();
        $this->withHeader('Origin', 'http://localhost:8080');
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        Auth::forgetGuards();

        return $response;
    }

    private function person(string $role = 'buyer', array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['password' => self::PASSWORD])->refresh();
        $roleId = DB::table('roles')->where('key', $role)->value('id');
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $roleId]);

        return $user;
    }

    private function remember(TestResponse $response): TestResponse
    {
        $cookie = $response->getCookie(config('session.cookie'), false);
        if ($cookie) {
            $this->withUnencryptedCookie(config('session.cookie'), $cookie->getValue());
        }

        return $response;
    }

    private function login(User $user, bool $mfa = false): void
    {
        if ($mfa) {
            $user->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
        }
        $this->remember($this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]))->assertOk();
        if ($mfa) {
            $this->remember($this->postJson('/api/v1/auth/mfa/challenge', ['code' => (new Google2FA)->getCurrentOtp($user->two_factor_secret)]))->assertOk();
        }
    }

    public function test_registration_uses_cookie_and_configured_nonprivileged_role(): void
    {
        $response = $this->remember($this->postJson('/api/v1/auth/register', ['name' => 'Fixture Buyer', 'email' => 'Buyer@EXAMPLE.test', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'status' => 'active', 'role_ids' => ['platform-owner']]));
        $response->assertOk()->assertJsonPath('data.user.email', 'buyer@example.test')->assertJsonPath('data.email_verified', false);
        $user = User::query()->where('email', 'buyer@example.test')->firstOrFail();
        $this->assertFalse($user->isPrivileged());
        Notification::assertSentTo($user, VerificationMail::class);
        $response = $this->getJson('/api/v1/account/profile');
        $this->assertSame(200, $response->status(), $response->json('error.code') ?? '');
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertStringNotContainsString(self::PASSWORD, $response->getContent());
    }

    public function test_login_rejects_bad_credentials_and_suspended_accounts(): void
    {
        $user = $this->person();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        $user->forceFill(['status' => 'suspended'])->save();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertUnprocessable();
        $this->assertGuest('web');
    }

    public function test_logout_and_global_session_revocation_are_enforced(): void
    {
        $user = $this->person();
        $this->login($user);
        $this->getJson('/api/v1/account/profile')->assertOk();
        $this->deleteJson('/api/v1/account/sessions', ['password' => self::PASSWORD])->assertOk();
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
        $this->login($user->refresh());
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
    }

    public function test_revoke_a_session_is_user_scoped_and_immediate(): void
    {
        $user = $this->person();
        $other = $this->person();
        $this->login($user);
        $foreign = Str::lower((string) Str::ulid());
        DB::table('account_sessions')->insert(['public_id' => $foreign, 'user_id' => $other->id, 'session_hash' => hash('sha256', 'foreign-fixture'), 'device' => 'Fixture device', 'created_at' => now(), 'last_active_at' => now()]);
        $this->deleteJson('/api/v1/account/sessions/'.$foreign, ['password' => self::PASSWORD])->assertNotFound();
        $page = $this->getJson('/api/v1/account/sessions')->assertOk();
        $id = $page->json('data.0.id');
        $this->assertTrue($page->json('data.0.current'));
        $this->deleteJson('/api/v1/account/sessions/'.$id, ['password' => self::PASSWORD])->assertOk();
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
    }

    public function test_email_verification_is_signed_user_scoped_and_expiring(): void
    {
        $user = $this->person('buyer', ['email_verified_at' => null]);
        $this->login($user);
        $this->getJson('/api/v1/organizations')->assertForbidden();
        $path = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), ['id' => $user->public_id, 'hash' => sha1($user->email)], false);
        $this->getJson($path.'&signature=invalid')->assertForbidden();
        $this->getJson($path)->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->public_id, 'hash' => sha1($user->email)], false);
        $this->getJson($expired)->assertForbidden();
    }

    public function test_password_reset_is_generic_and_revokes_existing_sessions(): void
    {
        $user = $this->person();
        $this->login($user);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'absent@example.test'])->assertOk()->assertJsonPath('data.message', 'If the account exists, a password reset link will be sent.');
        $token = Password::createToken($user);
        $new = 'Changed-fixture-password-123!';
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => 'wrong', 'password' => $new, 'password_confirmation' => $new])->assertUnprocessable();
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => $new, 'password_confirmation' => $new])->assertOk();
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
        $this->assertTrue(Hash::check($new, $user->refresh()->password));
    }

    public function test_password_change_signs_out_every_session(): void
    {
        $user = $this->person();
        $this->login($user);
        $new = 'Changed-fixture-password-123!';
        $this->postJson('/api/v1/account/password', ['current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new])->assertOk();
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
    }

    public function test_privileged_mfa_enrollment_confirmation_and_recovery_are_required(): void
    {
        $user = $this->person('platform-owner');
        $this->login($user);
        $this->getJson('/api/v1/auth/state')->assertOk()->assertJsonPath('data.mfa_enrollment_required', true)->assertJsonPath('data.user', null);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $setup = $this->postJson('/api/v1/auth/mfa/enroll', ['password' => self::PASSWORD])->assertOk();
        $secret = $setup->json('data.secret');
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $code = (new Google2FA)->getCurrentOtp($secret);
        $confirmed = $this->remember($this->postJson('/api/v1/auth/mfa/confirm', ['code' => $code]))->assertOk();
        $recovery = $confirmed->json('data.recovery_codes.0');
        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/v1/auth/mfa/disable', ['password' => self::PASSWORD, 'code' => $recovery])->assertForbidden();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->login($user->refresh());
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->remember($this->postJson('/api/v1/auth/mfa/challenge', ['code' => $recovery]))->assertOk();
        $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $recovery])->assertUnprocessable();
        $audit = DB::table('audit_events')->get(['previous_values', 'new_values', 'context'])->toJson();
        $this->assertStringNotContainsString($secret, $audit);
        $this->assertStringNotContainsString($recovery, $audit);
        $this->assertStringNotContainsString(self::PASSWORD, $audit);
    }

    public function test_optional_mfa_blocks_normal_account_until_challenged(): void
    {
        $user = $this->person();
        $this->login($user, true);
        $this->getJson('/api/v1/account/profile')->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->login($user->refresh());
        $this->getJson('/api/v1/account/profile')->assertForbidden()->assertJsonPath('error.code', 'mfa_required');
    }

    public function test_last_owner_cannot_be_removed_disabled_or_request_deletion(): void
    {
        $user = $this->person('platform-owner');
        $this->login($user, true);
        $reason = 'Fixture administrative reason';
        $this->postJson('/api/v1/account/deactivate', ['password' => self::PASSWORD, 'reason' => $reason])->assertUnprocessable();
        $this->postJson('/api/v1/account/deletion-request', ['password' => self::PASSWORD, 'reason' => $reason])->assertUnprocessable();
        $this->postJson('/api/v1/admin/users/'.$user->public_id.'/suspend', ['reason' => $reason])->assertUnprocessable();
        $role = DB::table('roles')->where('key', 'buyer')->value('public_id');
        $this->postJson('/api/v1/admin/users/'.$user->public_id.'/roles', ['reason' => $reason, 'role_ids' => [$role]])->assertUnprocessable();
    }

    public function test_account_deactivation_and_deletion_request_are_persisted(): void
    {
        $user = $this->person();
        $this->login($user);
        $this->postJson('/api/v1/account/deletion-request', ['password' => self::PASSWORD, 'reason' => 'Privacy fixture request'])->assertOk();
        $this->postJson('/api/v1/account/deletion-request', ['password' => self::PASSWORD, 'reason' => 'Privacy fixture request'])->assertOk();
        $this->assertDatabaseCount('account_deletion_requests', 1);
        $this->postJson('/api/v1/account/deactivate', ['password' => self::PASSWORD, 'reason' => 'Deactivation fixture request'])->assertOk();
        $this->assertSame('deactivated', $user->refresh()->status);
    }

    public function test_role_assignment_cannot_escalate_or_bypass_recent_mfa(): void
    {
        $admin = $this->person('platform-administrator');
        $buyer = $this->person();
        $ownerRole = DB::table('roles')->where('is_owner', true)->value('public_id');
        $this->login($admin, true);
        $this->postJson('/api/v1/admin/users/'.$buyer->public_id.'/roles', ['role_ids' => [$ownerRole], 'reason' => 'Fixture invalid escalation'])->assertForbidden();
        $this->postJson('/api/v1/admin/users/'.$buyer->public_id.'/suspend', [])->assertUnprocessable();
        $this->postJson('/api/v1/admin/users/'.$buyer->public_id.'/suspend', ['reason' => 'Fixture moderation reason'])->assertOk();
        $this->assertSame('suspended', $buyer->refresh()->status);
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/admin/users/'.$buyer->public_id.'/reactivate', ['reason' => 'Fixture moderation reason'])->assertForbidden()->assertJsonPath('error.code', 'recent_auth_required');
    }

    public function test_finance_and_support_cannot_assign_privileged_roles(): void
    {
        $finance = $this->person('finance-administrator');
        $buyer = $this->person();
        $this->login($finance, true);
        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->postJson('/api/v1/admin/users/'.$buyer->public_id.'/suspend', ['reason' => 'Fixture unauthorized change'])->assertForbidden();
    }

    public function test_administrative_tables_are_bounded_and_sort_fields_whitelisted(): void
    {
        $owner = $this->person('platform-owner');
        User::factory()->count(30)->create(['name' => 'Fixture search person']);
        $this->login($owner, true);
        $page = $this->getJson('/api/v1/admin/users?per_page=10&q=Fixture&sort=name&direction=asc')->assertOk();
        $this->assertCount(10, $page->json('data'));
        $page->assertJsonPath('pagination.total', null)->assertJsonPath('pagination.has_more', true);
        $this->getJson('/api/v1/admin/users?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/admin/users?sort=password')->assertUnprocessable();
        $this->assertArrayNotHasKey('password', $page->json('data.0'));
        foreach (['administrators', 'organizations', 'roles', 'account-activity', 'verification-requests', 'audit-logs'] as $resource) {
            $this->getJson('/api/v1/admin/'.$resource.'?per_page=5')->assertOk()->assertJsonPath('pagination.per_page', 5);
        }
    }

    public function test_audits_are_immutable_and_cursor_pagination_round_trips(): void
    {
        $owner = $this->person('platform-owner');
        $this->login($owner, true);
        for ($i = 0; $i < 30; $i++) {
            app(Audit::class)->record($owner, 'fixture.event', 'user', $owner->public_id, ['password' => 'must not persist'], ['status' => 'active']);
        }
        $first = $this->getJson('/api/v1/admin/audit-logs?per_page=10')->assertOk();
        $next = $first->json('pagination.next_cursor');
        $this->assertNotNull($next);
        $second = $this->getJson('/api/v1/admin/audit-logs?per_page=10&cursor='.urlencode($next))->assertOk();
        $this->assertNotSame($first->json('data.0.id'), $second->json('data.0.id'));
        $this->getJson('/api/v1/admin/audit-logs?from=2026-01-01&to=2026-11-30')->assertStatus(422);
        $row = DB::table('audit_events')->where('action', 'fixture.event')->first();
        $this->assertSame('{}', $row->previous_values);
        try {
            DB::transaction(fn () => DB::table('audit_events')->where('id', $row->id)->update(['reason' => 'tampered']));
            $this->fail('Audit mutation succeeded');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Audit records are immutable', $exception->getMessage());
        }
    }

    public function test_organization_isolation_switching_and_ownership_invariants(): void
    {
        $owner = $this->person();
        $outsider = $this->person();
        $this->login($owner);
        $id = $this->postJson('/api/v1/organizations', ['name' => 'Fixture brokerage', 'type' => 'brokerage'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/organizations/'.$id.'/switch')->assertOk();
        $this->getJson('/api/v1/organizations/'.$id)->assertOk()->assertJsonPath('data.active', true);
        $this->deleteJson('/api/v1/organizations/'.$id.'/members/'.$owner->public_id, ['reason' => 'Fixture removal'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/logout');
        $this->login($outsider);
        $this->getJson('/api/v1/organizations/'.$id)->assertNotFound();
        $this->getJson('/api/v1/organizations/'.$id.'/members')->assertNotFound();
        $this->postJson('/api/v1/organizations/'.$id.'/switch')->assertNotFound();
    }

    public function test_invitation_is_email_bound_single_use_and_capacity_checked(): void
    {
        $owner = $this->person();
        $invitee = $this->person();
        $outsider = $this->person();
        $this->login($owner);
        $id = $this->postJson('/api/v1/organizations', ['name' => 'Fixture developer', 'type' => 'developer'])->json('data.id');
        $this->postJson('/api/v1/organizations/'.$id.'/invitations', ['email' => $invitee->email, 'role' => 'manager'])->assertCreated();
        $orgId = DB::table('organizations')->where('public_id', $id)->value('id');
        $token = Str::random(64);
        DB::table('organization_invitations')->where('organization_id', $orgId)->update(['token_hash' => hash('sha256', $token)]);
        $this->postJson('/api/v1/auth/logout');
        $this->login($outsider);
        $this->postJson('/api/v1/organizations/invitations/accept', ['token' => $token])->assertForbidden();
        $this->postJson('/api/v1/auth/logout');
        $this->login($invitee);
        $this->postJson('/api/v1/organizations/invitations/accept', ['token' => $token])->assertOk();
        $this->postJson('/api/v1/organizations/invitations/accept', ['token' => $token])->assertNotFound();
        $this->getJson('/api/v1/organizations/'.$id.'/members')->assertOk();
        DB::table('feature_entitlements')->where('key', 'organization.members.limit')->update(['free_value' => 2]);
        $this->postJson('/api/v1/organizations/'.$id.'/invitations', ['email' => 'capacity@example.test', 'role' => 'member'])->assertUnprocessable();
    }

    public function test_feature_limits_are_enforced_atomically_and_preferences_validated(): void
    {
        $user = $this->person();
        $features = app(FeatureEntitlements::class);
        DB::table('feature_entitlements')->where('key', 'api.requests.limit')->update(['free_value' => 1]);
        $features->consume($user, 'api.requests.limit');
        try {
            $features->consume($user, 'api.requests.limit');
            $this->fail('Limit was exceeded');
        } catch (ValidationException) {
            $this->assertSame(1, DB::table('feature_usage')->value('used'));
        }
        $this->login($user);
        $this->putJson('/api/v1/account/preferences', ['categories' => ['product_updates' => true], 'alert_interval_minutes' => 1])->assertUnprocessable();
        DB::table('feature_entitlements')->where('key', 'saved_properties')->update(['free_value' => 0]);
        $this->getJson('/api/v1/account/saved-properties')->assertForbidden();
    }

    public function test_authentication_rate_limit_blocks_repeated_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'missing@example.test', 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'missing@example.test', 'password' => 'wrong'])->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_protected_api_always_returns_safe_json_without_accept_header(): void
    {
        $this->get('/api/v1/account/profile')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->login($this->person(attributes: ['email_verified_at' => null]));
        $this->get('/api/v1/organizations')->assertForbidden()->assertJsonPath('error.code', 'http_error');
    }

    public function test_every_administrator_route_declares_all_security_boundaries(): void
    {
        $count = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/admin/')) {
                continue;
            }
            $count++;
            $middleware = $route->gatherMiddleware();
            foreach (['auth:sanctum', 'identity.session', 'verified', 'administrator'] as $required) {
                $this->assertContains($required, $middleware, $route->uri());
            }
            $this->assertNotEmpty(array_filter($middleware, fn ($item) => str_starts_with($item, 'permission:')));
            if (! in_array('GET', $route->methods(), true)) {
                $this->assertContains('recent-auth', $middleware);
            }
        }
        $this->assertGreaterThanOrEqual(16, $count);
    }

    public function test_bearer_tokens_are_rejected_and_absolute_session_expiry_is_enforced(): void
    {
        $user = $this->person();
        $this->login($user);
        $token = $user->createToken('Explicit test fixture')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/account/profile')->assertUnauthorized();
        $this->withoutHeader('Authorization');
        $this->getJson('/api/v1/account/profile')->assertOk();
        $this->travel(config('identity.session_absolute_minutes') + 1)->minutes();
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
    }

    public function test_organization_api_allowance_is_server_enforced_without_blocking_account_recovery(): void
    {
        $this->login($this->person());
        DB::table('feature_entitlements')->where('key', 'api.requests.limit')->update(['free_value' => 1]);
        $this->getJson('/api/v1/organizations')->assertOk();
        $this->getJson('/api/v1/organizations')->assertUnprocessable();
        $this->getJson('/api/v1/account/profile')->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
    }

    public function test_account_cursors_round_trip_without_exposing_numeric_ids_or_session_hashes(): void
    {
        $user = $this->person();
        $this->login($user);
        $sessions = [];
        for ($i = 0; $i < 30; $i++) {
            $sessions[] = ['public_id' => strtolower((string) Str::ulid()), 'user_id' => $user->id, 'session_hash' => hash('sha256', 'fixture-'.$i), 'device' => 'Explicit cursor test fixture', 'created_at' => now(), 'last_active_at' => now()];
            app(Audit::class)->record($user, 'fixture.cursor', 'user', $user->public_id);
        }
        DB::table('account_sessions')->insert($sessions);
        foreach (['sessions', 'activity'] as $resource) {
            $first = $this->getJson('/api/v1/account/'.$resource)->assertOk();
            $this->assertCount(25, $first->json('data'));
            $this->assertTrue(Str::isUlid($first->json('data.0.id')));
            $this->assertArrayNotHasKey('session_hash', $first->json('data.0'));
            $second = $this->getJson('/api/v1/account/'.$resource.'?cursor='.urlencode($first->json('pagination.next_cursor')))->assertOk();
            $this->assertNotEmpty($second->json('data'));
            $this->assertSame([], array_intersect(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id')));
        }
    }

    public function test_role_permission_changes_are_audited_and_cannot_edit_owner_or_public_roles(): void
    {
        $owner = $this->person('platform-owner');
        $this->login($owner, true);
        foreach (['platform-owner', 'buyer'] as $key) {
            $role = DB::table('roles')->where('key', $key)->value('public_id');
            $this->putJson('/api/v1/admin/roles/'.$role, ['name' => 'Fixture changed role', 'permissions' => ['admin.access'], 'reason' => 'Explicit fixture role restriction'])->assertForbidden();
        }
        $role = DB::table('roles')->where('key', 'support-administrator')->value('public_id');
        $this->putJson('/api/v1/admin/roles/'.$role, ['name' => 'Fixture support role', 'permissions' => ['admin.access', 'users.read'], 'reason' => 'Explicit fixture permission update'])->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'administration.role_permissions_updated', 'target_id' => $role]);
        $this->assertFalse($this->person('support-administrator')->hasPermission('users.status'));
    }

    public function test_profile_email_change_requires_password_revokes_sessions_and_resets_verification(): void
    {
        $user = $this->person();
        $this->login($user);
        $input = ['name' => 'Fixture changed profile', 'email' => 'changed@example.test', 'password' => 'incorrect'];
        $this->patchJson('/api/v1/account/profile', $input)->assertUnprocessable();
        $input['password'] = self::PASSWORD;
        $this->patchJson('/api/v1/account/profile', $input)->assertOk()->assertJsonPath('data.signed_out', true);
        $this->getJson('/api/v1/account/profile')->assertUnauthorized();
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerificationMail::class);
    }

    public function test_structured_email_input_is_rejected_without_internal_errors(): void
    {
        foreach (['register', 'login', 'forgot-password', 'reset-password'] as $path) {
            $this->postJson('/api/v1/auth/'.$path, ['email' => ['invalid' => 'fixture'], 'password' => self::PASSWORD])->assertUnprocessable();
        }
    }

    public function test_unrecognized_origins_cannot_mutate_authentication_or_create_accounts(): void
    {
        $this->withHeader('Origin', 'https://untrusted.example.test');
        $this->postJson('/api/v1/auth/register', ['name' => 'Rejected fixture', 'email' => 'untrusted@example.test', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertStatus(419);
        $this->assertDatabaseMissing('users', ['email' => 'untrusted@example.test']);
        $this->postJson('/api/v1/auth/login', ['email' => 'untrusted@example.test', 'password' => self::PASSWORD])->assertStatus(419);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'untrusted@example.test'])->assertStatus(419);
    }
}

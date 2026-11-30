<?php

use App\Modules\Identity\Application\IdentityConfiguration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('status', 24)->default('active')->index();
            $t->unsignedInteger('auth_version')->default(1);
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestampTz('two_factor_confirmed_at')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
            $t->index(['created_at', 'id']);
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active','suspended','deactivated'))");
        Schema::create('identity_locks', function (Blueprint $t) {
            $t->id();
        });
        DB::table('identity_locks')->insert(['id' => 1]);
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->string('key', 80)->unique();
            $t->string('name', 120);
            $t->unsignedSmallInteger('assignment_rank')->default(0);
            $t->boolean('privileged')->default(false)->index();
            $t->boolean('is_owner')->default(false)->index();
            $t->timestampsTz();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->primary(['role_id', 'permission_id']);
            $t->index('permission_id');
        });
        Schema::create('user_roles', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('role_id')->constrained()->restrictOnDelete();
            $t->primary(['user_id', 'role_id']);
            $t->index('role_id');
        });
        Schema::create('account_sessions', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('session_hash', 64)->unique();
            $t->string('device', 200);
            $t->timestampTz('created_at');
            $t->timestampTz('last_active_at');
            $t->timestampTz('revoked_at')->nullable();
            $t->index(['user_id', 'revoked_at', 'last_active_at']);
        });
        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->string('name', 160);
            $t->string('type', 40);
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('status', 24)->default('active')->index();
            $t->string('verification_status', 24)->default('unverified')->index();
            $t->timestampsTz();
            $t->index(['created_at', 'id']);
            $t->index('owner_id');
        });
        Schema::create('organization_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 40);
            $t->timestampTz('created_at');
            $t->unique(['organization_id', 'user_id']);
            $t->index(['user_id', 'organization_id']);
        });
        Schema::create('organization_invitations', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inviter_id')->constrained('users')->restrictOnDelete();
            $t->string('email');
            $t->string('role', 40);
            $t->string('token_hash', 64)->unique();
            $t->timestampTz('expires_at');
            $t->timestampTz('accepted_at')->nullable();
            $t->timestampTz('revoked_at')->nullable();
            $t->timestampsTz();
            $t->index(['organization_id', 'expires_at']);
            $t->index('email');
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->jsonb('categories');
            $t->unsignedInteger('alert_interval_minutes');
            $t->timestampsTz();
        });
        Schema::create('account_deletion_requests', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('status', 24)->default('pending');
            $t->string('reason', 500);
            $t->timestampsTz();
            $t->index(['user_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX deletion_one_pending ON account_deletion_requests (user_id) WHERE status='pending'");
        Schema::create('verification_requests', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $t->string('statement', 1000);
            $t->string('status', 24)->default('pending');
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('review_reason', 500)->nullable();
            $t->timestampTz('reviewed_at')->nullable();
            $t->timestampsTz();
            $t->index(['status', 'created_at', 'id']);
        });
        DB::statement("CREATE UNIQUE INDEX verification_one_pending ON verification_requests (organization_id) WHERE status='pending'");
        Schema::create('feature_entitlements', function (Blueprint $t) {
            $t->id();
            $t->string('key', 100)->unique();
            $t->string('type', 20);
            $t->integer('free_value');
            $t->string('period', 20);
            $t->timestampsTz();
        });
        Schema::create('feature_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('feature_entitlement_id')->constrained()->cascadeOnDelete();
            $t->string('period_key', 32);
            $t->unsignedInteger('used')->default(0);
            $t->unique(['user_id', 'feature_entitlement_id', 'period_key']);
        });
        Schema::create('saved_property_references', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->ulid('property_public_id');
            $t->timestampsTz();
            $t->unique(['user_id', 'property_public_id']);
            $t->index(['user_id', 'created_at', 'id']);
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('action', 100);
            $t->string('target_type', 60);
            $t->string('target_id', 80);
            $t->timestampTz('occurred_at');
            $t->uuid('request_id')->nullable();
            $t->jsonb('previous_values');
            $t->jsonb('new_values');
            $t->string('reason', 500)->nullable();
            $t->jsonb('context');
            $t->index(['occurred_at', 'id']);
            $t->index(['actor_id', 'occurred_at', 'id']);
            $t->index(['action', 'occurred_at', 'id']);
            $t->index(['target_type', 'target_id', 'occurred_at']);
        });
        DB::unprepared("CREATE OR REPLACE FUNCTION prevent_audit_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Audit records are immutable'; END; $$; CREATE TRIGGER audit_immutable BEFORE UPDATE OR DELETE ON audit_events FOR EACH ROW EXECUTE FUNCTION prevent_audit_mutation();");
        app(IdentityConfiguration::class)->sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        DB::statement('DROP FUNCTION IF EXISTS prevent_audit_mutation()');
        foreach (['saved_property_references', 'feature_usage', 'feature_entitlements', 'verification_requests', 'account_deletion_requests', 'notification_preferences', 'organization_invitations', 'organization_members', 'organizations', 'account_sessions', 'user_roles', 'role_permissions', 'permissions', 'roles', 'identity_locks'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['status', 'auth_version', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']));
    }
};

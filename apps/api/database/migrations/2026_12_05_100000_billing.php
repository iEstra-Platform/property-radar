<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE billing_accounts (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), owner_user_id BIGINT REFERENCES users(id) ON DELETE RESTRICT,
 organization_id BIGINT REFERENCES organizations(id) ON DELETE RESTRICT, kind VARCHAR(16) NOT NULL CHECK(kind IN ('personal','organization')),
 currency CHAR(3) NOT NULL DEFAULT 'PHP', name VARCHAR(180), billing_email VARCHAR(254), billing_address JSONB NOT NULL DEFAULT '{}'::jsonb,
 tax_identifier VARCHAR(80), status VARCHAR(16) NOT NULL DEFAULT 'active' CHECK(status IN ('active','closed')), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 CHECK((kind='personal' AND owner_user_id IS NOT NULL AND organization_id IS NULL) OR (kind='organization' AND organization_id IS NOT NULL AND owner_user_id IS NULL)),
 UNIQUE(owner_user_id), UNIQUE(organization_id)
);
CREATE TABLE billing_plans (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), code VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
 description VARCHAR(500) NOT NULL DEFAULT '', status VARCHAR(16) NOT NULL DEFAULT 'active' CHECK(status IN ('active','inactive','retired')),
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_features (
 id BIGSERIAL PRIMARY KEY, key VARCHAR(100) NOT NULL UNIQUE, type VARCHAR(16) NOT NULL CHECK(type IN ('boolean','limit','frequency')),
 period VARCHAR(16) NOT NULL DEFAULT 'none' CHECK(period IN ('none','day','month')),
 description VARCHAR(240) NOT NULL DEFAULT '', created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_plan_versions (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), plan_id BIGINT NOT NULL REFERENCES billing_plans(id) ON DELETE RESTRICT,
 version INTEGER NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'PHP', interval VARCHAR(12) NOT NULL CHECK(interval IN ('month','year')),
 amount_minor BIGINT NOT NULL CHECK(amount_minor >= 0), trial_days SMALLINT NOT NULL DEFAULT 0 CHECK(trial_days BETWEEN 0 AND 90), grace_days SMALLINT NOT NULL DEFAULT 0 CHECK(grace_days BETWEEN 0 AND 60),
 features JSONB NOT NULL DEFAULT '{}'::jsonb, published_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), retired_at TIMESTAMPTZ,
 UNIQUE(plan_id,version), UNIQUE(plan_id,interval,version)
);
CREATE UNIQUE INDEX billing_active_plan_price_idx ON billing_plan_versions(plan_id,interval) WHERE retired_at IS NULL;
CREATE TABLE billing_subscriptions (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), billing_account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT,
 plan_version_id BIGINT NOT NULL REFERENCES billing_plan_versions(id) ON DELETE RESTRICT,
 status VARCHAR(24) NOT NULL CHECK(status IN ('pending_activation','trialing','active','past_due','scheduled_cancellation','cancelled','expired','suspended')),
 period_start TIMESTAMPTZ, period_end TIMESTAMPTZ, renewal_at TIMESTAMPTZ, trial_ends_at TIMESTAMPTZ, cancel_requested_at TIMESTAMPTZ, cancel_at TIMESTAMPTZ, grace_ends_at TIMESTAMPTZ,
 provider VARCHAR(40), provider_subscription_ref VARCHAR(120), auto_renew_consent_at TIMESTAMPTZ, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX billing_subscription_account_status_idx ON billing_subscriptions(billing_account_id,status,updated_at DESC);
CREATE UNIQUE INDEX billing_one_current_subscription_idx ON billing_subscriptions(billing_account_id) WHERE status IN ('pending_activation','trialing','active','past_due','scheduled_cancellation');
CREATE TABLE billing_subscription_history (
 id BIGSERIAL PRIMARY KEY, subscription_id BIGINT NOT NULL REFERENCES billing_subscriptions(id) ON DELETE RESTRICT, from_status VARCHAR(24), to_status VARCHAR(24) NOT NULL,
 actor_user_id BIGINT REFERENCES users(id) ON DELETE RESTRICT, reason VARCHAR(500), context JSONB NOT NULL DEFAULT '{}'::jsonb, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX billing_subscription_history_idx ON billing_subscription_history(subscription_id,created_at DESC);
CREATE TABLE billing_usage (
 id BIGSERIAL PRIMARY KEY, billing_account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT, feature_id BIGINT NOT NULL REFERENCES billing_features(id) ON DELETE RESTRICT,
 period_key VARCHAR(16) NOT NULL, used BIGINT NOT NULL DEFAULT 0 CHECK(used >= 0), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(billing_account_id,feature_id,period_key)
);
CREATE TABLE billing_invoices (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), invoice_number VARCHAR(40) NOT NULL UNIQUE,
 billing_account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT, subscription_id BIGINT REFERENCES billing_subscriptions(id) ON DELETE RESTRICT,
 plan_version_id BIGINT REFERENCES billing_plan_versions(id) ON DELETE RESTRICT, status VARCHAR(20) NOT NULL CHECK(status IN ('draft','open','paid','void','uncollectible','refunded')),
 currency CHAR(3) NOT NULL DEFAULT 'PHP', subtotal_minor BIGINT NOT NULL CHECK(subtotal_minor >= 0), discount_minor BIGINT NOT NULL DEFAULT 0 CHECK(discount_minor >= 0), tax_minor BIGINT NOT NULL DEFAULT 0 CHECK(tax_minor >= 0), total_minor BIGINT NOT NULL CHECK(total_minor >= 0),
 billing_period_start TIMESTAMPTZ, billing_period_end TIMESTAMPTZ, due_at TIMESTAMPTZ, paid_at TIMESTAMPTZ, billing_snapshot JSONB NOT NULL DEFAULT '{}'::jsonb,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX billing_invoice_account_created_idx ON billing_invoices(billing_account_id,created_at DESC,id DESC);
CREATE TABLE billing_invoice_items (
 id BIGSERIAL PRIMARY KEY, invoice_id BIGINT NOT NULL REFERENCES billing_invoices(id) ON DELETE RESTRICT, description VARCHAR(240) NOT NULL,
 quantity INTEGER NOT NULL DEFAULT 1 CHECK(quantity > 0), unit_amount_minor BIGINT NOT NULL CHECK(unit_amount_minor >= 0), amount_minor BIGINT NOT NULL CHECK(amount_minor >= 0), snapshot JSONB NOT NULL DEFAULT '{}'::jsonb
);
CREATE TABLE billing_payment_attempts (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), invoice_id BIGINT NOT NULL REFERENCES billing_invoices(id) ON DELETE RESTRICT,
 provider VARCHAR(40) NOT NULL, idempotency_key VARCHAR(100) NOT NULL UNIQUE, provider_checkout_ref VARCHAR(120) UNIQUE, checkout_url TEXT,
 status VARCHAR(20) NOT NULL CHECK(status IN ('pending','processing','paid','failed','expired','cancelled')), expires_at TIMESTAMPTZ,
 failure_reason VARCHAR(240), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_transactions (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT,
 invoice_id BIGINT REFERENCES billing_invoices(id) ON DELETE RESTRICT, subscription_id BIGINT REFERENCES billing_subscriptions(id) ON DELETE RESTRICT, plan_version_id BIGINT REFERENCES billing_plan_versions(id) ON DELETE RESTRICT,
 provider VARCHAR(40) NOT NULL, provider_transaction_ref VARCHAR(120), transaction_type VARCHAR(20) NOT NULL CHECK(transaction_type IN ('charge','refund','chargeback','adjustment')),
 method_metadata JSONB NOT NULL DEFAULT '{}'::jsonb, currency CHAR(3) NOT NULL, gross_minor BIGINT NOT NULL CHECK(gross_minor >= 0), gateway_fee_minor BIGINT CHECK(gateway_fee_minor >= 0), tax_minor BIGINT CHECK(tax_minor >= 0), settlement_minor BIGINT CHECK(settlement_minor >= 0),
 status VARCHAR(20) NOT NULL CHECK(status IN ('pending','confirmed','failed','reversed')), failure_reason VARCHAR(240), paid_at TIMESTAMPTZ, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 UNIQUE(provider,provider_transaction_ref)
);
CREATE INDEX billing_transaction_account_created_idx ON billing_transactions(account_id,created_at DESC,id DESC);
CREATE TABLE billing_refunds (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), transaction_id BIGINT NOT NULL REFERENCES billing_transactions(id) ON DELETE RESTRICT,
 provider_ref VARCHAR(120) UNIQUE, amount_minor BIGINT NOT NULL CHECK(amount_minor > 0), status VARCHAR(20) NOT NULL CHECK(status IN ('requested','pending','succeeded','failed')),
 reason VARCHAR(500) NOT NULL, requested_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, approved_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX billing_refund_transaction_idx ON billing_refunds(transaction_id,status);
CREATE TABLE billing_ledger_entries (
 id BIGSERIAL PRIMARY KEY, transaction_id BIGINT NOT NULL REFERENCES billing_transactions(id) ON DELETE RESTRICT, account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT,
 entry_role VARCHAR(32) NOT NULL, side VARCHAR(6) NOT NULL CHECK(side IN ('debit','credit')), amount_minor BIGINT NOT NULL CHECK(amount_minor > 0), currency CHAR(3) NOT NULL,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(transaction_id,entry_role,side)
);
CREATE INDEX billing_ledger_account_created_idx ON billing_ledger_entries(account_id,created_at DESC,id DESC);
CREATE TABLE billing_entitlement_grants (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT,
 plan_version_id BIGINT NOT NULL REFERENCES billing_plan_versions(id) ON DELETE RESTRICT, granted_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 reason VARCHAR(500) NOT NULL, starts_at TIMESTAMPTZ NOT NULL, ends_at TIMESTAMPTZ, revoked_at TIMESTAMPTZ, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_webhook_events (
 id BIGSERIAL PRIMARY KEY, provider VARCHAR(40) NOT NULL, environment VARCHAR(8) NOT NULL CHECK(environment IN ('test','live')), provider_event_id VARCHAR(120) NOT NULL,
 event_type VARCHAR(120) NOT NULL, payload JSONB NOT NULL DEFAULT '{}'::jsonb, status VARCHAR(16) NOT NULL DEFAULT 'queued' CHECK(status IN ('queued','processed','ignored','failed')),
 attempts SMALLINT NOT NULL DEFAULT 0, received_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), processed_at TIMESTAMPTZ, failure_code VARCHAR(80), UNIQUE(provider,environment,provider_event_id)
);
CREATE INDEX billing_webhook_queue_idx ON billing_webhook_events(status,received_at,id);
CREATE TABLE billing_reconciliation_runs (
 id BIGSERIAL PRIMARY KEY, provider VARCHAR(40) NOT NULL, status VARCHAR(16) NOT NULL CHECK(status IN ('running','completed','failed')),
 started_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), finished_at TIMESTAMPTZ, summary JSONB NOT NULL DEFAULT '{}'::jsonb
);
CREATE TABLE billing_reconciliation_exceptions (
 id BIGSERIAL PRIMARY KEY, run_id BIGINT NOT NULL REFERENCES billing_reconciliation_runs(id) ON DELETE RESTRICT, transaction_id BIGINT REFERENCES billing_transactions(id) ON DELETE RESTRICT,
 category VARCHAR(40) NOT NULL, details JSONB NOT NULL DEFAULT '{}'::jsonb, status VARCHAR(16) NOT NULL DEFAULT 'open' CHECK(status IN ('open','reviewed','resolved')), reviewed_by BIGINT REFERENCES users(id) ON DELETE RESTRICT, reviewed_at TIMESTAMPTZ, reason VARCHAR(500), created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_payment_method_metadata (
 id BIGSERIAL PRIMARY KEY, billing_account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT, provider VARCHAR(40) NOT NULL,
 provider_method_ref VARCHAR(120) NOT NULL, method_type VARCHAR(32) NOT NULL, brand VARCHAR(32), last_four CHAR(4), reusable BOOLEAN NOT NULL DEFAULT FALSE,
 consented_at TIMESTAMPTZ, revoked_at TIMESTAMPTZ, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(provider,provider_method_ref)
);
CREATE TABLE billing_settlement_records (
 id BIGSERIAL PRIMARY KEY, provider VARCHAR(40) NOT NULL, provider_settlement_ref VARCHAR(120) NOT NULL, currency CHAR(3) NOT NULL,
 gross_minor BIGINT NOT NULL CHECK(gross_minor >= 0), fee_minor BIGINT CHECK(fee_minor >= 0), net_minor BIGINT NOT NULL CHECK(net_minor >= 0),
 settled_at TIMESTAMPTZ, status VARCHAR(16) NOT NULL CHECK(status IN ('pending','settled','returned')), details JSONB NOT NULL DEFAULT '{}'::jsonb, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), UNIQUE(provider,provider_settlement_ref)
);
CREATE TABLE billing_disputes (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), transaction_id BIGINT NOT NULL REFERENCES billing_transactions(id) ON DELETE RESTRICT,
 provider_ref VARCHAR(120) NOT NULL UNIQUE, amount_minor BIGINT NOT NULL CHECK(amount_minor >= 0), currency CHAR(3) NOT NULL,
 status VARCHAR(24) NOT NULL CHECK(status IN ('open','under_review','won','lost','closed')), reason VARCHAR(120), due_at TIMESTAMPTZ, evidence JSONB NOT NULL DEFAULT '{}'::jsonb,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_credit_notes (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), invoice_id BIGINT NOT NULL REFERENCES billing_invoices(id) ON DELETE RESTRICT,
 credit_number VARCHAR(40) NOT NULL UNIQUE, amount_minor BIGINT NOT NULL CHECK(amount_minor > 0), currency CHAR(3) NOT NULL,
 reason VARCHAR(500) NOT NULL, issued_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_financial_adjustments (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), account_id BIGINT NOT NULL REFERENCES billing_accounts(id) ON DELETE RESTRICT,
 transaction_id BIGINT REFERENCES billing_transactions(id) ON DELETE RESTRICT, adjustment_type VARCHAR(24) NOT NULL CHECK(adjustment_type IN ('credit','debit','reversal','chargeback')),
 amount_minor BIGINT NOT NULL CHECK(amount_minor > 0), currency CHAR(3) NOT NULL, reason VARCHAR(500) NOT NULL, actor_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE TABLE billing_promo_codes (
 id BIGSERIAL PRIMARY KEY, public_id CHAR(26) NOT NULL UNIQUE DEFAULT catalog_ulid(), code VARCHAR(64) NOT NULL UNIQUE,
 discount_type VARCHAR(12) NOT NULL CHECK(discount_type IN ('fixed','percent')), discount_value BIGINT NOT NULL CHECK(discount_value > 0), currency CHAR(3) NOT NULL DEFAULT 'PHP',
 starts_at TIMESTAMPTZ, ends_at TIMESTAMPTZ, max_redemptions INTEGER CHECK(max_redemptions > 0), redemption_count INTEGER NOT NULL DEFAULT 0 CHECK(redemption_count >= 0), active BOOLEAN NOT NULL DEFAULT TRUE, created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
SQL);
    }

    public function down(): void
    {
        foreach (['billing_promo_codes', 'billing_financial_adjustments', 'billing_credit_notes', 'billing_disputes', 'billing_settlement_records', 'billing_payment_method_metadata', 'billing_reconciliation_exceptions', 'billing_reconciliation_runs', 'billing_webhook_events', 'billing_entitlement_grants', 'billing_ledger_entries', 'billing_refunds', 'billing_transactions', 'billing_payment_attempts', 'billing_invoice_items', 'billing_invoices', 'billing_usage', 'billing_subscription_history', 'billing_subscriptions', 'billing_plan_versions', 'billing_features', 'billing_plans', 'billing_accounts'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};

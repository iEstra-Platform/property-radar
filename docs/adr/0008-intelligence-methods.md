# ADR 0008: Evidence-based intelligence methods

Status: Accepted for Phase 06 foundation

## Context

Historical observations, asking-price comparisons, financial estimates, scores and natural-language search can be mistaken for verified transaction facts or certified investment advice. Heavy nationwide aggregates also cannot run on public page requests.

## Decision

Reuse append-only Catalog and CondoRadar history as source observations; make explicit that price data is asking price unless an independently verified completed transaction source is introduced. Suppress comparable summaries below three records, bound comparison and history queries, and expose sample size and methodology. Use integer minor units and basis points for calculator inputs and outputs. Store a daily precomputation for market metrics and cache bounded reads. Parse assistant text into an allowlist and reuse domain discovery queries; never allow AI or user text to execute SQL. Version profile weights and expose missing score evidence.

## Consequences

This approach makes early results explainable and avoids fabricating valuations, returns, or inventory. Data coverage limits the scores and market metrics that can be displayed. Alert delivery, provider-backed natural language, and several evidence dimensions remain later implementation work and must not be represented as active before their workflows exist.

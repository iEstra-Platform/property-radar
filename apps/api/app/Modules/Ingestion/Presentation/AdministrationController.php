<?php

namespace App\Modules\Ingestion\Presentation;

use App\Modules\Administration\Application\Audit;
use App\Modules\Identity\Infrastructure\User;
use App\Modules\Ingestion\Infrastructure\CollectSourceRun;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AdministrationController
{
    public function __construct(private readonly Audit $audit) {}

    public function index(Request $request, string $resource): JsonResponse
    {
        [$query, $search, $sorts, $defaultSort] = $this->resource($resource);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])],
            'q' => ['nullable', 'string', 'max:120'], 'sort' => ['nullable', Rule::in(array_keys($sorts))], 'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'status' => ['nullable', 'string', 'max:32'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        if (! empty($filters['q'])) {
            $query->where($search, 'ilike', '%'.addcslashes($filters['q'], '%_\\').'%');
        }
        if (! empty($filters['status'])) {
            abort_unless(in_array($resource, ['runs', 'failed-jobs', 'raw-records', 'extraction-review', 'duplicates', 'conflicts', 'verification-queue', 'source-health'], true), 422);
            $statusColumn = match ($resource) {
                'source-health' => 'health_status', 'raw-records' => 'r.processing_status', 'duplicates' => 'd.status', 'conflicts' => 'x.status', default => 'status',
            };
            $query->where($statusColumn, $filters['status']);
        }
        $dateColumn = match ($resource) {
            'sources', 'schedules', 'source-health' => 'updated_at', 'runs', 'failed-jobs' => 'r.created_at',
            'raw-records' => 'r.collected_at', 'extraction-review', 'verification-queue' => 'c.created_at',
            'duplicates' => 'd.created_at', 'conflicts' => 'x.created_at', 'ai-usage' => 'occurred_at', 'ai-budgets' => 'updated_at',
            default => abort(404),
        };
        if (! empty($filters['from'])) {
            $query->where($dateColumn, '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where($dateColumn, '<', date('Y-m-d', strtotime($filters['to'].' +1 day')));
        }
        $direction = $filters['direction'] ?? 'desc';
        $tieBreaker = match ($resource) {
            'runs', 'failed-jobs', 'raw-records' => 'r.id',
            'extraction-review', 'verification-queue' => 'c.id',
            'duplicates' => 'd.id', 'conflicts' => 'x.id',
            default => 'id',
        };
        $query->orderBy($sorts[$filters['sort'] ?? $defaultSort], $direction)->orderBy($tieBreaker, $direction);
        $page = $query->simplePaginate((int) ($filters['per_page'] ?? 25), ['*'], 'page', (int) ($filters['page'] ?? 1));
        $rows = collect($page->items())->map(function ($row) use ($resource) {
            $identifier = match ($resource) {
                'sources', 'schedules', 'source-health' => $row->source_id ?? null,
                'runs', 'failed-jobs' => $row->run_id ?? null,
                'raw-records' => $row->raw_id ?? null,
                'extraction-review', 'verification-queue' => $row->candidate_id ?? null,
                'duplicates' => $row->duplicate_id ?? null,
                'conflicts' => $row->conflict_id ?? null,
                default => null,
            };
            $row->id = $identifier ?? (string) $row->id;

            return $row;
        });

        return response()->json(['data' => $rows, 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    public function storeSource(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'], 'category' => ['required', Rule::in(['government', 'bank', 'developer', 'broker', 'licensed_api', 'partner', 'other'])],
            'official_url' => ['required', 'url:https', 'max:2000'], 'source_owner' => ['nullable', 'string', 'max:180'],
            'adapter_type' => ['required', Rule::in(['rest', 'rss', 'html', 'pdf', 'excel', 'csv', 'partner_webhook', 'browser'])],
            'access_method' => ['required', Rule::in(['public', 'partner_api', 'partner_feed', 'manual_upload', 'authorized_browser'])],
            'allowed_data_scope' => ['required', 'array', 'min:1', 'max:30'], 'allowed_data_scope.*' => ['required', 'string', 'max:80'],
            'collection_frequency_minutes' => ['required', 'integer', 'min:15', 'max:43200'], 'rate_limit_requests' => ['required', 'integer', 'min:1', 'max:600'],
            'rate_limit_window_seconds' => ['required', 'integer', 'min:1', 'max:86400'], 'adapter_config' => ['sometimes', 'array', 'max:30'],
            'authentication_config_reference' => ['nullable', 'string', 'max:180', 'regex:/^[A-Z][A-Z0-9_]{2,179}$/'],
            'permission_evidence_url' => ['nullable', 'url:https', 'max:2000'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $reason = $data['reason'];
        unset($data['reason']);
        $data['allowed_data_scope'] = json_encode(array_values(array_unique($data['allowed_data_scope'])), JSON_THROW_ON_ERROR);
        $data['adapter_config'] = json_encode($data['adapter_config'] ?? [], JSON_THROW_ON_ERROR);
        $data['enabled'] = false;
        $data['health_status'] = 'disabled';
        $data['public_id'] = strtolower((string) Str::ulid());
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $id = DB::table('ingestion_sources')->insertGetId($data);
        $source = DB::table('ingestion_sources')->where('id', $id)->first();
        $this->audit->record($actor, 'ingestion.source_created', 'ingestion_source', $source->public_id, [], $this->safeSource($source), $reason);

        return ApiResponse::success(['id' => $source->public_id, 'enabled' => false], 201);
    }

    public function updateSource(Request $request, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $source = DB::table('ingestion_sources')->where('public_id', $id)->firstOrFail();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:180'], 'official_url' => ['sometimes', 'url:https', 'max:2000'], 'source_owner' => ['nullable', 'string', 'max:180'],
            'allowed_data_scope' => ['sometimes', 'array', 'min:1', 'max:30'], 'allowed_data_scope.*' => ['required', 'string', 'max:80'],
            'collection_frequency_minutes' => ['sometimes', 'integer', 'min:15', 'max:43200'], 'rate_limit_requests' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'rate_limit_window_seconds' => ['sometimes', 'integer', 'min:1', 'max:86400'], 'adapter_config' => ['sometimes', 'array', 'max:30'],
            'authentication_config_reference' => ['nullable', 'string', 'max:180', 'regex:/^[A-Z][A-Z0-9_]{2,179}$/'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $reason = $data['reason'];
        unset($data['reason']);
        if (isset($data['allowed_data_scope'])) {
            $data['allowed_data_scope'] = json_encode(array_values(array_unique($data['allowed_data_scope'])), JSON_THROW_ON_ERROR);
        }
        if (isset($data['adapter_config'])) {
            $data['adapter_config'] = json_encode($data['adapter_config'], JSON_THROW_ON_ERROR);
        }
        if (array_intersect(array_keys($data), ['official_url', 'allowed_data_scope', 'adapter_config', 'authentication_config_reference'])) {
            $data['enabled'] = false;
            $data['reuse_permission_status'] = 'pending';
            $data['permission_reviewed_at'] = null;
            $data['health_status'] = 'disabled';
        }
        $data['updated_at'] = now();
        DB::table('ingestion_sources')->where('id', $source->id)->update($data);
        $after = DB::table('ingestion_sources')->where('id', $source->id)->first();
        $this->audit->record($actor, 'ingestion.source_updated', 'ingestion_source', $id, $this->safeSource($source), $this->safeSource($after), $reason);

        return ApiResponse::success(['id' => $id, 'enabled' => (bool) $after->enabled]);
    }

    public function reviewPermission(Request $request, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $source = DB::table('ingestion_sources')->where('public_id', $id)->firstOrFail();
        $data = $request->validate(['status' => ['required', Rule::in(['authorized', 'denied', 'expired'])], 'permission_evidence_url' => ['required', 'url:https', 'max:2000'], 'reason' => ['required', 'string', 'min:10', 'max:500']]);
        DB::table('ingestion_sources')->where('id', $source->id)->update(['reuse_permission_status' => $data['status'], 'permission_evidence_url' => $data['permission_evidence_url'], 'permission_reviewed_at' => now(), 'enabled' => false, 'health_status' => 'disabled', 'updated_at' => now()]);
        $after = DB::table('ingestion_sources')->where('id', $source->id)->first();
        $this->audit->record($actor, 'ingestion.source_permission_reviewed', 'ingestion_source', $id, ['reuse_permission_status' => $source->reuse_permission_status], ['reuse_permission_status' => $after->reuse_permission_status], $data['reason']);

        return ApiResponse::success(['id' => $id, 'reuse_permission_status' => $after->reuse_permission_status, 'enabled' => false]);
    }

    public function setEnabled(Request $request, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $source = DB::table('ingestion_sources')->where('public_id', $id)->firstOrFail();
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        if ($data['enabled']) {
            abort_unless($source->reuse_permission_status === 'authorized' && $source->permission_reviewed_at && count(json_decode($source->allowed_data_scope, true) ?: []) > 0, 422, 'Permission review and allowed data scope are required before enabling a source.');
            abort_unless($source->adapter_type === 'csv' || ($source->adapter_type === 'rest' && in_array($source->access_method, ['public', 'partner_api', 'partner_feed'], true)), 422, 'This adapter is not enabled for unattended network collection.');
        }
        DB::table('ingestion_sources')->where('id', $source->id)->update(['enabled' => $data['enabled'], 'paused_at' => $data['enabled'] ? null : now(), 'health_status' => $data['enabled'] ? 'unknown' : 'paused', 'next_run_at' => $data['enabled'] ? now() : null, 'updated_at' => now()]);
        $this->audit->record($actor, 'ingestion.source_enabled_changed', 'ingestion_source', $id, ['enabled' => (bool) $source->enabled], ['enabled' => (bool) $data['enabled']], $data['reason']);

        return ApiResponse::success(['id' => $id, 'enabled' => (bool) $data['enabled']]);
    }

    public function startRun(Request $request, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $source = DB::table('ingestion_sources')->where('public_id', $id)->firstOrFail();
        abort_unless($source->enabled && $source->reuse_permission_status === 'authorized' && ! $source->paused_at, 422, 'Only enabled sources with current permission may run.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $runId = DB::table('ingestion_runs')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $source->id, 'status' => 'queued', 'trigger_type' => 'manual', 'request_id' => $request->attributes->get('request_id'), 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        CollectSourceRun::dispatch($runId);
        $run = DB::table('ingestion_runs')->where('id', $runId)->first();
        $this->audit->record($actor, 'ingestion.run_requested', 'ingestion_run', $run->public_id, [], [], $data['reason']);

        return ApiResponse::success(['id' => $run->public_id, 'status' => $run->status], 202);
    }

    public function retryRun(Request $request, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $run = DB::table('ingestion_runs')->where('public_id', $id)->firstOrFail();
        abort_unless($run->status === 'failed', 422, 'Only failed runs can be retried.');
        $source = DB::table('ingestion_sources')->where('id', $run->source_id)->firstOrFail();
        abort_unless($source->enabled && $source->reuse_permission_status === 'authorized', 422, 'Source is not enabled and authorized.');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $retryId = DB::table('ingestion_runs')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'source_id' => $run->source_id, 'status' => 'queued', 'trigger_type' => 'retry', 'request_id' => $request->attributes->get('request_id'), 'retry_of' => $run->id, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        CollectSourceRun::dispatch($retryId);
        $retry = DB::table('ingestion_runs')->where('id', $retryId)->first();
        $this->audit->record($actor, 'ingestion.run_retried', 'ingestion_run', $retry->public_id, [], [], $reason);

        return ApiResponse::success(['id' => $retry->public_id, 'status' => $retry->status], 202);
    }

    public function reviewCandidate(Request $request, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $candidate = DB::table('ingestion_candidates')->where('public_id', $id)->firstOrFail();
        abort_unless($candidate->status === 'pending_review', 422, 'Candidate has already been reviewed.');
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::table('ingestion_candidates')->where('id', $candidate->id)->update(['status' => $data['decision'], 'review_reason' => $data['reason'], 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'updated_at' => now()]);
        $this->audit->record($actor, 'ingestion.candidate_reviewed', 'ingestion_candidate', $id, ['status' => $candidate->status], ['status' => $data['decision']], $data['reason']);

        return ApiResponse::success(['id' => $id, 'status' => $data['decision']]);
    }

    public function reviewDuplicate(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $duplicate = DB::table('ingestion_duplicate_candidates')->where('public_id', $id)->firstOrFail();
        abort_unless($duplicate->status === 'open', 422, 'Duplicate candidate has already been reviewed.');
        $data = $request->validate(['decision' => ['required', Rule::in(['same', 'different'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::table('ingestion_duplicate_candidates')->where('id', $duplicate->id)->update(['status' => $data['decision'], 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        $this->audit->record($actor, 'ingestion.duplicate_reviewed', 'ingestion_duplicate_candidate', $id, ['status' => $duplicate->status], ['status' => $data['decision']], $data['reason']);

        return ApiResponse::success(['id' => $id, 'status' => $data['decision']]);
    }

    public function reviewConflict(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $conflict = DB::table('ingestion_conflicts')->where('public_id', $id)->firstOrFail();
        abort_unless($conflict->status === 'open', 422, 'Conflict has already been reviewed.');
        $data = $request->validate(['decision' => ['required', Rule::in(['accepted', 'rejected'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::table('ingestion_conflicts')->where('id', $conflict->id)->update(['status' => $data['decision'], 'reason' => $data['reason'], 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        $this->audit->record($actor, 'ingestion.conflict_reviewed', 'ingestion_conflict', $id, ['status' => $conflict->status], ['status' => $data['decision']], $data['reason']);

        return ApiResponse::success(['id' => $id, 'status' => $data['decision']]);
    }

    public function rawRecord(string $id): JsonResponse
    {
        $record = DB::table('ingestion_raw_records as r')->join('ingestion_sources as s', 's.id', '=', 'r.source_id')->where('r.public_id', $id)->select(['r.public_id as id', 's.name as source', 'r.source_record_id', 'r.source_url', 'r.collected_at', 'r.source_effective_at', 'r.content_hash', 'r.extractor_version', 'r.payload', 'r.document_object_key', 'r.media_type', 'r.byte_size'])->firstOrFail();
        $provenance = DB::table('ingestion_field_provenance as p')->join('ingestion_candidates as c', 'c.id', '=', 'p.candidate_id')->join('ingestion_raw_records as r', 'r.id', '=', 'c.raw_record_id')->where('r.public_id', $id)->orderBy('p.id')->limit(100)->get(['p.field_path', 'p.evidence_text', 'p.evidence_url', 'p.source_effective_at', 'p.confidence', 'p.extractor_version']);

        return ApiResponse::success(['record' => $record, 'field_provenance' => $provenance]);
    }

    public function storeBudget(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validate([
            'period' => ['required', Rule::in(['day', 'month'])], 'provider' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'model' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._-]+$/'], 'max_requests' => ['required', 'integer', 'min:0', 'max:1000000'],
            'max_tokens' => ['required', 'integer', 'min:0', 'max:1000000000'], 'max_estimated_cost_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'enabled' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $reason = $data['reason'];
        unset($data['reason']);
        $data['updated_by'] = $actor->id;
        $data['updated_at'] = now();
        DB::table('ingestion_ai_budgets')->upsert([$data], ['period', 'provider', 'model'], ['max_requests', 'max_tokens', 'max_estimated_cost_minor', 'enabled', 'updated_by', 'updated_at']);
        $this->audit->record($actor, 'ingestion.ai_budget_updated', 'ingestion_ai_budget', $data['period'].':'.$data['provider'].':'.$data['model'], [], ['period' => $data['period'], 'provider' => $data['provider'], 'model' => $data['model'], 'max_requests' => $data['max_requests'], 'max_tokens' => $data['max_tokens'], 'max_estimated_cost_minor' => $data['max_estimated_cost_minor'], 'enabled' => $data['enabled']], $reason);

        return ApiResponse::success(['period' => $data['period'], 'provider' => $data['provider'], 'model' => $data['model']], 201);
    }

    /** @return array{Builder,string,array<string,string>,string} */
    private function resource(string $resource): array
    {
        return match ($resource) {
            'sources' => [DB::table('ingestion_sources')->select(['id', 'public_id as source_id', 'name', 'category', 'official_url', 'source_owner', 'adapter_type', 'access_method', 'reuse_permission_status', 'permission_evidence_url', 'allowed_data_scope', 'collection_frequency_minutes', 'rate_limit_requests', 'enabled', 'last_successful_run_at', 'last_failed_run_at', 'last_content_change_at', 'health_status', 'next_run_at', 'created_at']), 'name', ['name' => 'name', 'category' => 'category', 'health_status' => 'health_status', 'created_at' => 'created_at'], 'created_at'],
            'schedules' => [DB::table('ingestion_sources')->select(['id', 'public_id as source_id', 'name', 'enabled', 'collection_frequency_minutes', 'next_run_at', 'health_status', 'created_at']), 'name', ['name' => 'name', 'next_run_at' => 'next_run_at', 'created_at' => 'created_at'], 'next_run_at'],
            'runs', 'failed-jobs' => [DB::table('ingestion_runs as r')->join('ingestion_sources as s', 's.id', '=', 'r.source_id')->when($resource === 'failed-jobs', fn (Builder $q) => $q->where('r.status', 'failed'))->select(['r.id', 'r.public_id as run_id', 's.name as source', 'r.status', 'r.trigger_type', 'r.records_seen', 'r.records_changed', 'r.records_rejected', 'r.error_code', 'r.safe_error_message', 'r.started_at', 'r.completed_at', 'r.created_at']), 's.name', ['status' => 'r.status', 'created_at' => 'r.created_at'], 'created_at'],
            'raw-records' => [DB::table('ingestion_raw_records as r')->join('ingestion_sources as s', 's.id', '=', 'r.source_id')->select(['r.id', 'r.public_id as raw_id', 's.name as source', 'r.source_record_id', 'r.source_url', 'r.collected_at as created_at', 'r.source_effective_at', 'r.content_hash', 'r.extractor_version', 'r.processing_status as status']), 's.name', ['created_at' => 'r.collected_at', 'status' => 'r.processing_status'], 'created_at'],
            'extraction-review', 'verification-queue' => [DB::table('ingestion_candidates as c')->join('ingestion_raw_records as r', 'r.id', '=', 'c.raw_record_id')->join('ingestion_sources as s', 's.id', '=', 'r.source_id')->whereIn('c.status', ['pending_review', 'approved', 'rejected', 'conflict', 'duplicate'])->select(['c.id', 'c.public_id as candidate_id', 's.name as source', 'r.source_url', 'c.domain', 'c.candidate_type', 'c.normalized_payload', 'c.extraction_confidence', 'c.extractor_version', 'c.status', 'c.review_reason', 'c.created_at']), 's.name', ['status' => 'c.status', 'created_at' => 'c.created_at'], 'created_at'],
            'duplicates' => [DB::table('ingestion_duplicate_candidates as d')->join('ingestion_candidates as l', 'l.id', '=', 'd.left_candidate_id')->join('ingestion_candidates as r', 'r.id', '=', 'd.right_candidate_id')->select(['d.id', 'd.public_id as duplicate_id', 'l.public_id as left_candidate', 'r.public_id as right_candidate', 'd.matching_stage', 'd.similarity', 'd.status', 'd.created_at']), 'd.matching_stage', ['status' => 'd.status', 'created_at' => 'd.created_at'], 'created_at'],
            'conflicts' => [DB::table('ingestion_conflicts as x')->join('ingestion_candidates as c', 'c.id', '=', 'x.candidate_id')->select(['x.id', 'x.public_id as conflict_id', 'c.public_id as candidate_id', 'x.field_path', 'x.current_value', 'x.proposed_value', 'x.status', 'x.reason', 'x.created_at']), 'x.field_path', ['status' => 'x.status', 'created_at' => 'x.created_at'], 'created_at'],
            'ai-usage' => [DB::table('ingestion_ai_usage')->select(['id', 'provider', 'model', 'request_count', 'input_tokens', 'output_tokens', 'estimated_cost_minor', 'duration_ms', 'status', 'occurred_at as created_at']), 'provider', ['provider' => 'provider', 'model' => 'model', 'status' => 'status', 'created_at' => 'occurred_at'], 'created_at'],
            'ai-budgets' => [DB::table('ingestion_ai_budgets')->select(['id', 'period', 'provider', 'model', 'max_requests', 'max_tokens', 'max_estimated_cost_minor', 'enabled', 'updated_at as created_at']), 'provider', ['period' => 'period', 'provider' => 'provider', 'model' => 'model', 'enabled' => 'enabled', 'created_at' => 'updated_at'], 'created_at'],
            'source-health' => [DB::table('ingestion_sources')->select(['id', 'public_id as source_id', 'name', 'enabled', 'health_status as status', 'consecutive_failures', 'last_successful_run_at', 'last_failed_run_at', 'last_content_change_at', 'updated_at as created_at']), 'name', ['status' => 'health_status', 'created_at' => 'updated_at'], 'created_at'],
            default => abort(404),
        };
    }

    /** @return array<string,mixed> */
    private function safeSource(object $source): array
    {
        return ['name' => $source->name, 'category' => $source->category, 'official_url' => $source->official_url, 'adapter_type' => $source->adapter_type, 'access_method' => $source->access_method, 'reuse_permission_status' => $source->reuse_permission_status, 'enabled' => (bool) $source->enabled, 'health_status' => $source->health_status, 'authentication_config_reference' => $source->authentication_config_reference];
    }
}

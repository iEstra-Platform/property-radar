<?php

namespace App\Modules\Reporting\Presentation;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Reporting\Infrastructure\BuildReportExport;
use App\Support\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportExportController
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'status' => ['sometimes', Rule::in(['queued', 'running', 'completed', 'failed', 'expired'])]]);
        $query = DB::table('reporting_exports as e')->join('users as u', 'u.id', '=', 'e.requested_by')->where(function ($q) use ($request) {
            $q->where('e.requested_by', $request->user()->id);
            if ($request->user()->isOwner()) {
                $q->orWhereNotNull('e.requested_by');
            }
        })->when(isset($input['status']), fn ($q) => $q->where('e.status', $input['status']))
            ->select(['e.public_id as id', 'e.report_key', 'e.filters', 'e.status', 'e.failure_code', 'e.started_at', 'e.completed_at', 'e.expires_at', 'e.created_at', 'u.name as requested_by', 'u.email as requester_email']);
        $page = $query->orderByDesc('e.created_at')->orderByDesc('e.id')->simplePaginate((int) ($input['per_page'] ?? 25), ['*'], 'page', (int) ($input['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['request_id' => $request->attributes->get('request_id')], 'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => null, 'has_more' => $page->hasMorePages()]]);
    }

    public function store(Request $request, SecurityAudit $audit): JsonResponse
    {
        $input = $request->validate([
            'report_key' => ['required', Rule::in(['transactions', 'failed-payments', 'outstanding-invoices'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['pending', 'confirmed', 'failed', 'reversed'])],
            'provider' => ['nullable', 'string', 'max:40'], 'transaction_type' => ['nullable', Rule::in(['charge', 'refund', 'chargeback', 'adjustment'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $filters = array_intersect_key($input, array_flip(['q', 'status', 'provider', 'transaction_type']));
        $today = now('Asia/Manila')->toDateString();
        $from = CarbonImmutable::parse($input['from'] ?? now('Asia/Manila')->subDays(29)->toDateString(), 'Asia/Manila')->startOfDay();
        $to = CarbonImmutable::parse($input['to'] ?? $today, 'Asia/Manila')->startOfDay()->addDay();
        abort_if($from >= $to || $from->diffInDays($to) > 366, 422, 'Select a date range of at most 366 days.');
        $filters['from'] = $from->utc()->toIso8601String();
        $filters['to'] = $to->utc()->toIso8601String();
        $id = DB::transaction(function () use ($input, $filters, $request, $audit): int {
            $id = DB::table('reporting_exports')->insertGetId(['requested_by' => $request->user()->id, 'report_key' => $input['report_key'], 'filters' => json_encode($filters, JSON_THROW_ON_ERROR), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
            $export = DB::table('reporting_exports')->where('id', $id)->first(['public_id']);
            BuildReportExport::dispatch($id)->afterCommit();
            $audit->record($request->user(), 'report.export_requested', 'report_export', $export->public_id, [], ['report_key' => $input['report_key']], $input['reason']);

            return $id;
        });

        $export = DB::table('reporting_exports')->where('id', $id)->first(['public_id as id', 'report_key', 'filters', 'status', 'created_at']);

        return ApiResponse::success(['export' => $export], 202);
    }

    public function download(Request $request, string $id, SecurityAudit $audit): StreamedResponse
    {
        $export = DB::table('reporting_exports')->where('public_id', $id)->first();
        abort_unless($export !== null, 404);
        abort_unless($request->user()->id === $export->requested_by || $request->user()->isOwner(), 404);
        abort_unless($export->status === 'completed' && $export->expires_at !== null && CarbonImmutable::parse($export->expires_at)->isFuture() && $export->object_key !== null, 410, 'The export is not available or has expired.');
        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($disk->exists($export->object_key), 410, 'The export file is no longer available.');
        $audit->record($request->user(), 'report.export_downloaded', 'report_export', $id, [], [], 'Authorized export download.');

        return $disk->download($export->object_key, $export->report_key.'-'.$id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}

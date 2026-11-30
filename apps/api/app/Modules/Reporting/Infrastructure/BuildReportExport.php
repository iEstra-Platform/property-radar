<?php

namespace App\Modules\Reporting\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class BuildReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(private readonly int $exportId) {}

    public function handle(): void
    {
        $export = DB::table('reporting_exports')->where('id', $this->exportId)->first();
        if (! $export || $export->status === 'completed' || $export->status === 'expired') {
            return;
        }
        DB::table('reporting_exports')->where('id', $this->exportId)->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
        $filters = json_decode((string) $export->filters, true, 512, JSON_THROW_ON_ERROR);
        $temp = tmpfile();
        if (! is_resource($temp)) {
            throw new \RuntimeException('export_temp_unavailable');
        }
        try {
            $this->write($temp, $export->report_key, $filters);
            rewind($temp);
            $key = 'report-exports/'.$export->public_id.'.csv';
            $stored = Storage::disk(config('filesystems.default'))->put($key, $temp, ['visibility' => 'private', 'ContentType' => 'text/csv; charset=UTF-8']);
            if (! $stored) {
                throw new \RuntimeException('export_storage_failed');
            }
            DB::table('reporting_exports')->where('id', $this->exportId)->update(['status' => 'completed', 'object_key' => $key, 'completed_at' => now(), 'expires_at' => now()->addDay(), 'failure_code' => null, 'updated_at' => now()]);
        } finally {
            fclose($temp);
        }
    }

    /** @param resource $stream
     * @param array<string,mixed> $filters */
    private function write($stream, string $report, array $filters): void
    {
        $columns = $report === 'transactions'
            ? ['reference', 'customer', 'email', 'organization', 'invoice', 'plan', 'gateway', 'payment_method', 'type', 'gross_minor', 'fee_minor', 'net_minor', 'currency', 'status', 'paid_at', 'created_at']
            : ['reference', 'customer', 'email', 'invoice', 'plan', 'amount_minor', 'currency', 'status', 'created_at'];
        fputcsv($stream, $columns, ',', '"', '\\', "\r\n");
        $query = match ($report) {
            'outstanding-invoices' => $this->invoices($filters),
            'failed-payments' => $this->failedPayments($filters),
            default => $this->transactions($report, $filters),
        };
        $cursorColumn = match ($report) {
            'outstanding-invoices' => 'i.id',
            'failed-payments' => 'pa.id',
            default => 't.id',
        };
        $query->chunkById(500, function ($rows) use ($stream, $columns): void {
            foreach ($rows as $row) {
                $values = [];
                foreach ($columns as $column) {
                    $value = $row->{$column} ?? '';
                    $values[] = is_string($value) && preg_match('/^[\x00-\x20]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
                }
                fputcsv($stream, $values, ',', '"', '\\', "\r\n");
            }
        }, $cursorColumn, 'cursor_id');
    }

    /** @param array<string,mixed> $filters */
    private function transactions(string $report, array $filters): Builder
    {
        return DB::table('billing_transactions as t')->join('billing_accounts as a', 'a.id', '=', 't.account_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.owner_user_id')->leftJoin('organizations as o', 'o.id', '=', 'a.organization_id')
            ->leftJoin('billing_invoices as i', 'i.id', '=', 't.invoice_id')->leftJoin('billing_plan_versions as v', 'v.id', '=', 't.plan_version_id')->leftJoin('billing_plans as p', 'p.id', '=', 'v.plan_id')
            ->when($report === 'failed-payments', fn (Builder $q) => $q->where('t.status', 'failed'))
            ->when(isset($filters['from']), fn (Builder $q) => $q->where('t.created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $q) => $q->where('t.created_at', '<', $filters['to']))
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('t.status', $filters['status']))
            ->when(isset($filters['provider']), fn (Builder $q) => $q->where('t.provider', $filters['provider']))
            ->when(isset($filters['transaction_type']), fn (Builder $q) => $q->where('t.transaction_type', $filters['transaction_type']))
            ->when(isset($filters['q']), function (Builder $q) use ($filters): void {
                $like = '%'.addcslashes((string) $filters['q'], '%_\\').'%';
                $q->where(fn (Builder $search) => $search->where('t.provider_transaction_ref', 'ilike', $like)->orWhere('u.name', 'ilike', $like)->orWhere('u.email', 'ilike', $like)->orWhere('o.name', 'ilike', $like)->orWhere('i.invoice_number', 'ilike', $like));
            })
            ->selectRaw('t.id AS cursor_id, t.provider_transaction_ref AS reference, COALESCE(u.name,o.name,\'\') AS customer, COALESCE(u.email,\'\') AS email, COALESCE(o.name,\'\') AS organization, COALESCE(i.invoice_number,\'\') AS invoice, COALESCE(p.name,\'\') AS plan, t.provider AS gateway, concat_ws(\' \',t.method_metadata->>\'brand\',t.method_metadata->>\'type\') AS payment_method, t.transaction_type AS type, t.gross_minor, t.gateway_fee_minor AS fee_minor, t.settlement_minor AS net_minor, t.currency, t.status, t.paid_at, t.created_at');
    }

    /** @param array<string,mixed> $filters */
    private function invoices(array $filters): Builder
    {
        return DB::table('billing_invoices as i')->join('billing_accounts as a', 'a.id', '=', 'i.billing_account_id')->leftJoin('users as u', 'u.id', '=', 'a.owner_user_id')->leftJoin('billing_subscriptions as s', 's.id', '=', 'i.subscription_id')->leftJoin('billing_plan_versions as v', 'v.id', '=', 'i.plan_version_id')->leftJoin('billing_plans as p', 'p.id', '=', 'v.plan_id')
            ->whereIn('i.status', ['open', 'uncollectible'])->when(isset($filters['from']), fn (Builder $q) => $q->where('i.created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $q) => $q->where('i.created_at', '<', $filters['to']))
            ->selectRaw('i.id AS cursor_id, i.invoice_number AS reference, u.name AS customer, u.email, i.invoice_number AS invoice, COALESCE(p.name,\'\') AS plan, i.total_minor AS amount_minor, i.currency, i.status, i.created_at');
    }

    /** @param array<string,mixed> $filters */
    private function failedPayments(array $filters): Builder
    {
        return DB::table('billing_payment_attempts as pa')->join('billing_invoices as i', 'i.id', '=', 'pa.invoice_id')->join('billing_accounts as a', 'a.id', '=', 'i.billing_account_id')->leftJoin('users as u', 'u.id', '=', 'a.owner_user_id')->leftJoin('billing_plan_versions as v', 'v.id', '=', 'i.plan_version_id')->leftJoin('billing_plans as p', 'p.id', '=', 'v.plan_id')
            ->where('pa.status', 'failed')->when(isset($filters['from']), fn (Builder $q) => $q->where('pa.created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $q) => $q->where('pa.created_at', '<', $filters['to']))
            ->selectRaw('pa.id AS cursor_id, COALESCE(pa.provider_checkout_ref,pa.public_id) AS reference, u.name AS customer, u.email, i.invoice_number AS invoice, COALESCE(p.name,\'\') AS plan, i.total_minor AS amount_minor, i.currency, pa.status, pa.created_at');
    }

    public function failed(Throwable $exception): void
    {
        DB::table('reporting_exports')->where('id', $this->exportId)->whereNotIn('status', ['completed', 'expired'])->update(['status' => 'failed', 'failure_code' => 'export_failed', 'updated_at' => now()]);
    }
}

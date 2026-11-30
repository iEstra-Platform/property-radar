<?php

namespace App\Modules\Ingestion\Application;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AiBudgetService
{
    /** @return array{from:string,to:string} */
    public function period(string $period): array
    {
        $now = now('UTC');

        return $period === 'day'
            ? ['from' => $now->copy()->startOfDay()->toDateTimeString(), 'to' => $now->copy()->addDay()->startOfDay()->toDateTimeString()]
            : ['from' => $now->copy()->startOfMonth()->toDateTimeString(), 'to' => $now->copy()->addMonth()->startOfMonth()->toDateTimeString()];
    }

    public function assertAvailable(string $provider, string $model): void
    {
        foreach (['day', 'month'] as $periodName) {
            $budget = DB::table('ingestion_ai_budgets')->where(['period' => $periodName, 'provider' => $provider, 'model' => $model])->where('enabled', true)->first();
            if (! $budget) {
                throw new RuntimeException('AI extraction is disabled until an explicit provider/model budget is configured.');
            }
            $period = $this->period($periodName);
            $usage = DB::table('ingestion_ai_usage')->where('provider', $provider)->where('model', $model)->where('occurred_at', '>=', $period['from'])->where('occurred_at', '<', $period['to'])->selectRaw('COALESCE(SUM(request_count),0) AS requests,COALESCE(SUM(input_tokens+output_tokens),0) AS tokens,COALESCE(SUM(estimated_cost_minor),0) AS cost')->first();
            if ($usage->requests >= $budget->max_requests || $usage->tokens >= $budget->max_tokens || $usage->cost >= $budget->max_estimated_cost_minor) {
                throw new RuntimeException('Configured AI extraction budget is exhausted.');
            }
        }
    }

    /** @param array{provider:string,model:string,input_tokens:int,output_tokens:int,estimated_cost_minor:int} $usage */
    public function record(array $usage, string $status, ?int $candidateId = null, int $durationMs = 0): void
    {
        DB::table('ingestion_ai_usage')->insert([
            'provider' => $usage['provider'], 'model' => $usage['model'], 'request_count' => 1,
            'input_tokens' => $usage['input_tokens'], 'output_tokens' => $usage['output_tokens'], 'estimated_cost_minor' => $usage['estimated_cost_minor'],
            'duration_ms' => $durationMs, 'status' => $status, 'candidate_id' => $candidateId, 'occurred_at' => now(),
        ]);
    }
}

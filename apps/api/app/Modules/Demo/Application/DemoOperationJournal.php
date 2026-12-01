<?php

namespace App\Modules\Demo\Application;

use Illuminate\Support\Facades\DB;

class DemoOperationJournal
{
    /** @param array<string,mixed> $outcome */
    public function record(string $operationId, string $event, array $outcome): void
    {
        DB::table('demo_retirement_operation_events')->insert([
            'operation_id' => $operationId,
            'event' => $event,
            'domain' => null,
            'outcome' => json_encode($outcome, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}

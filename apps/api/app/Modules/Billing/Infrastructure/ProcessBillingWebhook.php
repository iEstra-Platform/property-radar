<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Application\ProcessPayMongoEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ProcessBillingWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public function __construct(public int $eventId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15, 60, 300];
    }

    public function handle(ProcessPayMongoEvent $processor): void
    {
        try {
            $processor->handle($this->eventId);
        } catch (Throwable $error) {
            DB::table('billing_webhook_events')->where('id', $this->eventId)->update(['status' => 'failed', 'failure_code' => preg_match('/^[a-z0-9_]+$/', $error->getMessage()) ? $error->getMessage() : 'processing_error']);
            throw $error;
        }
    }
}

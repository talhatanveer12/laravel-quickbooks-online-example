<?php

namespace App\Jobs;

use App\Models\LocalInvoice;
use App\Services\QuickBooks\InvoicePusher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushing happens on the queue, never inside the web request:
 * QuickBooks can be slow or rate-limited. The push is idempotent, so retries are safe.
 */
class PushInvoiceToQuickBooks implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public LocalInvoice $invoice) {}

    /** Back off between attempts: 30s, 2m, 5m, 10m. */
    public function backoff(): array
    {
        return [30, 120, 300, 600];
    }

    public function uniqueId(): string
    {
        return (string) $this->invoice->id;
    }

    public function handle(InvoicePusher $pusher): void
    {
        $pusher->push($this->invoice->fresh());
    }
}

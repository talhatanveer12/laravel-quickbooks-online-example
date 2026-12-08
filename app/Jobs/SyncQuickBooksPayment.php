<?php

namespace App\Jobs;

use App\Services\QuickBooks\PaymentSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncQuickBooksPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public string $realmId, public string $paymentId) {}

    public function backoff(): array
    {
        return [30, 120, 300, 600];
    }

    public function handle(PaymentSync $payments): void
    {
        $payments->sync($this->realmId, $this->paymentId);
    }
}

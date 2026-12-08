<?php

namespace App\Services\QuickBooks;

use App\Exceptions\QuickBooksException;
use App\Models\Account;
use App\Models\LocalInvoice;

/**
 * A webhook only says *which* payment changed. This fetches the payment,
 * follows its linked transactions to the invoices it pays, and marks them paid.
 */
class PaymentSync
{
    public function __construct(private readonly QuickBooksConnector $connector) {}

    /** @return int number of local invoices marked as paid */
    public function sync(string $realmId, string $paymentId): int
    {
        $account = Account::where('qb_realm_id', $realmId)->first();

        if (! $account) {
            return 0; // a company that has since disconnected
        }

        $dataService = $this->connector->forAccount($account);
        $payment = $dataService->FindById('Payment', $paymentId);

        if (! $payment) {
            throw new QuickBooksException((string) $dataService->getLastError()?->getResponseBody());
        }

        $invoiceIds = [];
        foreach ($this->wrap($payment->Line ?? null) as $line) {
            foreach ($this->wrap($line->LinkedTxn ?? null) as $txn) {
                if (($txn->TxnType ?? null) === 'Invoice') {
                    $invoiceIds[] = (string) $txn->TxnId;
                }
            }
        }

        if ($invoiceIds === []) {
            return 0;
        }

        // A payment can cover part of an invoice. This sample marks an invoice paid
        // only when QuickBooks reports nothing left to pay on it.
        $paid = 0;
        foreach (array_unique($invoiceIds) as $qbInvoiceId) {
            $qbInvoice = $dataService->FindById('Invoice', $qbInvoiceId);

            if ($qbInvoice && (float) $qbInvoice->Balance === 0.0) {
                $paid += LocalInvoice::where('account_id', $account->id)
                    ->where('qb_invoice_id', $qbInvoiceId)
                    ->whereNull('paid_at')
                    ->update(['paid_at' => now()]);
            }
        }

        return $paid;
    }

    /** The SDK returns a single object or an array depending on how many there are. */
    private function wrap(mixed $value): array
    {
        return match (true) {
            $value === null => [],
            is_array($value) => $value,
            default => [$value],
        };
    }
}

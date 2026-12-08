<?php

namespace App\Services\QuickBooks;

use App\Exceptions\QuickBooksException;
use App\Models\InvoiceItem;
use App\Models\LocalInvoice;
use QuickBooksOnline\API\Facades\Invoice;

class InvoicePusher
{
    public function __construct(
        private readonly QuickBooksConnector $connector,
        private readonly CustomerSync $customers,
    ) {}

    public function push(LocalInvoice $local): void
    {
        if ($local->qb_invoice_id) {
            return; // already in QuickBooks — pushing twice would duplicate it
        }

        $local->loadMissing('items', 'customer', 'account');
        $dataService = $this->connector->forAccount($local->account);

        $invoice = Invoice::create([
            'CustomerRef' => ['value' => $this->customers->qbIdFor($local->customer, $dataService)],
            'DocNumber' => (string) $local->number,
            'Line' => $local->items->map(fn (InvoiceItem $item) => [
                'Amount' => $item->total,
                'Description' => $item->description,
                'DetailType' => 'SalesItemLineDetail',
                'SalesItemLineDetail' => [
                    'ItemRef' => ['value' => $item->qb_item_id],
                    'Qty' => $item->quantity,
                    'UnitPrice' => $item->unit_price,
                ],
            ])->all(),
        ]);

        $created = $dataService->Add($invoice);

        if (! $created) {
            throw new QuickBooksException((string) $dataService->getLastError()?->getResponseBody());
        }

        $local->update(['qb_invoice_id' => (string) $created->Id]);
    }
}

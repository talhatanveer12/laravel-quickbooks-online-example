<?php

namespace App\Services\QuickBooks;

use App\Exceptions\QuickBooksException;
use App\Models\Customer;
use QuickBooksOnline\API\DataService\DataService;
use QuickBooksOnline\API\Facades\Customer as QbCustomer;

/**
 * Every QuickBooks invoice needs a QuickBooks customer. This finds or creates
 * one and stores its id on the local customer, so it only happens once.
 */
class CustomerSync
{
    public function qbIdFor(Customer $customer, DataService $dataService): string
    {
        if ($customer->qb_customer_id) {
            return $customer->qb_customer_id;
        }

        // DisplayName is unique in QuickBooks, so reuse a match instead of failing on create.
        $name = str_replace("'", "\\'", $customer->name);
        $existing = $dataService->Query("SELECT * FROM Customer WHERE DisplayName = '{$name}'");

        if (! empty($existing)) {
            $qbId = (string) $existing[0]->Id;
        } else {
            $created = $dataService->Add(QbCustomer::create(array_filter([
                'DisplayName' => $customer->name,
                'PrimaryEmailAddr' => $customer->email ? ['Address' => $customer->email] : null,
            ])));

            if (! $created) {
                throw new QuickBooksException((string) $dataService->getLastError()?->getResponseBody());
            }

            $qbId = (string) $created->Id;
        }

        $customer->update(['qb_customer_id' => $qbId]);

        return $qbId;
    }
}

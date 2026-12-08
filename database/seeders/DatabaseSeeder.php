<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** One demo account with two customers and three unsynced invoices. */
    public function run(): void
    {
        $itemId = (string) config('services.quickbooks.default_item_id');

        $account = Account::create(['name' => 'Demo Stables Ltd']);

        $ada = $account->customers()->create(['name' => 'Ada Rider', 'email' => 'ada@example.com']);
        $ben = $account->customers()->create(['name' => 'Ben Groom', 'email' => 'ben@example.com']);

        $invoices = [
            [$ada, 1001, [['Monthly livery', 1, 450.00], ['Farrier visit', 1, 85.00]]],
            [$ben, 1002, [['Riding lessons', 4, 40.00]]],
            [$ada, 1003, [['Feed top-up', 3, 22.50]]],
        ];

        foreach ($invoices as [$customer, $number, $lines]) {
            $invoice = $account->invoices()->create(['customer_id' => $customer->id, 'number' => $number]);

            foreach ($lines as [$description, $quantity, $unitPrice]) {
                $invoice->items()->create([
                    'description' => $description,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'qb_item_id' => $itemId,
                ]);
            }
        }
    }
}

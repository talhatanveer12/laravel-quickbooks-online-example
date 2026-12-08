<?php

namespace App\Http\Controllers;

use App\Jobs\SyncQuickBooksPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class QuickBooksWebhookController extends Controller
{
    /**
     * Intuit calls this when something changes in a connected company.
     * Verify the signature, queue the work, reply fast.
     */
    public function handle(Request $request): Response
    {
        $expected = base64_encode(hash_hmac(
            'sha256',
            $request->getContent(),
            (string) config('services.quickbooks.webhook_verifier_token'),
            true,
        ));

        abort_unless(hash_equals($expected, (string) $request->header('intuit-signature')), 401);

        foreach ($request->input('eventNotifications', []) as $notification) {
            foreach ($notification['dataChangeEvent']['entities'] ?? [] as $entity) {
                if (($entity['name'] ?? null) === 'Payment') {
                    SyncQuickBooksPayment::dispatch((string) $notification['realmId'], (string) $entity['id']);
                }
            }
        }

        return response()->noContent();
    }
}

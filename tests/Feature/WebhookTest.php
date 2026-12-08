<?php

namespace Tests\Feature;

use App\Jobs\SyncQuickBooksPayment;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    private const VERIFIER = 'test-verifier-token';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.quickbooks.webhook_verifier_token' => self::VERIFIER]);
        Queue::fake();
    }

    private function payload(): string
    {
        return json_encode(['eventNotifications' => [[
            'realmId' => '9130350000000000',
            'dataChangeEvent' => ['entities' => [
                ['name' => 'Payment', 'id' => '42', 'operation' => 'Create'],
                ['name' => 'Customer', 'id' => '7', 'operation' => 'Update'],
            ]],
        ]]]);
    }

    private function send(string $body, string $signature)
    {
        return $this->call('POST', '/quickbooks/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_INTUIT_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_it_rejects_a_bad_signature(): void
    {
        $this->send($this->payload(), base64_encode('not-the-signature'))->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function test_it_rejects_a_missing_signature(): void
    {
        $this->send($this->payload(), '')->assertUnauthorized();
    }

    public function test_a_valid_signature_queues_only_payment_events(): void
    {
        $body = $this->payload();
        $signature = base64_encode(hash_hmac('sha256', $body, self::VERIFIER, true));

        $this->send($body, $signature)->assertNoContent();

        Queue::assertPushed(SyncQuickBooksPayment::class, 1);
        Queue::assertPushed(SyncQuickBooksPayment::class, fn ($job) => $job->realmId === '9130350000000000' && $job->paymentId === '42');
    }

    public function test_a_tampered_body_is_rejected(): void
    {
        $signature = base64_encode(hash_hmac('sha256', $this->payload(), self::VERIFIER, true));

        $this->send(str_replace('"42"', '"43"', $this->payload()), $signature)->assertUnauthorized();
    }
}

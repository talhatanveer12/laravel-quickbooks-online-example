<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\QuickBooks\TokenManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use QuickBooksOnline\API\Core\OAuth\OAuth2\OAuth2AccessToken;
use QuickBooksOnline\API\Core\OAuth\OAuth2\OAuth2LoginHelper;
use Tests\TestCase;

class TokenManagerTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $expiresIn): Account
    {
        return Account::create([
            'name' => 'Test Co',
            'qb_realm_id' => '123',
            'qb_access_token' => encrypt('old-access'),
            'qb_refresh_token' => encrypt('old-refresh'),
            'qb_expires_at' => now()->modify($expiresIn),
        ]);
    }

    public function test_a_token_that_is_still_valid_is_returned_without_refreshing(): void
    {
        $manager = new TokenManager(fn () => $this->fail('Should not refresh.'));

        $this->assertSame('old-access', $manager->freshAccessToken($this->account('+30 minutes')));
    }

    public function test_an_expiring_token_is_refreshed_and_the_new_refresh_token_is_stored(): void
    {
        $account = $this->account('+2 minutes');

        $token = Mockery::mock(OAuth2AccessToken::class);
        $token->shouldReceive('getAccessToken')->andReturn('new-access');
        $token->shouldReceive('getRefreshToken')->andReturn('new-refresh');
        $token->shouldReceive('getAccessTokenValidationPeriodInSeconds')->andReturn(3600);

        $helper = Mockery::mock(OAuth2LoginHelper::class);
        $helper->shouldReceive('refreshAccessTokenWithRefreshToken')->once()->with('old-refresh')->andReturn($token);

        $manager = new TokenManager(fn () => $helper);

        $this->assertSame('new-access', $manager->freshAccessToken($account));

        $account->refresh();
        $this->assertSame('new-refresh', decrypt($account->qb_refresh_token));
        $this->assertTrue($account->qb_expires_at->isAfter(now()->addMinutes(55)));
    }
}

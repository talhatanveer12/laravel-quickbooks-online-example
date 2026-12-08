<?php

namespace App\Services\QuickBooks;

use App\Exceptions\QuickBooksException;
use App\Models\Account;
use Closure;
use Illuminate\Support\Facades\Cache;
use QuickBooksOnline\API\Core\OAuth\OAuth2\OAuth2LoginHelper;

/**
 * Access tokens last about an hour. Every API call goes through
 * freshAccessToken(), which refreshes them shortly before they expire.
 */
class TokenManager
{
    /** @param  (Closure(): OAuth2LoginHelper)|null  $helperFactory  swapped out in tests */
    public function __construct(private ?Closure $helperFactory = null)
    {
        $this->helperFactory ??= fn () => new OAuth2LoginHelper(
            config('services.quickbooks.client_id'),
            config('services.quickbooks.client_secret'),
        );
    }

    public function freshAccessToken(Account $account): string
    {
        if (! $account->isConnectedToQuickBooks()) {
            throw new QuickBooksException("Account {$account->id} is not connected to QuickBooks.");
        }

        if ($account->qb_expires_at?->isAfter(now()->addMinutes(5))) {
            return decrypt($account->qb_access_token);
        }

        // Two queue workers refreshing at once would each get a new refresh token,
        // and one of them would be thrown away. A lock keeps it to one refresh.
        return Cache::lock("quickbooks-refresh-{$account->id}", 30)->block(10, function () use ($account) {
            $account->refresh();

            if ($account->qb_expires_at?->isAfter(now()->addMinutes(5))) {
                return decrypt($account->qb_access_token); // another worker just refreshed it
            }

            $token = ($this->helperFactory)()->refreshAccessTokenWithRefreshToken(decrypt($account->qb_refresh_token));

            // The refresh token can change on every refresh — always store the new one.
            $account->update([
                'qb_access_token' => encrypt($token->getAccessToken()),
                'qb_refresh_token' => encrypt($token->getRefreshToken()),
                'qb_expires_at' => now()->addSeconds($token->getAccessTokenValidationPeriodInSeconds()),
            ]);

            return $token->getAccessToken();
        });
    }
}

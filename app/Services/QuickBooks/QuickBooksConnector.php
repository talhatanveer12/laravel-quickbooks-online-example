<?php

namespace App\Services\QuickBooks;

use App\Models\Account;
use QuickBooksOnline\API\Core\OAuth\OAuth2\OAuth2LoginHelper;
use QuickBooksOnline\API\DataService\DataService;

/**
 * Builds SDK objects in one place, so the rest of the app (and the tests)
 * never call DataService::Configure() directly.
 */
class QuickBooksConnector
{
    public function __construct(private readonly TokenManager $tokens) {}

    /** A DataService for the OAuth flow: no tokens yet. */
    public function forOAuth(?string $state = null): DataService
    {
        return DataService::Configure(array_filter([
            'auth_mode' => 'oauth2',
            'ClientID' => config('services.quickbooks.client_id'),
            'ClientSecret' => config('services.quickbooks.client_secret'),
            'RedirectURI' => route('quickbooks.callback'),
            'scope' => 'com.intuit.quickbooks.accounting',
            'baseUrl' => config('services.quickbooks.environment'), // "Development" or "Production"
            'state' => $state,
        ]));
    }

    /** A DataService that can read and write the account's QuickBooks company. */
    public function forAccount(Account $account): DataService
    {
        $dataService = DataService::Configure([
            'auth_mode' => 'oauth2',
            'ClientID' => config('services.quickbooks.client_id'),
            'ClientSecret' => config('services.quickbooks.client_secret'),
            'accessTokenKey' => $this->tokens->freshAccessToken($account),
            'refreshTokenKey' => decrypt($account->qb_refresh_token),
            'QBORealmID' => $account->qb_realm_id,
            'baseUrl' => config('services.quickbooks.environment'),
        ]);

        $dataService->throwExceptionOnError(false); // we check getLastError() ourselves

        return $dataService;
    }

    public function loginHelper(): OAuth2LoginHelper
    {
        return new OAuth2LoginHelper(
            config('services.quickbooks.client_id'),
            config('services.quickbooks.client_secret'),
        );
    }
}

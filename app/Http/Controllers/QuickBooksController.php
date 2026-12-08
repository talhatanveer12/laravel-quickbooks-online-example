<?php

namespace App\Http\Controllers;

use App\Jobs\PushInvoiceToQuickBooks;
use App\Models\Account;
use App\Models\LocalInvoice;
use App\Services\QuickBooks\QuickBooksConnector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class QuickBooksController extends Controller
{
    public function __construct(private readonly QuickBooksConnector $quickbooks) {}

    public function index(): View
    {
        return view('dashboard', [
            'account' => $account = $this->account(),
            'invoices' => $account->invoices()->with('customer', 'items')->orderBy('number')->get(),
        ]);
    }

    /** Send the user to Intuit's consent screen. */
    public function connect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('quickbooks_oauth_state', $state);

        return redirect($this->quickbooks->forOAuth($state)->getOAuth2LoginHelper()->getAuthorizationCodeURL());
    }

    /** Intuit redirects back here with ?code=…&realmId=…&state=… */
    public function callback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('quickbooks_oauth_state');
        abort_unless($expected && hash_equals($expected, (string) $request->query('state')), 403, 'Invalid OAuth state.');

        if ($request->filled('error')) {
            return redirect()->route('dashboard')->with('status', 'QuickBooks connection was cancelled.');
        }

        $request->validate(['code' => 'required|string', 'realmId' => 'required|string']);

        $helper = $this->quickbooks->forOAuth($expected)->getOAuth2LoginHelper();
        $token = $helper->exchangeAuthorizationCodeForToken($request->query('code'), $request->query('realmId'));

        $this->account()->update([
            'qb_realm_id' => $request->query('realmId'),
            'qb_access_token' => encrypt($token->getAccessToken()),
            'qb_refresh_token' => encrypt($token->getRefreshToken()),
            'qb_expires_at' => now()->addSeconds($token->getAccessTokenValidationPeriodInSeconds()),
        ]);

        return redirect()->route('dashboard')->with('status', 'QuickBooks connected.');
    }

    /** Revoke the tokens at Intuit, then forget them locally. */
    public function disconnect(): RedirectResponse
    {
        $account = $this->account();

        if ($account->qb_refresh_token) {
            try {
                $this->quickbooks->loginHelper()->revokeToken(decrypt($account->qb_refresh_token));
            } catch (Throwable $e) {
                report($e); // still disconnect locally
            }
        }

        $account->update([
            'qb_realm_id' => null,
            'qb_access_token' => null,
            'qb_refresh_token' => null,
            'qb_expires_at' => null,
        ]);

        return redirect()->route('dashboard')->with('status', 'QuickBooks disconnected.');
    }

    public function push(LocalInvoice $invoice): RedirectResponse
    {
        abort_unless($invoice->account_id === $this->account()->id, 404);

        PushInvoiceToQuickBooks::dispatch($invoice);

        return redirect()->route('dashboard')->with('status', "Invoice #{$invoice->number} queued for QuickBooks.");
    }

    /**
     * This sample has a single demo account so it runs without a login system.
     * In a real app this is $request->user()->account.
     */
    private function account(): Account
    {
        return Account::query()->firstOrFail();
    }
}

# Laravel + QuickBooks Online example

A small, runnable Laravel 13 app that connects to **QuickBooks Online**. It lets a customer connect their QuickBooks company with OAuth 2.0, pushes invoices from a queue without ever creating duplicates, and marks invoices as paid when QuickBooks sends a signed payment webhook.

It's the companion code for the article **[Laravel and QuickBooks Online: OAuth, invoices and webhooks](https://talhatanveer.com/blog/laravel-quickbooks-online-integration)**, which explains the reasoning behind each part.

## What it shows

1. **Connect:** each account connects its own QuickBooks company through Intuit's OAuth 2.0 flow, with a `state` check and a Disconnect button that revokes the tokens.
2. **Tokens:** every call goes through one `TokenManager`. It refreshes the access token shortly before it expires and always stores the new refresh token. A cache lock stops two queue workers from refreshing at the same time.
3. **Invoices:** a queued job pushes each invoice. The QuickBooks id is saved on the local record, so retries and backfills can't create duplicates. QuickBooks customers are found or created once, then remembered.
4. **Payments:** the webhook verifies the `intuit-signature` HMAC, queues a job and replies straight away. The job follows the payment to the invoices it pays and marks them paid once QuickBooks shows nothing left to pay.
5. **Backfill:** `php artisan quickbooks:backfill {account}` queues every invoice that isn't in QuickBooks yet, in batches of 50.

| Piece | File |
|---|---|
| OAuth connect, callback, disconnect | [`app/Http/Controllers/QuickBooksController.php`](app/Http/Controllers/QuickBooksController.php) |
| SDK setup in one place | [`app/Services/QuickBooks/QuickBooksConnector.php`](app/Services/QuickBooks/QuickBooksConnector.php) |
| Token refresh | [`app/Services/QuickBooks/TokenManager.php`](app/Services/QuickBooks/TokenManager.php) |
| Idempotent invoice push | [`app/Services/QuickBooks/InvoicePusher.php`](app/Services/QuickBooks/InvoicePusher.php), [`app/Jobs/PushInvoiceToQuickBooks.php`](app/Jobs/PushInvoiceToQuickBooks.php) |
| Customer lookup or creation | [`app/Services/QuickBooks/CustomerSync.php`](app/Services/QuickBooks/CustomerSync.php) |
| Signed webhook | [`app/Http/Controllers/QuickBooksWebhookController.php`](app/Http/Controllers/QuickBooksWebhookController.php) |
| Payment to paid invoice | [`app/Services/QuickBooks/PaymentSync.php`](app/Services/QuickBooks/PaymentSync.php) |
| Backfill command | [`routes/console.php`](routes/console.php) |

## Requirements

- PHP 8.3+ and Composer
- A free [Intuit Developer](https://developer.intuit.com) account. It comes with a sandbox QuickBooks company.

The official [QuickBooks PHP SDK](https://github.com/intuit/QuickBooks-V3-PHP-SDK) (`quickbooks/v3-php-sdk` 6.x) still requires Guzzle 7, so this project pins Guzzle 7 instead of the Guzzle 8 that ships with Laravel 13. Laravel's HTTP client works with either version.

## Setup

```bash
git clone https://github.com/talhatanveer12/laravel-quickbooks-online-example.git
cd laravel-quickbooks-online-example
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # one demo account, two customers, three invoices
```

### Create the Intuit app

1. In the Intuit Developer portal, create an app with the **Accounting** scope.
2. Under **Development → Keys & credentials**, copy the client ID and secret into `.env`:
   ```dotenv
   QUICKBOOKS_CLIENT_ID=...
   QUICKBOOKS_CLIENT_SECRET=...
   QUICKBOOKS_ENVIRONMENT=Development
   ```
3. Add `http://localhost:8000/quickbooks/callback` as a redirect URI.
4. The demo invoices point at product/service id `1`. Sandbox companies usually have a "Services" item with that id. If yours doesn't, set `QUICKBOOKS_DEFAULT_ITEM_ID` to an id from **Sales → Products and services**, then run `php artisan migrate:fresh --seed`.

### Run it

```bash
php artisan serve        # http://localhost:8000
php artisan queue:work   # in a second terminal: pushes and payment syncs run here
```

Open the app and click **Connect to QuickBooks**. Choose your sandbox company, then click **Push** on an invoice. Refresh the page, and the invoice now shows its QuickBooks id. You'll find it in the sandbox under **Sales → Invoices**.

### Webhooks (optional)

Intuit needs a public HTTPS URL, so expose your local server with a tunnel such as `cloudflared tunnel --url http://localhost:8000` or `ngrok http 8000`. Then:

1. In the developer portal, open **Webhooks**, set the endpoint to `https://<your-tunnel>/quickbooks/webhook` and subscribe to **Payment** events.
2. Copy the **verifier token** into `QUICKBOOKS_WEBHOOK_VERIFIER_TOKEN`.
3. In the sandbox, receive a payment against one of the pushed invoices. Within a minute or so the invoice shows as paid.

The webhook route is excluded from CSRF protection in [`bootstrap/app.php`](bootstrap/app.php), because Intuit can't send a CSRF token. The signature check is what protects it. Intuit has been changing its webhook payload format, so if events stop arriving, check [Intuit's webhook docs](https://developer.intuit.com/app/developer/qbo/docs/develop/webhooks) for the current format.

## Tests

```bash
php artisan test
```

The tests use mocks, so they need no Intuit account and make no network calls. They cover:

- the webhook signature: a valid, bad, missing or tampered signature;
- that an invoice already in QuickBooks is never pushed again;
- that a failed push leaves the invoice ready to retry;
- that token refresh stores the new refresh token;
- that full and partial payments are handled correctly;
- the backfill command;
- the OAuth `state` check.

## Going to production

- Replace the single demo account (`QuickBooksController::account()`) with your real one, for example `$request->user()->account`.
- Use a persistent queue (database, Redis or SQS) and a process manager for `queue:work`.
- Intuit's **Production** keys require completing the app assessment in the developer portal.
- Tokens are stored with Laravel's `encrypt()`, so keep `APP_KEY` safe and never rotate it without re-encrypting them.

## Author

**Talha Tanveer**, a full-stack software engineer in Lahore, Pakistan.
[talhatanveer.com](https://talhatanveer.com) · [Blog](https://talhatanveer.com/blog) · [dev.to](https://dev.to/talha_tanveer_1bd81cdc363)

Released under the [MIT License](LICENSE).

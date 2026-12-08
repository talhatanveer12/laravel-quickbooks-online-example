<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laravel + QuickBooks Online example</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 760px; margin: 2rem auto; padding: 0 1rem; color: #1f2328; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { text-align: left; padding: .5rem; border-bottom: 1px solid #d0d7de; }
        .status { background: #ddf4ff; padding: .75rem 1rem; border-radius: 6px; }
        .muted { color: #656d76; }
        button, .button { font: inherit; padding: .4rem .8rem; border-radius: 6px; border: 1px solid #1f883d; background: #1f883d; color: #fff; cursor: pointer; text-decoration: none; display: inline-block; }
        button.secondary { background: #fff; color: #cf222e; border-color: #cf222e; }
        form { display: inline; }
    </style>
</head>
<body>
    <h1>Laravel + QuickBooks Online</h1>
    <p class="muted">A runnable companion to
        <a href="https://talhatanveer.com/blog/laravel-quickbooks-online-integration">Laravel and QuickBooks Online: OAuth, invoices and webhooks</a>.</p>

    @if (session('status'))
        <p class="status">{{ session('status') }}</p>
    @endif

    <h2>{{ $account->name }}</h2>
    @if ($account->isConnectedToQuickBooks())
        <p>Connected to QuickBooks company <code>{{ $account->qb_realm_id }}</code>.
            <span class="muted">Access token valid until {{ $account->qb_expires_at?->toDayDateTimeString() }}.</span></p>
        <form method="POST" action="{{ route('quickbooks.disconnect') }}">
            @csrf
            <button class="secondary">Disconnect</button>
        </form>
    @else
        <p>Not connected yet.</p>
        <a class="button" href="{{ route('quickbooks.connect') }}">Connect to QuickBooks</a>
    @endif

    <h2>Invoices</h2>
    <table>
        <thead><tr><th>#</th><th>Customer</th><th>Total</th><th>QuickBooks</th><th>Paid</th><th></th></tr></thead>
        <tbody>
        @foreach ($invoices as $invoice)
            <tr>
                <td>{{ $invoice->number }}</td>
                <td>{{ $invoice->customer->name }}</td>
                <td>{{ number_format($invoice->total(), 2) }}</td>
                <td>{{ $invoice->qb_invoice_id ? 'Id '.$invoice->qb_invoice_id : '—' }}</td>
                <td>{{ $invoice->paid_at ? $invoice->paid_at->toDateString() : '—' }}</td>
                <td>
                    @if (! $invoice->qb_invoice_id && $account->isConnectedToQuickBooks())
                        <form method="POST" action="{{ route('invoices.push', $invoice) }}">
                            @csrf
                            <button>Push</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="muted">Pushes run on the queue — keep <code>php artisan queue:work</code> running.</p>
</body>
</html>

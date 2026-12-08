<?php

use App\Http\Controllers\QuickBooksController;
use App\Http\Controllers\QuickBooksWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [QuickBooksController::class, 'index'])->name('dashboard');

Route::get('/quickbooks/connect', [QuickBooksController::class, 'connect'])->name('quickbooks.connect');
Route::get('/quickbooks/callback', [QuickBooksController::class, 'callback'])->name('quickbooks.callback');
Route::post('/quickbooks/disconnect', [QuickBooksController::class, 'disconnect'])->name('quickbooks.disconnect');
Route::post('/invoices/{invoice}/push', [QuickBooksController::class, 'push'])->name('invoices.push');

// Excluded from CSRF protection in bootstrap/app.php — Intuit can't send a CSRF token.
Route::post('/quickbooks/webhook', [QuickBooksWebhookController::class, 'handle'])->name('quickbooks.webhook');

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An invoice in *your* app. Named LocalInvoice so it never gets confused
 * with the SDK's QuickBooksOnline\API\Facades\Invoice.
 */
class LocalInvoice extends Model
{
    use HasFactory;

    protected $table = 'invoices';

    protected $fillable = ['account_id', 'customer_id', 'number', 'qb_invoice_id', 'paid_at'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id');
    }

    public function total(): float
    {
        return (float) $this->items->sum(fn (InvoiceItem $item) => $item->total);
    }
}

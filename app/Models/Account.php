<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'qb_realm_id', 'qb_access_token', 'qb_refresh_token', 'qb_expires_at'];

    protected $hidden = ['qb_access_token', 'qb_refresh_token'];

    protected function casts(): array
    {
        return ['qb_expires_at' => 'datetime'];
    }

    public function isConnectedToQuickBooks(): bool
    {
        return $this->qb_realm_id !== null && $this->qb_refresh_token !== null;
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(LocalInvoice::class);
    }
}

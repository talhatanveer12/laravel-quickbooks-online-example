<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = ['account_id', 'name', 'email', 'qb_customer_id'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}

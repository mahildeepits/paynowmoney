<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MisPrincipalRepayment extends Model
{
    public const METHODS = ['bank' => 'Bank transfer', 'upi' => 'UPI'];

    protected $fillable = [
        'mis_closure_request_id', 'reason', 'amount', 'transfer_method', 'transfer_reference', 'recorded_by', 'paid_at',
    ];

    protected $hidden = ['recorded_by'];

    protected $casts = ['amount' => 'integer', 'paid_at' => 'datetime'];
}

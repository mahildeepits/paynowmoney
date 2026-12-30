<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MisPayoutCredit extends Model
{
    public const STATUSES = [
        'credited' => 'Credited',
        'disabled' => 'Rate is 0%',
        'inactive' => 'Sponsor is inactive',
        'no_sponsor' => 'No sponsor at this level',
        'invalid_chain' => 'Sponsor chain repeats',
        'rounds_to_zero' => 'Rounds down to ₹0',
    ];

    public $timestamps = false;

    protected $fillable = ['level', 'recipient_id', 'percentage', 'amount', 'status', 'wallet_transaction_id'];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}

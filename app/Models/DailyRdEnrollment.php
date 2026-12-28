<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRdEnrollment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['user_id', 'reviewed_by'];

    protected $casts = [
        'maturity_amount' => 'decimal:2',
        'approved_count' => 'integer',
        'installment_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(DailyRdInstallment::class);
    }

    public function nextOpenInstallment(): ?DailyRdInstallment
    {
        return $this->installments()
            ->whereIn('status', ['pending', 'rejected'])
            ->orderBy('installment_number')
            ->first();
    }
}

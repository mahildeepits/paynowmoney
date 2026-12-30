<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MisApplication extends Model
{
    public const STATUSES = [
        'pending_approval' => 'Awaiting review',
        'active' => 'Approved',
        'rejected' => 'Rejected',
        'closure_pending' => 'Early closure under review',
        'repayment_pending' => 'Principal repayment pending',
        'closed' => 'Closed',
    ];

    protected $fillable = [
        'mis_plan_id', 'user_id', 'plan_name', 'deposit_amount', 'monthly_rate', 'monthly_income',
        'duration_months', 'payment_method', 'payment_reference', 'payment_reference_claim',
        'proof_path', 'status', 'admin_remarks', 'reviewed_by', 'reviewed_at', 'start_date',
        'first_payout_date', 'maturity_date', 'next_payout_date',
    ];

    protected $hidden = ['proof_path', 'payment_reference_claim', 'reviewed_by', 'user_id'];

    protected $casts = [
        'deposit_amount' => 'integer',
        'monthly_rate' => 'decimal:6',
        'monthly_income' => 'integer',
        'duration_months' => 'integer',
        'reviewed_at' => 'datetime',
        'start_date' => 'date:Y-m-d',
        'first_payout_date' => 'date:Y-m-d',
        'maturity_date' => 'date:Y-m-d',
        'next_payout_date' => 'date:Y-m-d',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(MisPayout::class);
    }

    public function closureRequests(): HasMany
    {
        return $this->hasMany(MisClosureRequest::class);
    }

    public function latestClosure(): HasOne
    {
        return $this->hasOne(MisClosureRequest::class)->latestOfMany();
    }

    public function principalRepayment(): HasOne
    {
        return $this->hasOne(MisPrincipalRepayment::class);
    }

    public function canRequestEarlyClosure(CarbonInterface $today): bool
    {
        return $this->status === 'active' && $this->next_payout_date !== null
            && $this->maturity_date?->isAfter($today) === true;
    }
}

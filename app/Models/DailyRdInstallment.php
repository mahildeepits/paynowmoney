<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DailyRdInstallment extends Model
{
    protected $guarded = ['id'];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(DailyRdEnrollment::class, 'daily_rd_enrollment_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DailyRdPayment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(DailyRdPayment::class)->latestOfMany();
    }
}

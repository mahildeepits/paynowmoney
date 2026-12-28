<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRdPayment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['proof_path', 'reviewed_by'];

    public function installment(): BelongsTo
    {
        return $this->belongsTo(DailyRdInstallment::class, 'daily_rd_installment_id');
    }
}

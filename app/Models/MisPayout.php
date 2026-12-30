<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MisPayout extends Model
{
    protected $fillable = ['period', 'due_date', 'member_income'];

    protected $casts = ['period' => 'integer', 'due_date' => 'date:Y-m-d', 'member_income' => 'integer'];

    public function credits(): HasMany
    {
        return $this->hasMany(MisPayoutCredit::class)->orderBy('level');
    }
}

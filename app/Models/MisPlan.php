<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MisPlan extends Model
{
    protected $fillable = ['name', 'deposit_amount', 'monthly_rate', 'duration_months', 'is_active'];

    protected $casts = [
        'deposit_amount' => 'integer',
        'monthly_rate' => 'decimal:6',
        'duration_months' => 'integer',
        'is_active' => 'boolean',
        'revision' => 'integer',
    ];

    public function monthlyIncome(): int
    {
        $scaledRate = (int) str_replace('.', '', $this->monthly_rate);

        return intdiv($this->deposit_amount * $scaledRate, 100_000_000);
    }
}

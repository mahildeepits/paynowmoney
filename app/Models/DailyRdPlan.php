<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyRdPlan extends Model
{
    protected $fillable = [
        'name', 'duration_months', 'minimum_daily_amount', 'maximum_daily_amount',
        'daily_amount_step', 'return_basis_points', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean', 'revision' => 'integer'];

    public function installmentCount(): int
    {
        return $this->duration_months * 30;
    }

    public function options(): array
    {
        $options = [];
        for ($amount = $this->minimum_daily_amount; $amount <= $this->maximum_daily_amount; $amount += $this->daily_amount_step) {
            $contribution = $amount * $this->installmentCount();
            $options[] = [
                'daily_amount' => $amount,
                'contribution_total' => $contribution,
                'maturity_amount' => number_format($contribution * (10000 + $this->return_basis_points) / 10000, 2, '.', ''),
            ];
        }

        return $options;
    }
}

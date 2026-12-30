<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class MisReferralSchedule extends Model
{
    protected $fillable = ['effective_on', 'percentages'];

    protected $casts = ['effective_on' => 'date:Y-m-d', 'percentages' => 'array'];

    public static function ratesFor(CarbonInterface $date): array
    {
        return self::where('effective_on', '<=', $date->toDateString())
            ->latest('effective_on')->firstOrFail()->percentages;
    }
}

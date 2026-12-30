<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class ReferralSetting extends Model
{
    use HasFactory;

    public const TYPES = ['ACTIVATION', 'LOAN', 'FD', 'RD'];
    public const MIS_LEVELS = [1, 2, 3, 4, 5, 6];

    public const DEFAULT_ACTIVATION_RATES = [
        1 => 12.0,
        2 => 4.0,
        3 => 3.0,
        4 => 2.0,
        5 => 2.0,
        6 => 1.0,
    ];

    protected $fillable = [
        'type',
        'level',
        'percentage',
    ];

    public static function activationRates(): array
    {
        $configured = self::where('type', 'ACTIVATION')->orderBy('level')->pluck('percentage', 'level')->all();

        return $configured ?: self::DEFAULT_ACTIVATION_RATES;
    }

    public static function misRates(): array
    {
        $rates = self::where('type', 'MIS')->whereIn('level', self::MIS_LEVELS)
            ->orderBy('level')->pluck('percentage', 'level')->all();

        if (count($rates) !== count(self::MIS_LEVELS)) {
            throw new RuntimeException('All six MIS referral rates must be configured.');
        }

        return $rates;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReferralSetting extends Model
{
    use HasFactory;

    public const TYPES = ['ACTIVATION', 'LOAN', 'FD', 'RD'];

    protected $fillable = [
        'type',
        'level',
        'percentage',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LoanType extends Model
{
    use HasFactory;

    public const REQUIRED_ACTIVE_DIRECTS = 5;

    protected $fillable = [
        'name',
        'level',
        'loan_amount',
        'emi_amount',
        'total_emis',
        'payable_amount',
        'required_team_users',
        'status',
    ];

    protected $casts = [
        'level' => 'integer',
        'required_team_users' => 'integer',
    ];

    public function getRequiredDirectUsersAttribute(): int
    {
        return self::REQUIRED_ACTIVE_DIRECTS;
    }

    public function meetsReferralRequirements(int $activeDirects, int $activeTeam): bool
    {
        return $activeDirects >= $this->required_direct_users
            && ($this->level === 1 || ($this->required_team_users !== null && $activeTeam >= $this->required_team_users));
    }
}

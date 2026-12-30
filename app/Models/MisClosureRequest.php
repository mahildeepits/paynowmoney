<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MisClosureRequest extends Model
{
    protected $fillable = ['unpaid_payout_date', 'status', 'admin_remarks', 'reviewed_by', 'reviewed_at'];

    protected $hidden = ['reviewed_by'];

    protected $casts = ['unpaid_payout_date' => 'date:Y-m-d', 'reviewed_at' => 'datetime'];
}

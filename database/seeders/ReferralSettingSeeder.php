<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ReferralSetting;

class ReferralSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $activationSettings = [
            1 => 12.00,
            2 => 4.00,
            3 => 3.00,
            4 => 2.00,
            5 => 2.00,
            6 => 1.00,
        ];

        foreach ($activationSettings as $level => $percentage) {
            ReferralSetting::updateOrCreate(
                ['type' => 'ACTIVATION', 'level' => $level],
                ['percentage' => $percentage]
            );
        }

        $loanSettings = [
            1 => 10.00,
            2 => 5.00,
            3 => 4.00,
            4 => 3.00,
            5 => 2.00,
            6 => 1.00,
        ];

        foreach ($loanSettings as $level => $percentage) {
            ReferralSetting::updateOrCreate(
                ['type' => 'LOAN', 'level' => $level],
                ['percentage' => $percentage]
            );
        }
    }
}

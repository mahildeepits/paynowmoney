<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $active = DB::table('mis_referral_schedules')->where('effective_on', '<=', today()->toDateString())
                ->latest('effective_on')->lockForUpdate()->first();

            if ($active) {
                $rates = json_decode($active->percentages, true, 512, JSON_THROW_ON_ERROR);
                $now = now();
                $settings = [];
                foreach (range(1, 6) as $level) {
                    $rate = $rates[$level] ?? null;
                    if (!is_numeric($rate) || $rate < 0 || $rate > 100) {
                        throw new RuntimeException("Invalid rate for MIS referral level {$level}.");
                    }

                    $settings[] = [
                        'type' => 'MIS', 'level' => $level, 'percentage' => $rate,
                        'created_at' => $now, 'updated_at' => $now,
                    ];
                }

                DB::table('referral_settings')->upsert($settings, ['type', 'level'], ['percentage', 'updated_at']);
            }

            DB::table('mis_referral_schedules')->delete();
        }, 3);
    }

    public function down(): void
    {
        $rates = DB::table('referral_settings')->where('type', 'MIS')->whereBetween('level', [1, 6])
            ->orderBy('level')->pluck('percentage', 'level')->all();

        DB::table('mis_referral_schedules')->updateOrInsert(['effective_on' => '1970-01-01'], [
            'percentages' => json_encode($rates, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};

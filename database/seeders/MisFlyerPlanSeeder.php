<?php

namespace Database\Seeders;

use App\Models\MisPlan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MisFlyerPlanSeeder extends Seeder
{
    public function run(): void
    {
        $deposits = array_merge(
            [25000, 50000, 100000, 150000, 200000, 250000, 300000, 350000, 400000, 450000],
            range(500000, 10000000, 500000),
        );

        DB::transaction(function () use ($deposits) {
            foreach ($deposits as $deposit) {
                $plan = MisPlan::orderByDesc('is_active')->orderBy('id')->lockForUpdate()->firstOrNew([
                    'deposit_amount' => $deposit,
                    'duration_months' => 1,
                    'monthly_rate' => '1.25',
                ], ['name' => 'MIS ₹' . number_format($deposit)]);

                if ($plan->is_active) {
                    continue;
                }

                $plan->is_active = true;
                if ($plan->exists) {
                    $plan->revision++;
                }
                $plan->saveOrFail();
            }
        }, 3);

        $this->command?->info('All 30 MIS flyer tiers are active at 1.25% for one month.');
    }
}

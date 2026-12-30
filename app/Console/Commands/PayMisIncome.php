<?php

namespace App\Console\Commands;

use App\Models\MisApplication;
use App\Models\ReferralSetting;
use App\Services\MisClosureService;
use App\Services\MisPayoutService;
use Illuminate\Console\Command;
use Throwable;

class PayMisIncome extends Command
{
    protected $signature = 'mis:pay-income';

    protected $description = 'Credit due MIS monthly income and sponsor commissions';

    public function handle(MisPayoutService $payouts, MisClosureService $closures): int
    {
        $today = today()->toImmutable();
        $rates = ReferralSetting::misRates();
        $paid = 0;
        $queued = 0;
        $failed = 0;

        $applications = MisApplication::where('status', 'active')
            ->where('next_payout_date', '<=', $today->toDateString());

        foreach ($applications->select('id')->lazyById() as $application) {
            try {
                while ($payouts->payNextDue($application->id, $today, $rates)) {
                    $paid++;
                }
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
                $this->error("MIS application #{$application->id} has a payout pending retry.");
            }
        }

        $this->info("MIS payout periods credited: {$paid}.");

        $matured = MisApplication::where('status', 'active')->whereNull('next_payout_date')
            ->where('maturity_date', '<=', $today->toDateString());

        foreach ($matured->select('id')->lazyById() as $application) {
            try {
                $queued += (int) $closures->queueMaturity($application->id, $today);
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
                $this->error("MIS application #{$application->id} has a maturity repayment pending retry.");
            }
        }

        $this->info("MIS maturity repayments queued: {$queued}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

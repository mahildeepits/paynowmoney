<?php

namespace App\Services;

use App\Helpers\RewardHelper;
use App\Models\MisApplication;
use App\Models\MisPayout;
use App\Models\MisReferralSchedule;
use App\Models\ReferralSetting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MisPayoutService
{
    public function payNextDue(int $applicationId, CarbonInterface $through): bool
    {
        return DB::transaction(function () use ($applicationId, $through) {
            $application = MisApplication::lockForUpdate()->findOrFail($applicationId);
            $dueDate = $application->next_payout_date;
            if ($application->status !== 'active' || !$dueDate || $dueDate->toDateString() > $through->toDateString()) {
                return false;
            }

            $period = (int) $application->payouts()->max('period') + 1;
            if ($period > $application->duration_months || !$application->start_date || $application->monthly_income < 1) {
                throw new RuntimeException('The MIS application has an invalid payout schedule.');
            }

            $member = $application->user;
            if (!$member?->member_id) {
                throw new RuntimeException('The MIS member has no wallet ID.');
            }

            $payout = $application->payouts()->create([
                'period' => $period,
                'due_date' => $dueDate->toDateString(),
                'member_income' => $application->monthly_income,
            ]);
            $reference = "MIS-{$application->id}-{$period}";
            $walletCredit = RewardHelper::addWalletIncome($member, $payout->member_income, 'mis_monthly', $reference);
            $payout->credits()->create([
                'level' => 0,
                'recipient_id' => $member->id,
                'amount' => $payout->member_income,
                'status' => 'credited',
                'wallet_transaction_id' => $walletCredit->id,
            ]);

            $this->paySponsors($payout, $member, MisReferralSchedule::ratesFor($dueDate), $reference);

            $application->update([
                'next_payout_date' => $period < $application->duration_months
                    ? $application->start_date->addMonthsNoOverflow($period + 1)->toDateString()
                    : null,
            ]);

            return true;
        }, 3);
    }

    private function paySponsors(MisPayout $payout, User $member, array $rates, string $reference): void
    {
        $visited = [$member->id => true];
        $sponsorId = $member->sponsor_id;
        $missingStatus = 'no_sponsor';

        foreach (ReferralSetting::MIS_LEVELS as $level) {
            $sponsor = $sponsorId ? User::where('member_id', $sponsorId)->first() : null;
            if ($sponsor && isset($visited[$sponsor->id])) {
                $sponsor = null;
                $missingStatus = 'invalid_chain';
            }
            if ($sponsor) {
                $visited[$sponsor->id] = true;
            }
            $sponsorId = $sponsor?->sponsor_id;

            $rate = $rates[$level];
            $scaledRate = (int) round($rate * 100);
            $commission = intdiv($payout->member_income * $scaledRate, 10_000);
            $status = match (true) {
                !$sponsor => $missingStatus,
                $scaledRate === 0 => 'disabled',
                (int) $sponsor->is_paid !== 1 => 'inactive',
                $commission === 0 => 'rounds_to_zero',
                default => 'credited',
            };
            $walletCredit = $status === 'credited'
                ? RewardHelper::addWalletIncome($sponsor, $commission, "mis_level_{$level}", $reference)
                : null;

            $payout->credits()->create([
                'level' => $level,
                'recipient_id' => $sponsor?->id,
                'percentage' => $rate,
                'amount' => $walletCredit ? $commission : 0,
                'status' => $status,
                'wallet_transaction_id' => $walletCredit?->id,
            ]);
        }
    }
}

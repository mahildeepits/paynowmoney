<?php

namespace App\Services;

use App\Models\MisApplication;
use App\Models\MisClosureRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MisClosureService
{
    public function request(int $applicationId, int $memberId, string $expectedPayoutDate): MisClosureRequest
    {
        return DB::transaction(function () use ($applicationId, $memberId, $expectedPayoutDate) {
            $application = MisApplication::where('user_id', $memberId)->lockForUpdate()->findOrFail($applicationId);
            if (!$application->canRequestEarlyClosure(today())) {
                throw ValidationException::withMessages(['closure' => 'This deposit is no longer eligible for early closure.']);
            }

            if ($application->next_payout_date->toDateString() !== $expectedPayoutDate) {
                throw ValidationException::withMessages(['closure' => 'The payout status has changed. Refresh My MIS and review the request again.']);
            }

            $closure = $application->closureRequests()->create([
                'unpaid_payout_date' => $expectedPayoutDate,
                'status' => 'pending',
            ]);
            $application->update(['status' => 'closure_pending']);

            return $closure;
        }, 3);
    }

    public function review(int $applicationId, int $closureId, bool $approved, ?string $remarks, int $adminId): void
    {
        DB::transaction(function () use ($applicationId, $closureId, $approved, $remarks, $adminId) {
            $application = MisApplication::lockForUpdate()->findOrFail($applicationId);
            $closure = $application->closureRequests()->findOrFail($closureId);
            if ($application->status !== 'closure_pending' || $closure->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This closure request is no longer awaiting review.']);
            }

            if ($approved) {
                $this->queueRepayment($application, 'early_closure', $closure->id);
            } else {
                $application->update(['status' => 'active']);
            }

            $closure->update([
                'status' => $approved ? 'approved' : 'rejected',
                'admin_remarks' => $remarks,
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
            ]);
        }, 3);
    }

    public function queueMaturity(int $applicationId, CarbonInterface $today): bool
    {
        return DB::transaction(function () use ($applicationId, $today) {
            $application = MisApplication::lockForUpdate()->findOrFail($applicationId);
            if ($application->status !== 'active' || $application->next_payout_date !== null
                || !$application->maturity_date || $application->maturity_date->isAfter($today)
                || !$application->payouts()->where('period', $application->duration_months)->exists()) {
                return false;
            }

            $this->queueRepayment($application, 'maturity');

            return true;
        }, 3);
    }

    public function recordRepayment(int $applicationId, string $method, string $reference, int $adminId): void
    {
        try {
            DB::transaction(function () use ($applicationId, $method, $reference, $adminId) {
                $application = MisApplication::lockForUpdate()->findOrFail($applicationId);
                $repayment = $application->principalRepayment;
                if ($application->status !== 'repayment_pending' || !$repayment || $repayment->paid_at) {
                    throw ValidationException::withMessages(['transfer_reference' => 'This deposit has no principal repayment awaiting confirmation.']);
                }

                $repayment->update([
                    'transfer_method' => $method,
                    'transfer_reference' => strtoupper($reference),
                    'recorded_by' => $adminId,
                    'paid_at' => now(),
                ]);
                $application->update(['status' => 'closed']);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['transfer_reference' => 'This transfer reference was already recorded for an MIS repayment.']);
        }
    }

    private function queueRepayment(MisApplication $application, string $reason, ?int $closureId = null): void
    {
        $application->principalRepayment()->create([
            'mis_closure_request_id' => $closureId,
            'reason' => $reason,
            'amount' => $application->deposit_amount,
        ]);
        $application->update(['status' => 'repayment_pending', 'next_payout_date' => null]);
    }
}

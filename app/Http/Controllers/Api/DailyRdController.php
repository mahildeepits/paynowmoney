<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyRdEnrollment;
use App\Models\DailyRdPlan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class DailyRdController extends Controller
{
    public function plans(Request $request)
    {
        $plans = DailyRdPlan::where('is_active', true)->orderBy('duration_months')->orderBy('id')
            ->get()->map(fn (DailyRdPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'revision' => $plan->revision,
                'duration_months' => $plan->duration_months,
                'installment_count' => $plan->installmentCount(),
                'options' => $plan->options(),
            ]);

        return response()->json([
            'data' => $plans,
            'eligibility_message' => $this->eligibilityMessage($request->user()),
        ]);
    }

    public function enroll(Request $request)
    {
        $data = $request->validate([
            'plan_id' => 'required|integer',
            'revision' => 'required|integer|min:1',
            'daily_amount' => 'required|integer|min:1',
        ]);

        $enrollment = DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $message = $this->eligibilityMessage($user);
            abort_if($message !== null, 403, $message ?? '');

            $plan = DailyRdPlan::lockForUpdate()->find($data['plan_id']);
            if (!$plan || !$plan->is_active || $plan->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['plan_id' => 'This plan has changed or is unavailable. Refresh the plans and try again.']);
            }

            $option = collect($plan->options())->firstWhere('daily_amount', (int) $data['daily_amount']);
            if (!$option) {
                throw ValidationException::withMessages(['daily_amount' => 'Choose a daily amount offered by this plan.']);
            }

            $existing = DailyRdEnrollment::where('user_id', $user->id)
                ->where('daily_rd_plan_id', $plan->id)
                ->where('daily_amount', $option['daily_amount'])
                ->whereIn('status', ['pending_approval', 'active'])
                ->first();

            if ($existing) {
                throw ValidationException::withMessages(['plan_id' => 'You already have a pending or active Daily RD for this plan and amount.']);
            }

            return DailyRdEnrollment::create($option + [
                'daily_rd_plan_id' => $plan->id,
                'user_id' => $user->id,
                'plan_name' => $plan->name,
                'duration_months' => $plan->duration_months,
                'installment_count' => $plan->installmentCount(),
                'status' => 'pending_approval',
            ]);
        }, 3);

        return response()->json(['data' => $enrollment, 'message' => 'Daily RD request submitted.'], 201);
    }

    public function index(Request $request)
    {
        return DailyRdEnrollment::where('user_id', $request->user()->id)->latest('id')->paginate(20);
    }

    public function show(Request $request, int $enrollment)
    {
        $deposit = $this->enrollmentQuery($request)->findOrFail($enrollment);
        $next = $deposit->status === 'active' ? $deposit->nextOpenInstallment() : null;

        return response()->json([
            'data' => $deposit,
            'next_installment' => $next?->load('latestPayment'),
            'can_pay' => $next && $next->due_date <= today()->toDateString(),
            'installments' => $deposit->installments()->with('latestPayment')->orderBy('installment_number')->paginate(30),
        ]);
    }

    public function pay(Request $request, int $enrollment, int $installment)
    {
        $this->enrollmentQuery($request)->findOrFail($enrollment);
        abort_if($request->user()->is_blocked, 403, 'Your account is blocked.');
        $data = $request->validate([
            'payment_method' => 'required|in:UPI,Bank Transfer',
            'transaction_reference' => 'nullable|string|max:100',
            'payment_screenshot' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $path = $request->file('payment_screenshot')->store('daily-rd-proofs', 'local');
        abort_unless($path, 500, 'Payment proof could not be saved. Please try again.');

        try {
            DB::transaction(function () use ($request, $enrollment, $installment, $data, $path) {
                $deposit = $this->enrollmentQuery($request)->lockForUpdate()->findOrFail($enrollment);
                $next = $deposit->status === 'active' ? $deposit->nextOpenInstallment() : null;
                if (!$next || $next->id !== $installment || $next->due_date > today()->toDateString()) {
                    throw ValidationException::withMessages(['installment' => 'Only the next due installment can be submitted. Refresh the deposit and try again.']);
                }

                $next->payments()->create([
                    'payment_method' => $data['payment_method'],
                    'transaction_reference' => $data['transaction_reference'] ?? null,
                    'proof_path' => $path,
                    'status' => 'pending_approval',
                ]);
                $next->update(['status' => 'pending_approval']);
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json(['message' => 'Payment submitted for admin review.'], 201);
    }

    private function enrollmentQuery(Request $request)
    {
        return DailyRdEnrollment::where('user_id', $request->user()->id);
    }

    private function eligibilityMessage(User $user): ?string
    {
        if ($user->is_blocked || $user->is_paid != 1) {
            return 'An active, unblocked account is required to apply for Daily RD.';
        }

        return $user->isKycApproved() ? null : 'Complete your KYC and wait for approval before applying.';
    }
}

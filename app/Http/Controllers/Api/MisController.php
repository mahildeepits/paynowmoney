<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MisApplication;
use App\Models\MisPlan;
use App\Models\User;
use App\Services\MisClosureService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class MisController extends Controller
{
    public function plans(Request $request)
    {
        $plans = MisPlan::where('is_active', true)->orderBy('deposit_amount')->orderBy('id')->get();

        return response()->json([
            'data' => $plans->map(fn (MisPlan $plan) => [
                'id' => $plan->id,
                'revision' => $plan->revision,
                'name' => $plan->name,
                'deposit_amount' => $plan->deposit_amount,
                'monthly_rate' => $plan->monthly_rate,
                'monthly_income' => $plan->monthlyIncome(),
                'duration_months' => $plan->duration_months,
            ]),
            'eligibility_message' => $this->eligibilityMessage($request->user()),
        ]);
    }

    public function index(Request $request)
    {
        $today = today();

        return MisApplication::where('user_id', $request->user()->id)->with(['latestClosure', 'principalRepayment'])
            ->latest('id')->paginate(20)->through(function (MisApplication $application) use ($today) {
                return $application->setAttribute('can_request_closure', $application->canRequestEarlyClosure($today));
            });
    }

    public function requestClosure(Request $request, int $application, MisClosureService $closures)
    {
        $data = $request->validate(['next_payout_date' => 'required|date_format:Y-m-d']);
        $closure = $closures->request($application, $request->user()->id, $data['next_payout_date']);

        return response()->json(['data' => $closure, 'message' => 'Early closure request submitted for review.'], 201);
    }

    public function payouts(Request $request, int $application)
    {
        $deposit = MisApplication::where('user_id', $request->user()->id)->findOrFail($application);

        return response()->json([
            'plan_name' => $deposit->plan_name,
            'payouts' => $deposit->payouts()->latest('period')->paginate(20),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'plan_id' => 'required|integer|min:1',
            'revision' => 'required|integer|min:1',
            'payment_method' => 'required|in:UPI,Bank Transfer',
            'payment_reference' => 'required|string|max:100',
            'payment_screenshot' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $message = $this->eligibilityMessage($request->user());
        abort_if($message !== null, 403, $message ?? '');

        $disk = Storage::disk('local');
        $path = $request->file('payment_screenshot')->store('mis-proofs', 'local');
        abort_unless($path, 500, 'Payment proof could not be saved. Please try again.');

        try {
            $application = DB::transaction(function () use ($request, $data, $path) {
                $user = User::lockForUpdate()->findOrFail($request->user()->id);
                $message = $this->eligibilityMessage($user);
                abort_if($message !== null, 403, $message ?? '');

                $plan = MisPlan::lockForUpdate()->find($data['plan_id']);
                if (!$plan || !$plan->is_active || $plan->revision !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['plan_id' => 'This plan has changed or is unavailable. Review the current plans before submitting.']);
                }

                return MisApplication::create([
                    'mis_plan_id' => $plan->id,
                    'user_id' => $user->id,
                    'plan_name' => $plan->name,
                    'deposit_amount' => $plan->deposit_amount,
                    'monthly_rate' => $plan->monthly_rate,
                    'monthly_income' => $plan->monthlyIncome(),
                    'duration_months' => $plan->duration_months,
                    'payment_method' => $data['payment_method'],
                    'payment_reference' => $data['payment_reference'],
                    'payment_reference_claim' => strtoupper($data['payment_reference']),
                    'proof_path' => $path,
                    'status' => 'pending_approval',
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $disk->delete($path);
            throw ValidationException::withMessages(['payment_reference' => 'This payment reference has already been used for an MIS application.']);
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        return response()->json(['data' => $application, 'message' => 'MIS application submitted for review.'], 201);
    }

    private function eligibilityMessage(User $user): ?string
    {
        if ($user->is_blocked || $user->is_paid != 1) {
            return 'An active, unblocked account is required to apply for MIS.';
        }

        return $user->isKycApproved() ? null : 'Complete your KYC and wait for approval before applying.';
    }
}

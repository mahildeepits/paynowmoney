<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MisApplication;
use App\Models\MisPrincipalRepayment;
use App\Services\MisClosureService;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MisApplicationController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending_approval');
        $applications = MisApplication::with('user')
            ->when(in_array($status, array_keys(MisApplication::STATUSES), true), fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.mis_applications.index', compact('applications', 'status'));
    }

    public function show(MisApplication $application, WithdrawalService $withdrawals)
    {
        $application->load(['user', 'latestClosure', 'principalRepayment']);
        $awaitingRepayment = $application->status === 'repayment_pending';

        return response()->view('admin.mis_applications.show', [
            'application' => $application,
            'payouts' => $application->payouts()->with('credits.recipient')->latest('period')->paginate(12),
            'bank' => $awaitingRepayment ? $withdrawals->bank($application->user) : null,
            'upi' => $awaitingRepayment ? $application->user->withdrawal_upi_id : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function proof(MisApplication $application)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($application->proof_path), 404);

        return $disk->response($application->proof_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, MisApplication $application)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'admin_remarks' => 'required_if:decision,reject|nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $application, $data) {
            $current = MisApplication::lockForUpdate()->findOrFail($application->id);
            if ($current->status !== 'pending_approval') {
                throw ValidationException::withMessages(['decision' => 'This application has already been reviewed.']);
            }

            $approved = $data['decision'] === 'approve';
            $reviewedAt = now()->toImmutable();
            $firstPayout = $approved ? $reviewedAt->addMonthNoOverflow()->toDateString() : null;
            $current->update([
                'status' => $approved ? 'active' : 'rejected',
                'payment_reference_claim' => $approved ? $current->payment_reference_claim : null,
                'admin_remarks' => $data['admin_remarks'] ?? null,
                'reviewed_by' => $request->user('admin')->id,
                'reviewed_at' => $reviewedAt,
                'start_date' => $approved ? $reviewedAt->toDateString() : null,
                'first_payout_date' => $firstPayout,
                'next_payout_date' => $firstPayout,
                'maturity_date' => $approved ? $reviewedAt->addMonthsNoOverflow($current->duration_months)->toDateString() : null,
            ]);
        }, 3);

        return redirect()->route('admin.mis_applications.show', $application)
            ->with('success', 'Success|MIS application reviewed.');
    }

    public function reviewClosure(Request $request, MisApplication $application, int $closure, MisClosureService $closures)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'closure_remarks' => 'required_if:decision,reject|nullable|string|max:1000',
        ]);

        $closures->review($application->id, $closure, $data['decision'] === 'approve',
            $data['closure_remarks'] ?? null, $request->user('admin')->id);

        return redirect()->route('admin.mis_applications.show', $application)
            ->with('success', 'Success|MIS closure request reviewed.');
    }

    public function recordRepayment(Request $request, MisApplication $application, MisClosureService $closures)
    {
        $data = $request->validate([
            'transfer_method' => ['required', Rule::in(array_keys(MisPrincipalRepayment::METHODS))],
            'transfer_reference' => 'required|string|max:100',
        ]);

        $closures->recordRepayment($application->id, $data['transfer_method'], $data['transfer_reference'], $request->user('admin')->id);

        return redirect()->route('admin.mis_applications.show', $application)
            ->with('success', 'Success|Principal repayment recorded and MIS deposit closed.');
    }
}

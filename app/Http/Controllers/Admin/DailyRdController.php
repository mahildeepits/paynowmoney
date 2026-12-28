<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\RewardHelper;
use App\Http\Controllers\Controller;
use App\Models\DailyRdEnrollment;
use App\Models\DailyRdInstallment;
use App\Models\DailyRdPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DailyRdController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'pending_approval');
        $enrollments = DailyRdEnrollment::with('user')
            ->when(in_array($status, ['pending_approval', 'active', 'completed', 'rejected'], true),
                fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.daily_rd.enrollments', compact('enrollments', 'status'));
    }

    public function show(DailyRdEnrollment $enrollment)
    {
        $enrollment->load('user');
        $installments = $enrollment->installments()->with('payments')
            ->orderBy('installment_number')->paginate(30);

        return view('admin.daily_rd.enrollment', compact('enrollment', 'installments'));
    }

    public function review(Request $request, DailyRdEnrollment $enrollment)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'admin_remarks' => 'required_if:decision,reject|nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $enrollment, $data) {
            $current = DailyRdEnrollment::lockForUpdate()->findOrFail($enrollment->id);
            if ($current->status !== 'pending_approval') {
                throw ValidationException::withMessages(['decision' => 'This request has already been reviewed.']);
            }

            $approved = $data['decision'] === 'approve';
            $reviewedAt = now();
            $start = $reviewedAt->toImmutable()->startOfDay();
            $current->update([
                'status' => $approved ? 'active' : 'rejected',
                'start_date' => $approved ? $start->toDateString() : null,
                'maturity_date' => $approved ? $start->addMonthsNoOverflow($current->duration_months)->toDateString() : null,
                'admin_remarks' => $data['admin_remarks'] ?? null,
                'reviewed_by' => $request->user('admin')->id,
                'reviewed_at' => $reviewedAt,
            ]);

            if ($approved) {
                $rows = [];
                for ($number = 1; $number <= $current->installment_count; $number++) {
                    $rows[] = [
                        'daily_rd_enrollment_id' => $current->id,
                        'installment_number' => $number,
                        'due_date' => $start->addDays($number - 1)->toDateString(),
                        'status' => 'pending',
                        'created_at' => $reviewedAt,
                        'updated_at' => $reviewedAt,
                    ];
                }

                foreach (array_chunk($rows, 100) as $batch) {
                    DailyRdInstallment::insert($batch);
                }
            }
        }, 3);

        return back()->with('success', 'Daily RD request reviewed.');
    }

    public function payments(Request $request)
    {
        $status = $request->input('status', 'pending_approval');
        $payments = DailyRdPayment::with('installment.enrollment.user')
            ->when(in_array($status, ['pending_approval', 'approved', 'rejected'], true),
                fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.daily_rd.payments', compact('payments', 'status'));
    }

    public function proof(DailyRdPayment $payment)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($payment->proof_path), 404);

        return $disk->response($payment->proof_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reviewPayment(Request $request, DailyRdPayment $payment)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'admin_remarks' => 'required_if:decision,reject|nullable|string|max:1000',
        ]);

        $enrollmentId = $payment->installment->daily_rd_enrollment_id;
        DB::transaction(function () use ($request, $payment, $data, $enrollmentId) {
            $enrollment = DailyRdEnrollment::lockForUpdate()->findOrFail($enrollmentId);
            $installment = $enrollment->installments()->lockForUpdate()->findOrFail($payment->daily_rd_installment_id);
            $current = $installment->payments()->lockForUpdate()->findOrFail($payment->id);

            if ($enrollment->status !== 'active' || $current->status !== 'pending_approval'
                || $installment->status !== 'pending_approval') {
                throw ValidationException::withMessages(['decision' => 'This payment is no longer awaiting review.']);
            }

            $approved = $data['decision'] === 'approve';
            $current->update([
                'status' => $approved ? 'approved' : 'rejected',
                'admin_remarks' => $data['admin_remarks'] ?? null,
                'reviewed_by' => $request->user('admin')->id,
                'reviewed_at' => now(),
            ]);
            $installment->update(['status' => $approved ? 'paid' : 'rejected']);

            if ($approved) {
                $enrollment->approved_count++;
                if ($enrollment->approved_count === $enrollment->installment_count) {
                    $enrollment->status = 'completed';
                }
                $enrollment->save();

                RewardHelper::distributeInvestmentLevelIncome($enrollment->user_id, $enrollment->daily_amount, 'RD');
            }
        }, 3);

        return back()->with('success', 'Daily RD payment reviewed.');
    }
}

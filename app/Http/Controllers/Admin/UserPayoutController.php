<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\Admin\AllUsersPayoutsDataTable;
use App\Models\UserPayout;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\DataTables\UserPayoutsDataTable;
use App\Services\WithdrawalService;

class UserPayoutController extends Controller
{
    public function index(UserPayoutsDataTable $dataTable){
        $type = request()->get('type') ?? null;
        $user_id = authUser('member')->id ?? null;
        return $dataTable->with(['type' => $type,'user_id' => $user_id])->render('user-payouts.index',compact('type'));
    }
    public function payoutRequest($id){
        $payout = UserPayout::where('user_id', authUser('member')->id)->where('income_type', '!=', 'withdrawal')->findOrFail(decrypt($id));
        try {
            if($payout->update(['is_requested' => now()])){
                return back()->with('success','Success|Request is generated successfully');
            }
        } catch (\Throwable $th) {
            return back()->with('error','Error|'.$th->getMessage());
        }
    }
    public function allPayouts(AllUsersPayoutsDataTable $dataTable){
        $type = 'income';
        return $dataTable->with(['type' => $type])->render('admin.user-payouts.index',compact('type'));
    }
    public function requestedPayouts(Request $request)
    {
        $status = $request->query('status', 'pending');
        $payouts = UserPayout::with('user.bank_details')->where('income_type', 'withdrawal')
            ->when(in_array($status, ['pending', 'paid', 'rejected'], true), fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.user-payouts.withdrawals', compact('payouts', 'status'));
    }

    public function resolveWithdrawal(Request $request, UserPayout $payout, WithdrawalService $withdrawals)
    {
        abort_unless($payout->income_type === 'withdrawal', 404);
        if (is_string($request->input('reference'))) {
            $request->merge(['reference' => strtoupper(trim($request->input('reference')))]);
        }
        $data = $request->validate([
            'decision' => 'required|in:paid,rejected',
            'reference' => 'exclude_unless:decision,paid|required|string|max:100|unique:user_payouts,transaction_id',
            'reason' => 'exclude_unless:decision,rejected|required|string|max:500',
        ]);

        try {
            $withdrawals->resolve($payout, $data['reference'] ?? null, $data['reason'] ?? null);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            return back()->withErrors(['reference' => 'This bank reference is already assigned to a withdrawal.']);
        }

        return back()->with('success', 'Success|Withdrawal ' . $data['decision'] . '.');
    }

    public function payPayoutsView($id)
    {
        $payout = UserPayout::where('income_type', '!=', 'withdrawal')->findOrFail(decrypt($id));
        $html = view('admin.user-payouts.transaction', compact('id', 'payout'))->render();
        return ['status' => true, 'message' => 'Working', 'html' => $html, 'code' => 200];
    }

    public function payPayouts(Request $request, $id)
    {
        $request->validate(['transaction_id' => 'required|unique:user_payouts,transaction_id']);
        $payout = UserPayout::where('income_type', '!=', 'withdrawal')->findOrFail(decrypt($id));
        $payout->update([
            'transaction_id' => $request->transaction_id,
            'is_paid' => now(),
            'status' => 'paid',
        ]);

        return ['status' => true, 'message' => 'User is paid', 'modal' => true, 'code' => 200];
    }

    public function rejectPayout($id)
    {
        $payout = UserPayout::where('income_type', '!=', 'withdrawal')->findOrFail(decrypt($id));
        $payout->update(['status' => 'rejected', 'is_requested' => null]);
        return back()->with('success', 'Success|Payout request rejected successfully');
    }
}

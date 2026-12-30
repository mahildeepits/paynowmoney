<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TransactionsService
{
    public function addTransaction(Request $request)
    {
        $data = $request->validate([
            'amount' => 'required|integer|min:' . WithdrawalService::MINIMUM . '|max:' . WithdrawalService::MAXIMUM,
            'withdrawal_pin' => 'required|digits:4',
            'quote' => $request->is('api/*') ? 'required|string' : 'nullable|string',
        ]);
        $user = $request->user() ?? authUser();
        $receipt = app(WithdrawalService::class)->submit(
            $user, (int) $data['amount'], $data['withdrawal_pin'], $data['quote'] ?? null
        );

        return response()->json([
            'status' => true, 'message' => 'Withdrawal request submitted successfully',
            'refresh' => true, 'code' => 200, 'data' => $receipt,
        ]);
    }

    public function setTransactionPin(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'wallet_pin' => 'required|digits:4',
            'confirm_pin' => 'required|same:wallet_pin',
        ]);
        $user = $request->user() ?? authUser();
        if (!Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Incorrect login password.']);
        }
        $user->update(['wallet_pin' => Hash::make($data['wallet_pin'])]);

        return response()->json([
            'status' => true, 'message' => 'Withdrawal PIN saved', 'refresh' => true, 'code' => 200,
        ]);
    }
}

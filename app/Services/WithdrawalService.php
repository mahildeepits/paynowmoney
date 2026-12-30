<?php

namespace App\Services;

use App\Models\AdminCharge;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayout;
use App\Models\WalletTransaction;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WithdrawalService
{
    public const MINIMUM = 1000;
    public const MAXIMUM = 999999;
    public const SETTINGS_KEY = 'withdrawal_rates';

    public function rates(): array
    {
        $saved = Setting::where('key', self::SETTINGS_KEY)->latest('id')->value('value');

        return $saved ? json_decode($saved, true) : [
            'admin' => (float) (AdminCharge::first()?->admin_charges ?? 5),
            'tds' => 0,
        ];
    }

    public function bank(User $user): ?array
    {
        $bank = $user->bank_details()->first();
        if (!$bank || !$bank->account_number || !$bank->ifsc_code) {
            return null;
        }

        return $bank->only(['bank_name', 'account_holder_name', 'account_number', 'ifsc_code']);
    }

    private function maskedBank(?array $bank): ?array
    {
        return $bank ? [
            'name' => $bank['bank_name'],
            'last_four' => substr($bank['account_number'], -4),
            'ifsc' => $bank['ifsc_code'],
        ] : null;
    }

    private function maskedUpi(?string $upi): ?string
    {
        if ($upi === null) {
            return null;
        }

        [$address, $provider] = explode('@', $upi, 2);
        return (strlen($address) > 2 ? substr($address, 0, 2) : '') . '•••@' . $provider;
    }

    public function available(User $user, $balance = null): int
    {
        $balance ??= $user->walletIncomesByKey('totalIncome');
        $locked = $user->created_at->diffInDays(now()) < 90 ? max(0, $user->reward_income_credit) : 0;

        return (int) max(0, $balance - $locked);
    }

    public function walletDetails(User $user, $balance): array
    {
        return [
            'minimum' => self::MINIMUM,
            'maximum' => self::MAXIMUM,
            'withdrawable_balance' => $this->available($user, $balance),
            'has_pin' => (bool) $user->wallet_pin,
            'bank' => $this->maskedBank($this->bank($user)),
            'upi' => $this->maskedUpi($user->withdrawal_upi_id),
            'history' => UserPayout::where('user_id', $user->id)->where('income_type', 'withdrawal')
                ->latest('id')->get()->map(fn (UserPayout $payout) => $this->receipt($payout)),
        ];
    }

    private function receipt(UserPayout $payout): array
    {
        return $payout->only([
            'id', 'amount', 'admin_charges', 'tds', 'net_amount', 'withdrawal_admin_rate',
            'withdrawal_tds_rate', 'status', 'transaction_id', 'rejection_reason', 'created_at',
        ]) + [
            'method' => $payout->withdrawal_upi_id !== null ? 'upi' : 'bank',
            'upi' => $this->maskedUpi($payout->withdrawal_upi_id),
        ];
    }

    private function breakdown(int $amount): array
    {
        $rates = $this->rates();
        $admin = (int) round($amount * $rates['admin'] / 100);
        $tds = (int) round($amount * $rates['tds'] / 100);
        $net = $amount - $admin - $tds;
        if ($admin < 0 || $tds < 0 || $net <= 0) {
            $this->fail('The configured charges leave no payable amount.');
        }

        return [
            'amount' => $amount,
            'admin_charges' => $admin,
            'tds' => $tds,
            'net_amount' => $net,
            'withdrawal_admin_rate' => $rates['admin'],
            'withdrawal_tds_rate' => $rates['tds'],
        ];
    }

    private function checkEligibility(User $user, int $amount): void
    {
        if (!$user->is_paid) {
            $this->fail('Activate your account before requesting a withdrawal.');
        }
        if (!$user->wallet_pin) {
            $this->fail('Set your withdrawal PIN first.');
        }
        if (Transaction::where('user_id', $user->id)->where('type', 'withdrawl')->where('status', 'pending')->exists()) {
            $this->fail('Your previous withdrawal request is still pending.');
        }
        if ($user->allChildMembers()->where('is_paid', 1)->count() < 5) {
            $this->fail('You need at least 5 active direct referrals to withdraw.');
        }
        if ($amount > $this->available($user)) {
            $this->fail('The amount exceeds your withdrawable balance.');
        }
    }

    private function destination(User $user, string $method): array
    {
        if ($method === 'upi') {
            $upi = $user->withdrawal_upi_id ?? $this->fail('Save a UPI ID before requesting a UPI withdrawal.');
            return ['bank' => null, 'upi_id' => $upi];
        }

        $bank = $this->bank($user) ?? $this->fail('Save a bank account before requesting a bank withdrawal.');
        return ['bank' => $bank, 'upi_id' => null];
    }

    public function quote(User $user, int $amount, string $method = 'bank'): array
    {
        $this->checkEligibility($user, $amount);
        $destination = $this->destination($user, $method);
        $breakdown = $this->breakdown($amount);
        $token = Crypt::encrypt([
            'user' => $user->id,
            'key' => (string) Str::uuid(),
            'expires' => now()->addMinutes(10)->timestamp,
            'breakdown' => $breakdown,
        ] + $destination);

        return $breakdown + [
            'method' => $method,
            'bank' => $this->maskedBank($destination['bank']),
            'upi' => $this->maskedUpi($destination['upi_id']),
            'quote' => $token,
        ];
    }

    public function submit(User $user, int $amount, string $pin, ?string $token): array
    {
        try {
            $quote = $token ? Crypt::decrypt($token) : null;
        } catch (DecryptException $exception) {
            $this->fail('Get a new withdrawal preview before submitting.');
        }
        if ($quote && ($quote['user'] !== $user->id || $quote['breakdown']['amount'] !== $amount)) {
            $this->fail('Get a new withdrawal preview before submitting.');
        }

        return DB::transaction(function () use ($user, $amount, $pin, $quote) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            if (!$user->wallet_pin || !Hash::check($pin, $user->wallet_pin)) {
                $this->fail('Check your withdrawal PIN and try again.');
            }

            if ($quote) {
                $existing = UserPayout::where('user_id', $user->id)
                    ->where('withdrawal_request_key', $quote['key'])->first();
                if ($existing) {
                    return $this->receipt($existing);
                }
            }

            $this->checkEligibility($user, $amount);
            $method = isset($quote['upi_id']) ? 'upi' : 'bank';
            $destination = $this->destination($user, $method);
            $breakdown = $this->breakdown($amount);
            if ($quote && ($quote['expires'] < now()->timestamp || $quote['bank'] !== $destination['bank']
                || ($quote['upi_id'] ?? null) !== $destination['upi_id'] || $quote['breakdown'] !== $breakdown)) {
                $this->fail('The withdrawal preview changed or expired. Review a new preview.');
            }

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'amount' => $amount,
                'transaction_fees' => $breakdown['admin_charges'],
                'net_amount' => $breakdown['net_amount'],
                'status' => 'pending',
                'type' => 'withdrawl',
            ]);
            $payout = UserPayout::create($breakdown + [
                'user_id' => $user->id,
                'income_type' => 'withdrawal',
                'status' => 'pending',
                'is_requested' => now(),
                'withdrawal_transaction_id' => $transaction->id,
                'withdrawal_request_key' => $quote['key'] ?? null,
                'withdrawal_bank' => $destination['bank'],
                'withdrawal_upi_id' => $destination['upi_id'],
            ]);
            WalletTransaction::create([
                'user_id' => $user->member_id,
                'keyword' => 'withdrawal',
                'tds' => $breakdown['tds'],
                'admin_charges' => $breakdown['admin_charges'],
                'net_amount' => $breakdown['net_amount'],
                'amount' => $amount,
                'status' => 0,
                'transaction_id' => $transaction->id,
            ]);

            return $this->receipt($payout);
        }, 3);
    }

    public function resolve(UserPayout $payout, ?string $reference, ?string $reason): void
    {
        DB::transaction(function () use ($payout, $reference, $reason) {
            $user = User::lockForUpdate()->findOrFail($payout->user_id);
            $payout = UserPayout::lockForUpdate()->where('income_type', 'withdrawal')->findOrFail($payout->id);
            if ($payout->status !== 'pending' || $payout->is_paid) {
                $this->fail('This withdrawal has already been processed.');
            }

            $transactions = Transaction::where('user_id', $user->id)->where('type', 'withdrawl')->where('status', 'pending');
            if ($payout->withdrawal_transaction_id) {
                $transactions->whereKey($payout->withdrawal_transaction_id);
            } else {
                $legacyPayouts = UserPayout::where('user_id', $user->id)->where('income_type', 'withdrawal')
                    ->where('status', 'pending')->where('amount', $payout->amount)
                    ->whereNull('withdrawal_transaction_id')->count();
                if ($legacyPayouts !== 1) {
                    $this->fail('Multiple legacy payouts could match this request. Reconcile them before processing.');
                }
                $transactions->where('amount', $payout->amount)
                    ->whereNotIn('id', UserPayout::whereNotNull('withdrawal_transaction_id')->select('withdrawal_transaction_id'));
            }
            $matches = $transactions->limit(2)->lockForUpdate()->get();
            $transaction = $matches->count() === 1 ? $matches->first() : null;
            $debits = $transaction ? WalletTransaction::where('user_id', $user->member_id)
                ->where('keyword', 'withdrawal')->where('status', 0)
                ->where('transaction_id', (string) $transaction->id)->limit(2)->lockForUpdate()->get() : collect();
            if ($debits->count() !== 1 || (int) $debits->first()->amount !== (int) $payout->amount) {
                $this->fail('The linked wallet debit could not be identified. Reconcile this request before processing.');
            }
            if ($reference !== null && $payout->withdrawal_upi_id === null && !($payout->withdrawal_bank ?? $this->bank($user))) {
                $this->fail('There is no payout destination on file for this withdrawal.');
            }

            $paid = $reference !== null;
            $payout->update([
                'status' => $paid ? 'paid' : 'rejected',
                'is_paid' => $paid ? now() : null,
                'transaction_id' => $reference,
                'withdrawal_bank_reference' => $reference,
                'rejection_reason' => $reason,
                'withdrawal_transaction_id' => $transaction->id,
            ]);
            $transaction->update(['status' => $paid ? 'success' : 'rejected', 'transaction_hash' => $reference]);
            // The balance excludes rejected debits, so releasing this row restores the full amount.
            $debits->first()->update(['status' => $paid ? 1 : 2]);
        }, 3);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['withdrawal' => $message]);
    }
}

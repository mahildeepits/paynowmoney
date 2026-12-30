<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\WalletTransaction;
use App\Models\UserWallet;
use App\Models\User;

class DashboardController extends Controller
{
    public function dashboardSummary(Request $request)
    {
        $user = $request->user();
        
        $activation_deposit = $this->getActivationDeposit($user);
        
        return response()->json([
            'status' => true,
            'message' => 'Dashboard Summary',
            'data' => [
                'user' => $user,
                'activation_deposit' => $activation_deposit,
                'total_balance' => $user->walletIncomesByKey('totalIncome'),
                'active_loan' => \App\Models\Emi::where('user_id', $user->id)->where('status', 'unpaid')->sum('amount'),
                'total_income' => $user->walletIncomesByKey('total'),
                'total_withdrawals' => $user->walletIncomesByKey('withdrawls'),
                'recent_transactions' => WalletTransaction::where('user_id', $user->member_id)
                                        ->orderBy('id', 'desc')
                                        ->take(5)
                                        ->get()
            ]
        ]);
    }

    public function transactions(Request $request)
    {
        $user = $request->user();
        $transactions = WalletTransaction::where('user_id', $user->member_id)->orderBy('id', 'desc')->get();
        return response()->json([
            'status' => true,
            'data' => $transactions
        ]);
    }

    public function wallet(Request $request, \App\Services\WithdrawalService $withdrawals)
    {
        $user = $request->user();
        
        $walletHistory = WalletTransaction::where('user_id', $user->member_id)
                            ->orderBy('id', 'desc')->get()
                            ->map(function ($item) {
                                return [
                                    'id' => 'wt_' . $item->id,
                                    'keyword' => $item->keyword,
                                    'slug' => $item->slug,
                                    'created_at' => $item->created_at,
                                    'amount' => $item->amount,
                                    'status' => $item->status,
                                ];
                            })->toArray();

        $paymentRequests = \App\Models\PaymentRequest::where('user_id', $user->member_id)
                            ->orderBy('id', 'desc')->get()
                            ->map(function ($pr) {
                                return [
                                    'id' => 'pr_' . $pr->id,
                                    'keyword' => 'payment_request_' . strtolower($pr->status),
                                    'slug' => 'Activation Deposit (' . ucfirst($pr->status) . ')',
                                    'created_at' => $pr->created_at,
                                    'amount' => $pr->amount,
                                ];
                            })->toArray();
                            
        $history = collect(array_merge($walletHistory, $paymentRequests))->sortByDesc('created_at')->values()->all();
        
        $locked_amount = $this->getActivationDeposit($user);
        $available_balance = $user->walletIncomesByKey('totalIncome');
        $total_balance = $available_balance + $locked_amount;

        return response()->json([
            'status' => true,
            'data' => [
                'total_balance' => $total_balance,
                'available_balance' => $available_balance,
                'locked_amount' => $locked_amount,
                'history' => $history,
                'withdrawal' => $withdrawals->walletDetails($user, $available_balance),
            ]
        ]);
    }

    public function team(Request $request)
    {
        $user = $request->user();

        // 1. Direct Members
        $directs = User::where('sponsor_id', $user->member_id)
            ->select('id', 'member_id', 'name', 'mobile', 'email', 'is_paid', 'created_at')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'member_id' => $item->member_id,
                    'name' => $item->name,
                    'mobile' => $item->mobile,
                    'email' => $item->email,
                    'is_paid' => (int) $item->is_paid,
                    'created_at' => $item->created_at ? $item->created_at->format('d M Y') : '',
                ];
            });

        // 2. Compute 6 Levels Breakdown & Totals
        $levels = [];
        $currentLevelMemberIds = [$user->member_id];
        $totalTeamCount = 0;
        $totalActiveCount = 0;
        $totalInactiveCount = 0;

        for ($level = 1; $level <= 6; $level++) {
            if (empty($currentLevelMemberIds)) {
                $levels[$level] = [
                    'level' => $level,
                    'total' => 0,
                    'active' => 0,
                    'inactive' => 0,
                ];
                continue;
            }

            $levelUsers = User::whereIn('sponsor_id', $currentLevelMemberIds)
                ->select('id', 'member_id', 'is_paid')
                ->get();

            $total = $levelUsers->count();
            $active = $levelUsers->where('is_paid', 1)->count();
            $inactive = $total - $active;

            $levels[$level] = [
                'level' => $level,
                'total' => $total,
                'active' => $active,
                'inactive' => $inactive,
            ];

            $totalTeamCount += $total;
            $totalActiveCount += $active;
            $totalInactiveCount += $inactive;

            $currentLevelMemberIds = $levelUsers->pluck('member_id')->toArray();
        }

        return response()->json([
            'status' => true,
            'data' => [
                'summary' => [
                    'total_team' => $totalTeamCount,
                    'total_direct' => $directs->count(),
                    'active_team' => $totalActiveCount,
                    'inactive_team' => $totalInactiveCount,
                ],
                'levels' => array_values($levels),
                'directs' => $directs,
            ]
        ]);
    }

    public function tree(Request $request)
    {
        $user = $request->user();
        $targetMemberId = $request->query('member_id', $user->member_id);

        $tree = $this->buildSponsorTree($targetMemberId, 2);

        if (!$tree && $targetMemberId !== $user->member_id) {
            $tree = $this->buildSponsorTree($user->member_id, 2);
        }

        return response()->json([
            'status' => true,
            'data' => $tree
        ]);
    }

    private function buildSponsorTree($memberId, $maxDepth = 2, $currentDepth = 0)
    {
        $user = User::where('member_id', $memberId)
            ->select('id', 'member_id', 'name', 'sponsor_id', 'parent_id', 'is_paid', 'created_at')
            ->first();

        if (!$user) return null;

        $children = [];
        $directsCount = User::where('sponsor_id', $user->member_id)->count();

        if ($currentDepth < $maxDepth) {
            $childUsers = User::where('sponsor_id', $user->member_id)
                ->select('id', 'member_id', 'name', 'sponsor_id', 'parent_id', 'is_paid', 'created_at')
                ->orderBy('id', 'asc')
                ->get();

            foreach ($childUsers as $child) {
                $childTree = $this->buildSponsorTree($child->member_id, $maxDepth, $currentDepth + 1);
                if ($childTree) {
                    $children[] = $childTree;
                }
            }
        }

        return [
            'id' => $user->id,
            'member_id' => $user->member_id,
            'name' => $user->name,
            'sponsor_id' => $user->sponsor_id,
            'is_paid' => (int) $user->is_paid,
            'directs_count' => $directsCount,
            'join_date' => $user->created_at ? $user->created_at->format('d M Y') : '',
            'children' => $children,
            // Fallback left/right for backwards compatibility
            'left' => $children[0] ?? null,
            'right' => $children[1] ?? null,
        ];
    }

    private function getActivationDeposit($user)
    {
        $activation_deposit = \App\Models\PaymentRequest::where('user_id', $user->member_id)
            ->where('status', 'approved')
            ->sum('amount');
            
        if ($activation_deposit == 0 && $user->is_paid == 1) {
            $latestKit = $user->latestJoiningKit;
            if ($latestKit) {
                $activation_deposit = $latestKit->amount;
            } elseif ($user->used_pin_rel && $user->used_pin_rel->joining_kit_rel) {
                $activation_deposit = $user->used_pin_rel->joining_kit_rel->amount;
            }
        }
        
        return $activation_deposit;
    }
}

@extends('admin.layouts.admin')
@section('title', 'Withdrawal Requests')
@section('content')
    <div id="main-wrapper">
        <div class="content-header">
            <h1 class="page-title">Withdrawal Requests</h1>
        </div>

        <div class="card">
            <div class="card-body">
                <nav aria-label="Withdrawal status" class="mb-3">
                    @foreach (['pending' => 'Pending', 'paid' => 'Paid', 'rejected' => 'Rejected', 'all' => 'All'] as $filter => $label)
                        <a class="btn {{ $status === $filter ? 'btn-primary' : 'btn-outline-primary' }}"
                            href="{{ route('admin.requested.payouts', ['status' => $filter]) }}">{{ $label }}</a>
                    @endforeach
                </nav>

                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Request</th><th>Member</th><th>Requested</th><th>Admin Charge</th>
                                <th>TDS</th><th>Net Payout</th><th>Method</th><th>Status</th><th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payouts as $payout)
                                <tr>
                                    <td>#{{ $payout->id }}<br>{{ $payout->created_at->format('d M Y') }}</td>
                                    <td>{{ $payout->user?->name }}<br>{{ $payout->user?->member_id }}</td>
                                    <td>₹{{ number_format($payout->amount) }}</td>
                                    <td>₹{{ number_format($payout->admin_charges) }}</td>
                                    <td>₹{{ number_format($payout->tds) }}</td>
                                    <td>₹{{ number_format($payout->net_amount) }}</td>
                                    <td>{{ $payout->withdrawal_upi_id !== null ? 'UPI' : 'Bank Account' }}</td>
                                    <td>{{ ucfirst($payout->status ?? 'Unknown') }}</td>
                                    <td>
                                        @if ($payout->status === 'pending')
                                            @php
                                                $upi = $payout->withdrawal_upi_id;
                                                $bank = $upi === null ? ($payout->withdrawal_bank ?? $payout->user?->bank_details?->only(
                                                    ['bank_name', 'account_holder_name', 'account_number', 'ifsc_code']
                                                )) : null;
                                            @endphp
                                            <details>
                                                <summary>Review request</summary>
                                                @if ($upi !== null)
                                                    <p class="mt-2">UPI ID {{ $upi }}</p>
                                                @elseif (!empty($bank['account_number']) && !empty($bank['ifsc_code']))
                                                    <p class="mt-2">{{ $bank['bank_name'] }}<br>{{ $bank['account_holder_name'] }}<br>
                                                        Account {{ $bank['account_number'] }}<br>IFSC {{ $bank['ifsc_code'] }}</p>
                                                @endif
                                                @if ($upi !== null || (!empty($bank['account_number']) && !empty($bank['ifsc_code'])))
                                                    <form method="post" action="{{ route('admin.withdrawals.resolve', $payout) }}" class="mb-3">
                                                        @csrf
                                                        <input type="hidden" name="decision" value="paid">
                                                        <label for="reference-{{ $payout->id }}">Transfer UTR / reference</label>
                                                        <input id="reference-{{ $payout->id }}" name="reference" class="form-control mb-2" required maxlength="100">
                                                        <button class="btn btn-success btn-sm">Mark Paid</button>
                                                    </form>
                                                @else
                                                    <p class="mt-2">Payout details are missing.</p>
                                                @endif
                                                <form method="post" action="{{ route('admin.withdrawals.resolve', $payout) }}">
                                                    @csrf
                                                    <input type="hidden" name="decision" value="rejected">
                                                    <label for="reason-{{ $payout->id }}">Rejection reason</label>
                                                    <input id="reason-{{ $payout->id }}" name="reason" class="form-control mb-2" required maxlength="500">
                                                    <button class="btn btn-danger btn-sm">Reject and Release Balance</button>
                                                </form>
                                            </details>
                                        @else
                                            {{ $payout->transaction_id ?? $payout->rejection_reason }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9">No withdrawal requests for this status.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $payouts->links() }}
            </div>
        </div>
    </div>
@endsection

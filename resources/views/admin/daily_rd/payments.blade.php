@extends('admin.layouts.admin')
@section('title', 'Daily RD Payments')
@section('content')
    <div id="main-wrapper">
        <div class="content-header"><h1 class="page-title">Daily RD Payments</h1></div>
        <div class="card"><div class="card-body">
            @include('admin.daily_rd.messages')
            @include('admin.daily_rd.status_filter', ['statuses' => [
                'pending_approval' => 'Awaiting review', 'approved' => 'Approved',
                'rejected' => 'Rejected', 'all' => 'All',
            ]])
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead><tr><th>Customer and deposit</th><th>Installment</th><th>Payment proof</th><th>Status and review</th></tr></thead>
                    <tbody>
                        @forelse ($payments as $payment)
                            @php($deposit = $payment->installment->enrollment)
                            <tr>
                                <td>
                                    {{ $deposit->user->name }} ({{ $deposit->user->member_id }})<br>
                                    <a href="{{ route('admin.daily_rd.show', $deposit) }}">{{ $deposit->plan_name }} #{{ $deposit->id }}</a>
                                </td>
                                <td>
                                    #{{ $payment->installment->installment_number }} · ₹{{ number_format($deposit->daily_amount) }}<br>
                                    Due {{ $payment->installment->due_date }}
                                </td>
                                <td>
                                    {{ $payment->payment_method }}<br>
                                    @if ($payment->transaction_reference)
                                        Ref. {{ $payment->transaction_reference }}<br>
                                    @endif
                                    {{ $payment->created_at->format('d M Y, H:i') }}<br>
                                    <a href="{{ route('admin.daily_rd.proof', $payment) }}" target="_blank" rel="noopener">View screenshot</a>
                                </td>
                                <td>
                                    {{ ucfirst(str_replace('_', ' ', $payment->status)) }}
                                    @if ($payment->status === 'pending_approval')
                                        @include('admin.daily_rd.review_form', ['action' => route('admin.daily_rd.review_payment', $payment), 'fieldId' => "payment-remarks-{$payment->id}"])
                                    @elseif ($payment->admin_remarks)
                                        <div>{{ $payment->admin_remarks }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4">No matching payments.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $payments->links() }}
        </div></div>
    </div>
@endsection

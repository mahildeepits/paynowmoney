@extends('admin.layouts.admin')
@section('title', 'Daily RD Request')
@section('content')
    <div id="main-wrapper">
        <div class="content-header">
            <h1 class="page-title">Daily RD #{{ $enrollment->id }}</h1>
            <a href="{{ route('admin.daily_rd.enrollments') }}">Back to requests</a>
        </div>
        <div class="card"><div class="card-body">
            @include('admin.daily_rd.messages')
            <h2 class="h5">{{ $enrollment->plan_name }}</h2>
            <dl class="row">
                <dt class="col-sm-4">Customer</dt><dd class="col-sm-8">{{ $enrollment->user->name }} ({{ $enrollment->user->member_id }})</dd>
                <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ $enrollment->status === 'completed' ? 'Fully deposited' : ucfirst(str_replace('_', ' ', $enrollment->status)) }}</dd>
                <dt class="col-sm-4">Term and daily amount</dt><dd class="col-sm-8">{{ $enrollment->duration_months }} months at ₹{{ number_format($enrollment->daily_amount) }}/day</dd>
                <dt class="col-sm-4">Total contributions</dt><dd class="col-sm-8">₹{{ number_format($enrollment->contribution_total) }}</dd>
                <dt class="col-sm-4">Maturity amount</dt><dd class="col-sm-8">₹{{ number_format($enrollment->maturity_amount, 2) }}</dd>
                @if ($enrollment->start_date)
                    <dt class="col-sm-4">Start date</dt><dd class="col-sm-8">{{ $enrollment->start_date }}</dd>
                    <dt class="col-sm-4">Maturity date</dt><dd class="col-sm-8">{{ $enrollment->maturity_date }}</dd>
                    <dt class="col-sm-4">Approved installments</dt><dd class="col-sm-8">{{ $enrollment->approved_count }} of {{ $enrollment->installment_count }}</dd>
                @endif
                @if ($enrollment->admin_remarks)
                    <dt class="col-sm-4">Admin remarks</dt><dd class="col-sm-8">{{ $enrollment->admin_remarks }}</dd>
                @endif
            </dl>
            @if ($enrollment->status === 'pending_approval')
                @include('admin.daily_rd.review_form', ['action' => route('admin.daily_rd.review', $enrollment), 'fieldId' => 'enrollment-remarks'])
            @endif
        </div></div>
        @if ($enrollment->start_date)
            <div class="card"><div class="card-body">
                <h2 class="h5">Installment schedule</h2>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead><tr><th>#</th><th>Due date</th><th>Status</th><th>Payment submissions</th></tr></thead>
                        <tbody>
                            @foreach ($installments as $installment)
                                <tr>
                                    <td>{{ $installment->installment_number }}</td>
                                    <td>{{ $installment->due_date }}</td>
                                    <td>{{ ucfirst(str_replace('_', ' ', $installment->status)) }}</td>
                                    <td>
                                        @forelse ($installment->payments->sortByDesc('id') as $payment)
                                            <div class="mb-1">
                                                <a href="{{ route('admin.daily_rd.proof', $payment) }}" target="_blank" rel="noopener">Proof #{{ $payment->id }}</a>
                                                · {{ ucfirst(str_replace('_', ' ', $payment->status)) }}
                                                @if ($payment->admin_remarks)
                                                    · {{ $payment->admin_remarks }}
                                                @endif
                                            </div>
                                        @empty
                                            &mdash;
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $installments->links() }}
            </div></div>
        @endif
    </div>
@endsection

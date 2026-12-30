@extends('admin.layouts.admin')
@section('title', 'MIS Application')
@section('content')
    <div id="main-wrapper">
        <div class="content-header"><h1 class="page-title">MIS Application #{{ $application->id }}</h1></div>
        <div class="card">
            <div class="card-body">
                <dl class="row">
                    <dt class="col-sm-4">Member</dt><dd class="col-sm-8">{{ $application->user->name }} {{ $application->user->member_id }}</dd>
                    <dt class="col-sm-4">Plan</dt><dd class="col-sm-8">{{ $application->plan_name }}</dd>
                    <dt class="col-sm-4">Deposit</dt><dd class="col-sm-8">₹{{ number_format($application->deposit_amount) }}</dd>
                    <dt class="col-sm-4">Monthly income</dt>
                    <dd class="col-sm-8">₹{{ number_format($application->monthly_income) }} at {{ rtrim(rtrim($application->monthly_rate, '0'), '.') }}%</dd>
                    <dt class="col-sm-4">Term</dt><dd class="col-sm-8">{{ $application->duration_months }} {{ Str::plural('month', $application->duration_months) }}</dd>
                    <dt class="col-sm-4">Payment method</dt><dd class="col-sm-8">{{ $application->payment_method }}</dd>
                    <dt class="col-sm-4">Transaction reference</dt><dd class="col-sm-8">{{ $application->payment_reference }}</dd>
                    <dt class="col-sm-4">Payment proof</dt>
                    <dd class="col-sm-8"><a href="{{ route('admin.mis_applications.proof', $application) }}" target="_blank" rel="noopener">Open payment proof</a></dd>
                    <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ \App\Models\MisApplication::STATUSES[$application->status] ?? $application->status }}</dd>
                    @if ($application->start_date)
                        <dt class="col-sm-4">Start date</dt><dd class="col-sm-8">{{ $application->start_date->format('d M Y') }}</dd>
                        <dt class="col-sm-4">First payout date</dt><dd class="col-sm-8">{{ $application->first_payout_date->format('d M Y') }}</dd>
                        <dt class="col-sm-4">Next payout date</dt>
                        <dd class="col-sm-8">
                            @if ($application->status === 'closure_pending')
                                On hold during closure review
                            @elseif ($application->principalRepayment?->reason === 'early_closure')
                                Monthly payouts stopped
                            @else
                                {{ $application->next_payout_date?->format('d M Y') ?? 'All monthly income paid' }}
                            @endif
                        </dd>
                        <dt class="col-sm-4">Maturity date</dt><dd class="col-sm-8">{{ $application->maturity_date->format('d M Y') }}</dd>
                    @endif
                    @if ($application->admin_remarks)
                        <dt class="col-sm-4">Admin remarks</dt><dd class="col-sm-8">{{ $application->admin_remarks }}</dd>
                    @endif
                </dl>
                @if ($application->status === 'pending_approval')
                    <form method="POST" action="{{ route('admin.mis_applications.review', $application) }}" class="mb-3">
                        @csrf
                        <div class="form-group">
                            <label for="mis-remarks">Admin remarks (required for rejection)</label>
                            <textarea id="mis-remarks" name="admin_remarks" maxlength="1000" rows="3"
                                class="form-control @error('admin_remarks') is-invalid @enderror">{{ old('admin_remarks') }}</textarea>
                            @error('admin_remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        @error('decision')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                        <button class="btn btn-success" type="submit" name="decision" value="approve">Approve</button>
                        <button class="btn btn-danger" type="submit" name="decision" value="reject">Reject</button>
                    </form>
                @endif
                <a href="{{ route('admin.mis_applications.index') }}">Back to applications</a>
            </div>
        </div>
        @if ($application->latestClosure)
            <div class="card mt-3">
                <div class="card-body">
                    <h2 class="h5">Early closure</h2>
                    @php($closure = $application->latestClosure)
                    <p>{{ ucfirst($closure->status) }} · Requested {{ $closure->created_at->format('d M Y H:i') }}</p>
                    @if ($closure->status === 'pending')
                        <p>Approval queues a full principal repayment of ₹{{ number_format($application->deposit_amount) }} and skips the {{ $closure->unpaid_payout_date->format('d M Y') }} payout and its referral commissions.</p>
                        <form method="POST" action="{{ route('admin.mis_applications.review_closure', [$application, $closure]) }}">
                            @csrf
                            <div class="form-group">
                                <label for="closure-remarks">Closure remarks (required for rejection)</label>
                                <textarea id="closure-remarks" name="closure_remarks" rows="3" maxlength="1000"
                                    class="form-control @error('closure_remarks') is-invalid @enderror">{{ old('closure_remarks') }}</textarea>
                                @error('closure_remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            @error('decision')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                            <button class="btn btn-success" type="submit" name="decision" value="approve">Approve closure</button>
                            <button class="btn btn-danger" type="submit" name="decision" value="reject">Reject closure</button>
                        </form>
                    @elseif ($closure->status === 'approved')
                        <p>Skipped income and referral commissions for the payout due {{ $closure->unpaid_payout_date->format('d M Y') }}.</p>
                    @endif
                    @if ($closure->admin_remarks)<p>{{ $closure->admin_remarks }}</p>@endif
                </div>
            </div>
        @endif
        @if ($application->principalRepayment)
            @include('admin.mis_applications.repayment', ['repayment' => $application->principalRepayment])
        @endif
        @if ($application->start_date)
            <div class="card mt-3">
                <div class="card-body">
                    <h2 class="h5">Monthly payout history</h2>
                    @forelse ($payouts as $payout)
                        <details class="mb-3">
                            <summary>
                                Month {{ $payout->period }} · Due {{ $payout->due_date->format('d M Y') }} · Member received ₹{{ number_format($payout->member_income) }}
                            </summary>
                            <p class="mt-2 mb-1">Posted {{ $payout->created_at->format('d M Y H:i') }}</p>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm">
                                    <thead><tr><th>Level</th><th>Recipient</th><th>Rate</th><th>Credit</th><th>Status</th></tr></thead>
                                    <tbody>
                                        @foreach ($payout->credits as $credit)
                                            <tr>
                                                <td>{{ $credit->level === 0 ? 'Member' : $credit->level }}</td>
                                                <td>{{ $credit->recipient?->name ?? '—' }} {{ $credit->recipient?->member_id }}</td>
                                                <td>{{ $credit->percentage === null ? '—' : $credit->percentage . '%' }}</td>
                                                <td>₹{{ number_format($credit->amount) }}</td>
                                                <td>{{ \App\Models\MisPayoutCredit::STATUSES[$credit->status] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @empty
                        <p>No monthly income has been credited yet.</p>
                    @endforelse
                    {{ $payouts->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

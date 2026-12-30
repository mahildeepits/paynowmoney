@extends('admin.layouts.admin')
@section('title', 'MIS Plans')
@section('content')
    <div id="main-wrapper">
        <div class="content-header"><h1 class="page-title">Monthly Income Scheme (MIS) Plans</h1></div>
        <div class="card">
            <div class="card-body">
                <a class="btn btn-primary mb-3" href="{{ route('admin.mis_plans.create') }}">Add MIS plan</a>
                <a class="btn btn-outline-secondary mb-3" href="{{ route('admin.referral-settings.index') }}#mis-referral-settings">MIS referral settings</a>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Plan</th><th>Deposit</th><th>Monthly rate</th><th>Monthly income</th><th>Term</th><th>Status</th><th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($plans as $plan)
                                <tr>
                                    <td>{{ $plan->name }}</td>
                                    <td>₹{{ number_format($plan->deposit_amount) }}</td>
                                    <td>{{ rtrim(rtrim($plan->monthly_rate, '0'), '.') }}%</td>
                                    <td>₹{{ number_format($plan->monthlyIncome()) }}</td>
                                    <td>{{ $plan->duration_months }} {{ Str::plural('month', $plan->duration_months) }}</td>
                                    <td>{{ $plan->is_active ? 'Active' : 'Inactive' }}</td>
                                    <td><a href="{{ route('admin.mis_plans.edit', $plan) }}">Edit</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7">No MIS plans have been added.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $plans->links() }}
            </div>
        </div>
    </div>
@endsection

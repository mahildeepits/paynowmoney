@extends('admin.layouts.admin')
@section('title', 'Daily RD Plans')
@section('content')
    <div id="main-wrapper">
        <div class="content-header"><h1 class="page-title">Daily RD Plans</h1></div>
        <div class="card"><div class="card-body">
            @include('admin.daily_rd.messages')
            <a class="btn btn-primary mb-3" href="{{ route('admin.daily_rd_plans.create') }}">Add plan</a>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead><tr><th>Plan</th><th>Term</th><th>Daily amount</th><th>Return on contributions</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse ($plans as $plan)
                            <tr>
                                <td>{{ $plan->name }}</td>
                                <td>{{ $plan->duration_months }} months</td>
                                <td>₹{{ number_format($plan->minimum_daily_amount) }} to ₹{{ number_format($plan->maximum_daily_amount) }}</td>
                                <td>{{ $plan->return_basis_points / 100 }}%</td>
                                <td>{{ $plan->is_active ? 'Published' : 'Unpublished' }}</td>
                                <td><a href="{{ route('admin.daily_rd_plans.edit', $plan) }}">Review and edit</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">No Daily RD plans have been added.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $plans->links() }}
        </div></div>
    </div>
@endsection

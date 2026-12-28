@extends('admin.layouts.admin')
@section('title', 'Daily RD Requests')
@section('content')
    <div id="main-wrapper">
        <div class="content-header"><h1 class="page-title">Daily RD Requests</h1></div>
        <div class="card"><div class="card-body">
            @include('admin.daily_rd.messages')
            @include('admin.daily_rd.status_filter', ['statuses' => [
                'pending_approval' => 'Awaiting review', 'active' => 'Active',
                'completed' => 'Fully deposited', 'rejected' => 'Rejected', 'all' => 'All',
            ]])
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead><tr><th>Request</th><th>Customer</th><th>Plan</th><th>Daily amount</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse ($enrollments as $enrollment)
                            <tr>
                                <td>#{{ $enrollment->id }}</td>
                                <td>{{ $enrollment->user->name }} ({{ $enrollment->user->member_id }})</td>
                                <td>{{ $enrollment->plan_name }}</td>
                                <td>₹{{ number_format($enrollment->daily_amount) }}</td>
                                <td>{{ $enrollment->status === 'completed' ? 'Fully deposited' : ucfirst(str_replace('_', ' ', $enrollment->status)) }}</td>
                                <td><a href="{{ route('admin.daily_rd.show', $enrollment) }}">View request</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">No matching requests.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $enrollments->links() }}
        </div></div>
    </div>
@endsection

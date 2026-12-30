@extends('admin.layouts.admin')
@section('title', 'MIS Applications')
@section('content')
    <div id="main-wrapper">
        <div class="content-header"><h1 class="page-title">MIS Applications</h1></div>
        <div class="card">
            <div class="card-body">
                <nav class="mb-3" aria-label="MIS work queues">
                    <a class="btn btn-outline-primary" href="{{ route('admin.mis_applications.index', ['status' => 'closure_pending']) }}">Early closure requests</a>
                    <a class="btn btn-outline-primary" href="{{ route('admin.mis_applications.index', ['status' => 'repayment_pending']) }}">Principal repayments</a>
                </nav>
                <form method="GET" action="{{ route('admin.mis_applications.index') }}" class="form-inline mb-3">
                    <label for="mis-status" class="mr-2">Status</label>
                    <select id="mis-status" name="status" class="form-control mr-2">
                        @foreach (\App\Models\MisApplication::STATUSES + ['all' => 'All applications'] as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-primary" type="submit">Filter</button>
                </form>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead><tr><th>ID</th><th>Member</th><th>Plan</th><th>Deposit</th><th>Monthly income</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            @forelse ($applications as $application)
                                <tr>
                                    <td>{{ $application->id }}</td>
                                    <td>{{ $application->user->name }} <small>{{ $application->user->member_id }}</small></td>
                                    <td>{{ $application->plan_name }}</td>
                                    <td>₹{{ number_format($application->deposit_amount) }}</td>
                                    <td>₹{{ number_format($application->monthly_income) }}</td>
                                    <td>{{ \App\Models\MisApplication::STATUSES[$application->status] ?? $application->status }}</td>
                                    <td><a href="{{ route('admin.mis_applications.show', $application) }}">View application</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="7">No MIS applications match this status.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $applications->links() }}
            </div>
        </div>
    </div>
@endsection

@extends('admin.layouts.admin')
@section('title', $plan->exists ? 'Edit Daily RD Plan' : 'Add Daily RD Plan')
@section('content')
    <div id="main-wrapper">
        <div class="content-header">
            <h1 class="page-title">{{ $plan->exists ? 'Edit Daily RD Plan' : 'Add Daily RD Plan' }}</h1>
            <a href="{{ route('admin.daily_rd_plans.index') }}">Back to plans</a>
        </div>
        <div class="card"><div class="card-body">
            @include('admin.daily_rd.messages')
            <form method="POST" action="{{ $plan->exists ? route('admin.daily_rd_plans.update', $plan) : route('admin.daily_rd_plans.store') }}">
                @csrf
                @if ($plan->exists)
                    @method('PUT')
                    <input type="hidden" name="revision" value="{{ old('revision', $plan->revision) }}">
                @endif
                <div class="form-row">
                    <div class="form-group col-md-8">
                        <label for="name">Plan name</label>
                        <input class="form-control" id="name" name="name" value="{{ old('name', $plan->name) }}" maxlength="120" required>
                    </div>
                    <div class="form-group col-md-4">
                        <label for="duration_months">Term</label>
                        <select class="form-control" id="duration_months" name="duration_months" required>
                            <option value="">Select term</option>
                            @foreach ([22, 44, 66] as $months)
                                <option value="{{ $months }}" @selected(old('duration_months', $plan->duration_months) == $months)>{{ $months }} months</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    @foreach (['minimum_daily_amount' => 'Minimum daily amount (₹)', 'maximum_daily_amount' => 'Maximum daily amount (₹)', 'daily_amount_step' => 'Amount increment (₹)'] as $key => $label)
                        <div class="form-group col-md-3">
                            <label for="{{ $key }}">{{ $label }}</label>
                            <input type="number" class="form-control" id="{{ $key }}" name="{{ $key }}" min="1" max="100000" value="{{ old($key, $plan->$key) }}" required>
                        </div>
                    @endforeach
                    <div class="form-group col-md-3">
                        <label for="return_percentage">Return on contributions (%)</label>
                        <input type="number" class="form-control" id="return_percentage" name="return_percentage" min="0" max="1000" step="0.01" value="{{ old('return_percentage', $plan->exists ? $plan->return_basis_points / 100 : '') }}" required>
                    </div>
                </div>
                @if ($plan->is_active)
                    <p>Saving changes unpublishes the plan so you can review and publish the updated amounts.</p>
                @endif
                <button type="submit" class="btn btn-primary">{{ $plan->exists ? 'Save plan' : 'Save draft' }}</button>
            </form>
        </div></div>
        @if ($plan->exists)
            <div class="card"><div class="card-body">
                <h2 class="h5">Saved plan options</h2>
                <p>{{ $plan->installmentCount() }} daily installments over a {{ $plan->duration_months }}-month term.</p>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead><tr><th>Daily amount</th><th>30 installments</th><th>Total contributions</th><th>Maturity amount</th></tr></thead>
                        <tbody>
                            @foreach ($plan->options() as $option)
                                <tr>
                                    <td>₹{{ number_format($option['daily_amount']) }}</td>
                                    <td>₹{{ number_format($option['daily_amount'] * 30) }}</td>
                                    <td>₹{{ number_format($option['contribution_total']) }}</td>
                                    <td>₹{{ number_format($option['maturity_amount'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <form method="POST" action="{{ route('admin.daily_rd_plans.visibility', $plan) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $plan->revision }}">
                    <input type="hidden" name="is_active" value="{{ $plan->is_active ? 0 : 1 }}">
                    <button type="submit" class="btn {{ $plan->is_active ? 'btn-warning' : 'btn-success' }}">
                        {{ $plan->is_active ? 'Deactivate plan' : 'Publish saved plan' }}
                    </button>
                </form>
            </div></div>
        @endif
    </div>
@endsection

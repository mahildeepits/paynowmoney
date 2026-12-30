@extends('admin.layouts.admin')
@section('title', $plan->exists ? 'Edit MIS Plan' : 'Add MIS Plan')
@section('content')
    <div id="main-wrapper">
        <div class="content-header">
            <h1 class="page-title">{{ $plan->exists ? 'Edit MIS Plan' : 'Add MIS Plan' }}</h1>
        </div>
        <div class="card">
            <div class="card-body">
                <form id="mis-plan-form" method="POST" action="{{ $plan->exists ? route('admin.mis_plans.update', $plan) : route('admin.mis_plans.store') }}">
                    @csrf
                    @if ($plan->exists)
                        @method('PUT')
                    @endif
                    <div class="row">
                        <div class="form-group col-md-6">
                            <label for="name">Plan name</label>
                            <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name', $plan->name) }}" maxlength="120" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-group col-md-6">
                            <label for="deposit_amount">Deposit amount (₹)</label>
                            <input type="number" id="deposit_amount" name="deposit_amount" class="form-control @error('deposit_amount') is-invalid @enderror"
                                value="{{ old('deposit_amount', $plan->deposit_amount) }}" min="1" max="4294967295" step="1" required>
                            @error('deposit_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-group col-md-4">
                            <label for="monthly_rate">Monthly income rate (%)</label>
                            <input type="number" id="monthly_rate" name="monthly_rate" class="form-control @error('monthly_rate') is-invalid @enderror"
                                value="{{ old('monthly_rate', rtrim(rtrim($plan->monthly_rate, '0'), '.')) }}" min="0.000001" max="100" step="0.000001" required>
                            @error('monthly_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-group col-md-4">
                            <label for="duration_months">Term (months)</label>
                            <input type="number" id="duration_months" name="duration_months" class="form-control @error('duration_months') is-invalid @enderror"
                                value="{{ old('duration_months', $plan->duration_months) }}" min="1" max="65535" step="1" required>
                            @error('duration_months')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-group col-md-4">
                            <label for="is_active">Status</label>
                            <select id="is_active" name="is_active" class="form-control @error('is_active') is-invalid @enderror">
                                <option value="0" @selected(!old('is_active', $plan->is_active))>Inactive</option>
                                <option value="1" @selected(old('is_active', $plan->is_active))>Active</option>
                            </select>
                            @error('is_active')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <caption class="caption-top">Monthly payout preview with all sponsors eligible</caption>
                            <thead><tr><th>Recipient</th><th>Rate</th><th>Monthly income</th></tr></thead>
                            <tbody>
                                <tr><th scope="row">Member</th><td id="preview-member-rate">—</td><td id="preview-member-income">—</td></tr>
                                @foreach ($misRates as $level => $rate)
                                    <tr>
                                        <th scope="row">{{ $level === 1 ? 'Level 1 · Direct sponsor' : "Level {$level}" }}</th>
                                        <td>{{ $rate }}%</td>
                                        <td data-mis-rate="{{ $rate }}">—</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><th scope="row" colspan="2">Total sponsor commissions</th><td id="preview-sponsor-total">—</td></tr>
                                <tr><th scope="row" colspan="2">Total monthly payout</th><td id="preview-payout-total">—</td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <button type="submit" class="btn btn-primary">Save MIS plan</button>
                    <a class="btn btn-secondary" href="{{ route('admin.mis_plans.index') }}">Cancel</a>
                </form>
            </div>
        </div>
    </div>
    <script>
        (() => {
            const form = document.getElementById('mis-plan-form');
            const deposit = form.elements.deposit_amount;
            const rate = form.elements.monthly_rate;
            const sponsorAmounts = form.querySelectorAll('[data-mis-rate]');
            const rupees = new Intl.NumberFormat('en-IN', {
                style: 'currency', currency: 'INR', maximumFractionDigits: 0,
            });

            function updatePreview() {
                const valid = deposit.validity.valid && rate.validity.valid;
                const monthlyIncome = valid
                    ? BigInt(deposit.valueAsNumber) * BigInt(Math.round(rate.valueAsNumber * 1_000_000)) / 100_000_000n
                    : 0n;
                const format = amount => valid ? rupees.format(amount) : '—';
                let sponsorTotal = 0n;

                for (const cell of sponsorAmounts) {
                    const scaledRate = BigInt(Math.round(Number(cell.dataset.misRate) * 100));
                    const commission = monthlyIncome * scaledRate / 10_000n;
                    cell.textContent = format(commission);
                    sponsorTotal += commission;
                }

                document.getElementById('preview-member-rate').textContent = valid ? `${rate.value}%` : '—';
                document.getElementById('preview-member-income').textContent = format(monthlyIncome);
                document.getElementById('preview-sponsor-total').textContent = format(sponsorTotal);
                document.getElementById('preview-payout-total').textContent = format(monthlyIncome + sponsorTotal);
            }

            deposit.addEventListener('input', updatePreview);
            rate.addEventListener('input', updatePreview);
            updatePreview();
        })();
    </script>
@endsection

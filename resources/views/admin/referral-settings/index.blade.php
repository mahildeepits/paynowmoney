@extends('admin.layouts.admin')
@section('title','Referral Settings - Admin Panel')
@section('content')
    <div id="main-wrapper">
        <div class="content-header d-flex justify-content-between align-items-center">
            <h1 class="page-title">Referral and Level Settings</h1>
            <a href="{{ route('admin.referral-settings.create') }}" class="btn btn-primary">Add loan, FD or RD setting</a>
        </div>
        <div class="card mt-3">
            <div class="card-body">
                <h2 class="h5">Account activation income</h2>
                <p>Rates apply to future activation approvals. Wallet credits round to the nearest rupee. Set a rate to 0% to disable that level.</p>
                @error('activation_percentages')
                    <p class="text-danger" role="alert">{{ $message }}</p>
                @enderror
                <form method="POST" action="{{ route('admin.referral-settings.activation.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="row">
                        @foreach ($activationLevels as $level)
                            <div class="form-group col-sm-6 col-lg-4">
                                <label for="activation-level-{{ $level }}">
                                    {{ $level === 1 ? 'Level 1 · Direct sponsor (%)' : "Level {$level} (%)" }}
                                </label>
                                <input type="number" id="activation-level-{{ $level }}" name="activation_percentages[{{ $level }}]"
                                    class="form-control @error('activation_percentages.' . $level) is-invalid @enderror"
                                    min="0" max="999999.99" step="0.01" required
                                    value="{{ old('activation_percentages.' . $level, $activationRates[$level] ?? 0) }}">
                                @error('activation_percentages.' . $level)
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-primary">Save activation percentages</button>
                </form>
            </div>
        </div>
        <div class="card mt-3" id="mis-referral-settings">
            <div class="card-body">
                <h2 class="h5">MIS referral income</h2>
                <p>Commissions use the rates in effect on the scheduled payout date and round down to whole rupees. Set a rate to 0% to disable that level.</p>
                <p>Current rates by level · {{ implode('% · ', $misRates) }}%</p>
                @if ($misSchedules->isNotEmpty())
                    <table class="table table-sm">
                        <thead><tr><th>Effective from</th><th>Scheduled rates by level</th></tr></thead>
                        <tbody>
                            @foreach ($misSchedules as $schedule)
                                <tr>
                                    <td>{{ $schedule->effective_on->format('d M Y') }}</td>
                                    <td>{{ implode('% · ', $schedule->percentages) }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                @error('mis_percentages')
                    <p class="text-danger" role="alert">{{ $message }}</p>
                @enderror
                <form method="POST" action="{{ route('admin.referral-settings.mis.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="row">
                        @foreach ($misRates as $level => $rate)
                            <div class="form-group col-sm-6 col-lg-4">
                                <label for="mis-level-{{ $level }}">
                                    {{ $level === 1 ? 'Level 1 · Direct sponsor (%)' : "Level {$level} (%)" }}
                                </label>
                                <input type="number" id="mis-level-{{ $level }}" name="mis_percentages[{{ $level }}]"
                                    class="form-control @error('mis_percentages.' . $level) is-invalid @enderror"
                                    min="0" max="100" step="0.01" required
                                    value="{{ old('mis_percentages.' . $level, $rate) }}">
                                @error('mis_percentages.' . $level)
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        @endforeach
                        <div class="form-group col-sm-6 col-lg-4">
                            <label for="mis-effective-on">Effective from</label>
                            <input type="date" id="mis-effective-on" name="mis_effective_on"
                                class="form-control @error('mis_effective_on') is-invalid @enderror"
                                min="{{ today()->addDay()->toDateString() }}" required
                                value="{{ old('mis_effective_on', today()->addDay()->toDateString()) }}">
                            @error('mis_effective_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Schedule MIS percentages</button>
                </form>
            </div>
        </div>
        <div class="row mt-3">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <h2 class="h5">Loan, FD and RD rates</h2>
                        <div class="row">
                            <div class="col-md-12 table-responsive">
                                <table class="table table-striped table-bordered static-datatable">
                                    <thead>
                                        <tr>
                                            <th>Type</th>
                                            <th>Level</th>
                                            <th>Percentage (%)</th>
                                            <th width="100">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($settings as $setting)
                                            <tr>
                                                <td><span class="badge badge-info">{{ $setting->type }}</span></td>
                                                <td>{{ $setting->level }}</td>
                                                <td>{{ $setting->percentage }}%</td>
                                                <td>
                                                    {!! Form::open(['route' => ['admin.referral-settings.destroy', $setting->id], 'method' => 'delete', 'style' => 'display:inline']) !!}
                                                        <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this level?')">Delete</button>
                                                    {!! Form::close() !!}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

<div class="card mt-3">
    <div class="card-body">
        <h2 class="h5">Principal repayment</h2>
        <p>{{ $repayment->reason === 'maturity' ? 'Maturity' : 'Early closure' }} · ₹{{ number_format($repayment->amount) }}</p>
        @if ($repayment->paid_at)
            <p>Paid on {{ $repayment->paid_at->format('d M Y H:i') }} via {{ \App\Models\MisPrincipalRepayment::METHODS[$repayment->transfer_method] }} · {{ $repayment->transfer_reference }}</p>
        @else
            <p>Transfer the full principal to the member, then record the completed transfer here.</p>
            @if ($bank || $upi)
                <dl class="row">
                    @if ($bank)
                        <dt class="col-sm-4">Saved bank account</dt>
                        <dd class="col-sm-8">{{ $bank['bank_name'] }} · {{ $bank['account_holder_name'] }}<br>Account {{ $bank['account_number'] }} · IFSC {{ $bank['ifsc_code'] }}</dd>
                    @endif
                    @if ($upi)
                        <dt class="col-sm-4">Saved UPI ID</dt><dd class="col-sm-8">{{ $upi }}</dd>
                    @endif
                </dl>
            @else
                <p>The member has no saved repayment details. Verify their payment destination before transferring.</p>
            @endif
            <form method="POST" action="{{ route('admin.mis_applications.record_repayment', $application) }}">
                @csrf
                <div class="form-group">
                    <label for="mis-transfer-method">Transfer method</label>
                    <select id="mis-transfer-method" name="transfer_method" class="form-control @error('transfer_method') is-invalid @enderror" required>
                        <option value="">Choose method</option>
                        @foreach (\App\Models\MisPrincipalRepayment::METHODS as $method => $label)
                            <option value="{{ $method }}" @selected(old('transfer_method') === $method)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('transfer_method')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label for="mis-transfer-reference">Completed transfer UTR / reference</label>
                    <input id="mis-transfer-reference" name="transfer_reference" value="{{ old('transfer_reference') }}"
                        class="form-control @error('transfer_reference') is-invalid @enderror" maxlength="100" required>
                    @error('transfer_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn-success" type="submit">Record repayment</button>
            </form>
        @endif
    </div>
</div>

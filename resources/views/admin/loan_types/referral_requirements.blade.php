<div class="col-md-2 form-group">
    <label for="level">Loan Level</label>
    <input type="number" id="level" name="level" class="form-control" required min="1"
           value="{{ old('level', $loanType->level ?? 1) }}">
    @error('level')
        <div class="text-danger">{{ $message }}</div>
    @enderror
</div>
<div class="col-md-4 form-group">
    <label for="required_team_users">Required Active Team</label>
    <input type="number" id="required_team_users" name="required_team_users" class="form-control" min="0"
           value="{{ old('required_team_users', $loanType->required_team_users ?? null) }}" placeholder="e.g. 25">
    <small class="form-text text-muted">
        All loans require {{ \App\Models\LoanType::REQUIRED_ACTIVE_DIRECTS }} active directs.
        Enter the team total for level 2 and above, including active directs.
    </small>
    @error('required_team_users')
        <div class="text-danger">{{ $message }}</div>
    @enderror
</div>

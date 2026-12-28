<form method="POST" action="{{ $action }}">
    @csrf
    <div class="form-group">
        <label for="{{ $fieldId }}">Admin remarks (required when rejecting)</label>
        <textarea class="form-control" id="{{ $fieldId }}" name="admin_remarks" rows="2" maxlength="1000"></textarea>
    </div>
    <button type="submit" name="decision" value="approve" class="btn btn-success btn-sm">Approve</button>
    <button type="submit" name="decision" value="reject" class="btn btn-danger btn-sm">Reject</button>
</form>

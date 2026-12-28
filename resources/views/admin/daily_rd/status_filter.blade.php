<form class="form-inline mb-3" method="GET">
    <label for="status" class="mr-2">Status</label>
    <select id="status" name="status" class="form-control mr-2">
        @foreach ($statuses as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <button type="submit" class="btn btn-secondary">Filter</button>
</form>

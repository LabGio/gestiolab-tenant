<div class="row g-2">
    @foreach ($labels as $key => $label)
        <div class="col-md-4">
            <label for="{{ $fieldPrefix }}-{{ $key }}" class="form-label">{{ $label }}</label>
            <input id="{{ $fieldPrefix }}-{{ $key }}" name="{{ $key }}" type="number" min="0"
                   step="{{ in_array($key, ['callout_fee', 'hourly_rate'], true) ? '0.01' : '1' }}"
                   value="{{ ($useOldInput ?? true) ? old($key, $settings->getAttribute($key)) : $settings->getAttribute($key) }}" class="form-control" required>
        </div>
    @endforeach
</div>

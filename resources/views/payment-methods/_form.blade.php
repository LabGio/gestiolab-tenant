<div class="row g-3">
    <div class="col-md-4">
        <label for="method_type" class="form-label">Tipo pagamento</label>
        <select id="method_type" name="method_type" class="form-select @error('method_type') is-invalid @enderror" required>
            <option value="">-- Seleziona --</option>
            @foreach($methodTypeOptions as $value => $label)
                <option value="{{ $value }}" {{ old('method_type', $paymentMethod->method_type) === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        @error('method_type')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3">
        <label for="installment_plan" class="form-label">Rateizzazione</label>
        <select id="installment_plan" name="installment_plan" class="form-select @error('installment_plan') is-invalid @enderror">
            <option value="">-- Nessuna --</option>
            @foreach($installmentPlanOptions as $value => $label)
                <option value="{{ $value }}" {{ old('installment_plan', $paymentMethod->installment_plan) === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        @error('installment_plan')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-2">
        <label for="due_reference" class="form-label">Scadenza</label>
        <select id="due_reference" name="due_reference" class="form-select @error('due_reference') is-invalid @enderror">
            <option value="">-- Nessuna --</option>
            @foreach($dueReferenceOptions as $value => $label)
                <option value="{{ $value }}" {{ old('due_reference', $paymentMethod->due_reference) === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        @error('due_reference')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3">
        <label for="additional_days" class="form-label">Giorni aggiuntivi</label>
        <select id="additional_days" name="additional_days" class="form-select @error('additional_days') is-invalid @enderror">
            <option value="">-- Nessuno --</option>
            @foreach($additionalDayOptions as $value)
                <option value="{{ $value }}" {{ (string) old('additional_days', $paymentMethod->additional_days) === (string) $value ? 'selected' : '' }}>+ {{ $value }}</option>
            @endforeach
        </select>
        @error('additional_days')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12">
        <label class="form-label">Descrizione generata</label>
        <div class="form-control bg-light" id="paymentMethodPreview">{{ old('name', $paymentMethod->name ?: 'Compila i campi per generare la descrizione') }}</div>
        <div class="form-text">Esempi: Bonifico 30 GG FM, Ri.Ba. 30/60 GG DT, Bonifico 30 GG FM + 10.</div>
    </div>

    <div class="col-12">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="is_active" name="is_active" {{ old('is_active', $paymentMethod->exists ? $paymentMethod->is_active : true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">
                Attiva
            </label>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const methodTypeEl = document.getElementById('method_type');
        const installmentPlanEl = document.getElementById('installment_plan');
        const dueReferenceEl = document.getElementById('due_reference');
        const additionalDaysEl = document.getElementById('additional_days');
        const previewEl = document.getElementById('paymentMethodPreview');

        if (!methodTypeEl || !previewEl) {
            return;
        }

        function selectedText(el) {
            if (!el || el.selectedIndex < 0) {
                return '';
            }

            return (el.options[el.selectedIndex]?.textContent || '').trim();
        }

        function updatePreview() {
            const parts = [];
            const methodLabel = selectedText(methodTypeEl);
            const installmentLabel = installmentPlanEl?.value ? `${selectedText(installmentPlanEl)} GG` : '';
            const dueReferenceLabel = dueReferenceEl?.value ? selectedText(dueReferenceEl) : '';
            const additionalDaysLabel = additionalDaysEl?.value ? `+ ${additionalDaysEl.value}` : '';

            if (methodLabel && methodTypeEl.value) {
                parts.push(methodLabel);
            }

            if (installmentLabel) {
                parts.push(installmentLabel);
            }

            if (dueReferenceLabel) {
                parts.push(dueReferenceLabel);
            }

            let label = parts.join(' ').trim();
            if (additionalDaysLabel) {
                label = `${label} ${additionalDaysLabel}`.trim();
            }

            previewEl.textContent = label || 'Compila i campi per generare la descrizione';
        }

        [methodTypeEl, installmentPlanEl, dueReferenceEl, additionalDaysEl].forEach((el) => {
            el?.addEventListener('change', updatePreview);
        });

        updatePreview();
    });
</script>

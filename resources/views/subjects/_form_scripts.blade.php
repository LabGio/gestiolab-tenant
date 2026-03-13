<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const extraEl = document.getElementById('subjectsExtraFields');
        const extraBtn = document.getElementById('subjectsExtraToggle');

        if (extraEl && extraBtn) {
            const setExtraLabel = function(isOpen) {
                extraBtn.textContent = isOpen ? 'Nascondi altri dati' : 'Mostra altri dati';
                extraBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            };

            setExtraLabel(extraEl.classList.contains('show'));

            extraEl.addEventListener('shown.bs.collapse', function() {
                setExtraLabel(true);
            });

            extraEl.addEventListener('hidden.bs.collapse', function() {
                setExtraLabel(false);
            });
        }

        if (typeof flatpickr !== 'function') return;

        const dateEl = document.getElementById('dichiarazione_intento_data');
        if (!dateEl) return;

        flatpickr('#dichiarazione_intento_data', {
            altInput: true,
            altFormat: 'd/m/Y',
            dateFormat: 'Y-m-d',
            locale: 'it',
            defaultDate: dateEl.value || null
        });
    });
</script>

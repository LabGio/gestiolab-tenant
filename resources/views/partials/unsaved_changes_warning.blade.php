<script>
    (function () {
        function serializeForm(form) {
            const entries = [];
            new FormData(form).forEach(function (value, key) {
                entries.push([key, String(value)]);
            });

            entries.sort(function (a, b) {
                if (a[0] === b[0]) {
                    return a[1].localeCompare(b[1]);
                }

                return a[0].localeCompare(b[0]);
            });

            return JSON.stringify(entries);
        }

        function bindUnsavedWarning(form) {
            if (!form || form.dataset.unsavedWarningBound === '1') {
                return;
            }

            form.dataset.unsavedWarningBound = '1';

            let isSubmitting = false;
            let initialSnapshot = serializeForm(form);

            const message =
                form.dataset.unsavedWarningMessage ||
                'Hai cambiamenti non salvati. Sei sicuro di voler uscire?';

            const hasUnsavedChanges = function () {
                return serializeForm(form) !== initialSnapshot;
            };

            const markSubmitting = function () {
                isSubmitting = true;
            };

            form.addEventListener('submit', markSubmitting, true);
            form.querySelectorAll('[type="submit"]').forEach(function (btn) {
                btn.addEventListener('click', markSubmitting, true);
            });

            window.addEventListener('beforeunload', function (event) {
                if (isSubmitting || !hasUnsavedChanges()) {
                    return;
                }

                event.preventDefault();
                event.returnValue = message;
            });
        }

        function initUnsavedWarnings() {
            document
                .querySelectorAll('form[data-unsaved-warning="true"]')
                .forEach(bindUnsavedWarning);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initUnsavedWarnings);
        } else {
            initUnsavedWarnings();
        }
    })();
</script>

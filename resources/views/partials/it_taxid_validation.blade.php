<script>
(() => {
    const VAT_SELECTOR = 'input[name="vat_number"]';
    const TAX_CODE_SELECTOR = 'input[name="tax_code"]';

    const normalizeVat = (value) => {
        if (!value) return '';
        let v = String(value).toUpperCase().trim();
        v = v.replace(/\s+/g, '');
        v = v.replace(/^IT/, '');
        v = v.replace(/\D+/g, '');
        return v;
    };

    const isValidItalianVat = (value) => {
        const v = normalizeVat(value);
        if (v === '') return true;
        if (!/^\d{11}$/.test(v)) return false;

        let sum = 0;
        for (let i = 0; i < 10; i++) {
            const digit = Number(v.charAt(i));
            if (Number.isNaN(digit)) return false;

            // i is 0-based. Italian VAT algorithm doubles digits in even positions (2,4,6,8,10) 1-based.
            if (i % 2 === 0) {
                sum += digit;
            } else {
                const doubled = digit * 2;
                sum += doubled > 9 ? doubled - 9 : doubled;
            }
        }
        const checkDigit = (10 - (sum % 10)) % 10;
        return checkDigit === Number(v.charAt(10));
    };

    const normalizeTaxCode = (value) => {
        if (!value) return '';
        let v = String(value).toUpperCase().trim();
        v = v.replace(/\s+/g, '');
        v = v.replace(/[-._]+/g, '');
        v = v.replace(/[^A-Z0-9]+/g, '');
        return v;
    };

    const CF_ODD = {
        '0': 1, '1': 0, '2': 5, '3': 7, '4': 9, '5': 13, '6': 15, '7': 17, '8': 19, '9': 21,
        'A': 1, 'B': 0, 'C': 5, 'D': 7, 'E': 9, 'F': 13, 'G': 15, 'H': 17, 'I': 19, 'J': 21,
        'K': 2, 'L': 4, 'M': 18, 'N': 20, 'O': 11, 'P': 3, 'Q': 6, 'R': 8, 'S': 12, 'T': 14,
        'U': 16, 'V': 10, 'W': 22, 'X': 25, 'Y': 24, 'Z': 23,
    };

    const CF_EVEN = {
        '0': 0, '1': 1, '2': 2, '3': 3, '4': 4, '5': 5, '6': 6, '7': 7, '8': 8, '9': 9,
        'A': 0, 'B': 1, 'C': 2, 'D': 3, 'E': 4, 'F': 5, 'G': 6, 'H': 7, 'I': 8, 'J': 9,
        'K': 10, 'L': 11, 'M': 12, 'N': 13, 'O': 14, 'P': 15, 'Q': 16, 'R': 17, 'S': 18, 'T': 19,
        'U': 20, 'V': 21, 'W': 22, 'X': 23, 'Y': 24, 'Z': 25,
    };

    const isValidItalianTaxCode = (value) => {
        const cf = normalizeTaxCode(value);
        if (cf === '') return true;

        // Codice Fiscale for legal entities may be 11 digits (often same algorithm as VAT).
        if (/^\d{11}$/.test(cf)) {
            return isValidItalianVat(cf);
        }

        if (!/^[A-Z0-9]{16}$/.test(cf)) return false;

        let sum = 0;
        for (let i = 0; i < 15; i++) {
            const ch = cf.charAt(i);
            // i is 0-based. Odd positions in spec are 1,3,5,... => indices 0,2,4,...
            if (i % 2 === 0) {
                if (CF_ODD[ch] === undefined) return false;
                sum += CF_ODD[ch];
            } else {
                if (CF_EVEN[ch] === undefined) return false;
                sum += CF_EVEN[ch];
            }
        }

        const expected = String.fromCharCode('A'.charCodeAt(0) + (sum % 26));
        return expected === cf.charAt(15);
    };

    const getOrCreateFeedback = (input) => {
        const parent = input.closest('.mb-3, .form-group, .col-12, .col-md-4, .col-md-6, .col-md-12, .col-md-3, .col-md-8, .col-md-9, .col-md-10') || input.parentElement;
        if (!parent) return null;

        // Prefer an explicitly JS-managed feedback.
        let feedback = parent.querySelector('.invalid-feedback[data-js-validation="taxid"]');
        if (feedback) return feedback;

        // Otherwise, use an existing invalid-feedback only if empty (avoid overriding server messages).
        feedback = parent.querySelector('.invalid-feedback');
        if (feedback && feedback.textContent.trim() === '') {
            feedback.setAttribute('data-js-validation', 'taxid');
            return feedback;
        }

        // Create one if missing.
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.setAttribute('data-js-validation', 'taxid');
            parent.appendChild(feedback);
            return feedback;
        }

        return null;
    };

    const setValidity = (input, isValid, message) => {
        const feedback = getOrCreateFeedback(input);

        if (isValid) {
            input.setCustomValidity('');
            input.classList.remove('is-invalid');
            if (feedback && feedback.getAttribute('data-js-validation') === 'taxid') {
                feedback.textContent = '';
            }
            return;
        }

        input.setCustomValidity(message);
        input.classList.add('is-invalid');
        if (feedback && feedback.getAttribute('data-js-validation') === 'taxid') {
            feedback.textContent = message;
        }
    };

    const attachVatValidation = (input) => {
        const validate = () => {
            const normalized = normalizeVat(input.value);
            const ok = isValidItalianVat(normalized);
            setValidity(
                input,
                ok,
                'Partita IVA non valida: inserisci 11 cifre (prefisso IT opzionale).'
            );
        };

        input.addEventListener('blur', () => {
            input.value = normalizeVat(input.value);
            validate();
        });
        input.addEventListener('input', () => {
            // Do not aggressively normalize while typing; just validate.
            validate();
        });

        validate();
    };

    const attachTaxCodeValidation = (input) => {
        const validate = () => {
            const normalized = normalizeTaxCode(input.value);
            const ok = isValidItalianTaxCode(normalized);
            setValidity(
                input,
                ok,
                'Codice Fiscale non valido: 16 caratteri (persone fisiche) oppure 11 cifre (aziende).'
            );
        };

        input.addEventListener('blur', () => {
            input.value = normalizeTaxCode(input.value);
            validate();
        });
        input.addEventListener('input', () => {
            validate();
        });

        validate();
    };

    const boot = () => {
        document.querySelectorAll(VAT_SELECTOR).forEach(attachVatValidation);
        document.querySelectorAll(TAX_CODE_SELECTOR).forEach(attachTaxCodeValidation);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
</script>

(function () {
    function setupPad(role, initialPreviewUrl) {
        const canvas = document.getElementById(role + '_signature_canvas');
        const hiddenData = document.getElementById(role + '_signature_data');
        const clearInput = document.getElementById(role + '_signature_clear');
        const clearBtn = document.getElementById(role + '_signature_clear_btn');
        const previewImg = document.getElementById(role + '_signature_preview');

        if (!canvas || !hiddenData || !clearInput || !clearBtn) return null;

        const ctx = canvas.getContext('2d');
        let drawing = false;
        let hasInk = false;

        function resizeCanvas() {
            const rect = canvas.getBoundingClientRect();
            const ratio = window.devicePixelRatio || 1;
            canvas.width = Math.max(1, Math.floor(rect.width * ratio));
            canvas.height = Math.max(1, Math.floor(rect.height * ratio));
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.scale(ratio, ratio);
            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#111';
        }

        function getPos(evt) {
            const rect = canvas.getBoundingClientRect();
            const clientX = evt.touches ? evt.touches[0].clientX : evt.clientX;
            const clientY = evt.touches ? evt.touches[0].clientY : evt.clientY;
            return { x: clientX - rect.left, y: clientY - rect.top };
        }

        function start(evt) {
            evt.preventDefault();
            drawing = true;
            const point = getPos(evt);
            ctx.beginPath();
            ctx.moveTo(point.x, point.y);
        }

        function move(evt) {
            if (!drawing) return;
            evt.preventDefault();
            const point = getPos(evt);
            ctx.lineTo(point.x, point.y);
            ctx.stroke();
            hasInk = true;
            clearInput.value = '0';
            if (previewImg) previewImg.style.display = 'none';
        }

        function end(evt) {
            if (!drawing) return;
            evt.preventDefault();
            drawing = false;
        }

        function clearCanvas(markAsClear) {
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            const ratio = window.devicePixelRatio || 1;
            ctx.scale(ratio, ratio);
            hasInk = false;
            hiddenData.value = '';
            if (markAsClear) clearInput.value = '1';
            if (previewImg) previewImg.style.display = 'none';
        }

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        canvas.addEventListener('mouseup', end);
        canvas.addEventListener('mouseleave', end);

        canvas.addEventListener('touchstart', start, { passive: false });
        canvas.addEventListener('touchmove', move, { passive: false });
        canvas.addEventListener('touchend', end, { passive: false });

        clearBtn.addEventListener('click', function () {
            clearCanvas(true);
        });

        if (previewImg && initialPreviewUrl) {
            previewImg.src = initialPreviewUrl;
            previewImg.style.display = '';
        }

        resizeCanvas();

        return {
            exportData: function () {
                if (!hasInk) return;
                hiddenData.value = canvas.toDataURL('image/png');
                clearInput.value = '0';
            },
            resize: resizeCanvas,
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        const data = window.DDT_DATA || {};
        const config = window.DDT_SIGNATURE_CONFIG || {};

        const pads = [
            setupPad('driver', data.initialDriverSignaturePath || ''),
            setupPad('recipient', data.initialRecipientSignaturePath || ''),
        ].filter(Boolean);

        if (!pads.length) return;

        window.addEventListener('resize', function () {
            pads.forEach(function (pad) { pad.resize(); });
        });

        const form = document.getElementById(config.formId || 'ddtForm');
        if (form) {
            form.addEventListener('submit', function () {
                pads.forEach(function (pad) { pad.exportData(); });
            });
        }
    });
})();

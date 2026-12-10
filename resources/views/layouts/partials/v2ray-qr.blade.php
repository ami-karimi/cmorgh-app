<script src="{{ asset('js/qrcode.min.js') }}"></script>
<script>
    (function () {
        if (window.__xuiQrBooted) return;
        window.__xuiQrBooted = true;

        var timer = null;

        function renderXuiQr() {
            if (typeof window.QRCode === 'undefined') return;

            document.querySelectorAll('.xui-qr[data-text]:not([data-rendered])').forEach(function (el) {
                try {
                    new QRCode(el, {
                        text: el.dataset.text,
                        width: parseInt(el.dataset.size || '168', 10),
                        height: parseInt(el.dataset.size || '168', 10),
                        correctLevel: QRCode.CorrectLevel.M
                    });
                    el.dataset.rendered = '1';
                } catch (e) {
                    el.dataset.rendered = 'error';
                }
            });
        }

        function scheduleRender() {
            clearTimeout(timer);
            timer = setTimeout(renderXuiQr, 40);
        }

        document.addEventListener('DOMContentLoaded', function () {
            renderXuiQr();
            // Modals and Livewire re-renders insert the QR container later.
            if (window.MutationObserver && document.body) {
                new MutationObserver(scheduleRender).observe(document.body, { childList: true, subtree: true });
            }
        });

        window.addEventListener('load', renderXuiQr);
        document.addEventListener('livewire:navigated', scheduleRender);
        document.addEventListener('livewire:init', function () {
            if (window.Livewire && typeof window.Livewire.hook === 'function') {
                try { window.Livewire.hook('morph.updated', scheduleRender); } catch (e) {}
            }
        });
        window.__renderXuiQr = scheduleRender;
    })();
</script>

// Panel: recarga por QR y aviso cuando entra el pago o termina un video.
(function () {
    const status = document.querySelector('.vl-panel-balance .vl-video-status');
    const box = document.querySelector('.vl-panel-qr');
    let timer = null;

    async function call(handler, data) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralPanel::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function watch(id) {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            try {
                const {status: state} = await call('onCheckPurchase', {id});
                if (state === 'paid') { location.reload(); return; }
                if (state !== 'pending') {
                    box.querySelector('p').textContent = state === 'review' ? 'El pago llegó incompleto: lo revisamos.' : 'El QR venció. Vuelve a elegir un paquete.';
                    return;
                }
            } catch (e) { /* se reintenta */ }
            watch(id);
        }, 5000);
    }

    document.querySelectorAll('[data-videos]').forEach(button => button.addEventListener('click', async () => {
        button.disabled = true;
        status.textContent = '';
        try {
            const purchase = await call('onBuy', {videos: button.dataset.videos});
            if (!purchase.qr) throw new Error('No se pudo generar el QR. Intenta de nuevo.');
            box.hidden = false;
            box.querySelector('img').src = purchase.qr;
            box.querySelector('p').textContent = 'Paga Bs ' + purchase.amount + ' con tu banco. El saldo entra solo.';
            watch(purchase.id);
        } catch (e) {
            status.textContent = e.message;
        }
        button.disabled = false;
    }));

    // Con videos en producción, se refresca mientras no haya un QR abierto.
    if (document.querySelector('[data-running="1"]')) {
        setTimeout(function reload() { if (box && !box.hidden) setTimeout(reload, 20000); else location.reload(); }, 20000);
    }
})();

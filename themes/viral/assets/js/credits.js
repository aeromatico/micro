// Recarga de monedas: elegir monto, pagar el QR y esperar la confirmación.
(function () {
    const form = document.getElementById('vl-topup-form');
    if (!form) return;
    const $ = s => form.querySelector(s);
    const status = $('.vl-video-status');
    const input = $('#vl-topup-amount');
    const submit = $('[type=submit]');
    const units = Number(form.dataset.units); // precio de una moneda en 0,0001 Bs
    const uses = JSON.parse(form.dataset.uses);
    const number = n => n.toLocaleString('es-BO');
    let purchase = null;
    let ends = 0;
    let clock = null;
    let poll = null;

    async function call(handler, data) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralCredits::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function show(step) {
        ['pick', 'pay', 'done'].forEach(s => { $('.vl-topup-' + s).hidden = s !== step; });
    }

    // ── monto ──
    const custom = () => form.elements.pick.value === 'custom';
    const amount = () => Number(custom() ? input.value : form.elements.pick.value);

    function problem() {
        if (!custom()) return '';
        if (input.validity.badInput || !input.value) return 'Escribe cuánto quieres recargar.';
        if (input.validity.stepMismatch) return 'Escribe el monto sin centavos.';
        if (input.validity.rangeUnderflow) return 'El mínimo es Bs ' + input.min + '.';
        if (input.validity.rangeOverflow) return 'El máximo por recarga es Bs ' + number(Number(input.max)) + '.';
        return '';
    }

    function refresh() {
        $('.vl-topup-custom').hidden = !custom();
        const sum = $('.vl-topup-sum');
        const coins = problem() ? 0 : Math.floor(amount() * 10000 / units);
        const reach = uses.map(u => [Math.floor(coins / u.cost), u]).filter(([n]) => n > 0).map(([n, u]) => number(n) + ' ' + (n === 1 ? u.one : u.many));
        sum.replaceChildren();
        if (!coins) return;
        const b = document.createElement('b');
        b.textContent = number(coins) + (coins === 1 ? ' moneda' : ' monedas');
        const last = reach.pop();
        sum.append('Recibes ', b, last ? '. Te alcanza para ' + (reach.length ? reach.join(', ') + ' o ' : '') + last + '.' : '.');
    }

    function report() {
        const text = problem();
        status.textContent = text;
        input.setAttribute('aria-invalid', text ? 'true' : 'false');
        return !text;
    }

    form.addEventListener('change', e => {
        refresh();
        if (e.target.name === 'pick') {
            status.textContent = '';
            input.removeAttribute('aria-invalid');
            if (custom() && e.isTrusted) input.focus();
        } else if (e.target === input) {
            report();
        }
    });
    input.addEventListener('input', () => { refresh(); if (status.textContent) report(); });

    // ── pago ──
    function stop() {
        clearInterval(clock);
        clearTimeout(poll);
        purchase = null;
    }

    function expire(text) {
        stop();
        show('pick');
        status.textContent = text;
    }

    function tick() {
        const left = Math.max(0, Math.ceil((ends - Date.now()) / 1000));
        $('.vl-topup-left b').textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
    }

    async function check() {
        clearTimeout(poll);
        const current = purchase;
        if (!current) return;
        // Se pregunta antes de darlo por vencido: el pago pudo entrar en el último segundo.
        const late = Date.now() > ends;
        try {
            const res = await call('onCheckTopup', {id: current.id});
            if (purchase !== current) return;
            if (res.status === 'paid') {
                stop();
                show('done');
                $('.vl-topup-done p').textContent = 'Sumaste ' + number(current.coins) + ' monedas. Ahora tienes ' + number(res.balance) + '.';
                if ($('.vl-topup-have')) $('.vl-topup-have').textContent = res.balance;
                $('.vl-topup-done h2').focus();
                return;
            }
            if (res.status === 'review') return expire('Recibimos un pago menor al monto. Lo estamos revisando.');
            if (res.status !== 'pending' || late) return expire('El QR venció. Elige el monto y genera otro. Si ya pagaste, las monedas entran solas.');
        } catch (e) { /* sin conexión: se reintenta */ }
        if (purchase === current) poll = setTimeout(check, 4000);
    }

    function pay(data) {
        stop();
        if (!data.qr) { status.textContent = 'No pudimos generar el QR. Intenta de nuevo.'; return; }
        purchase = data;
        ends = Date.now() + data.seconds * 1000;
        status.textContent = '';
        $('.vl-topup-pay img').src = data.qr;
        $('.vl-topup-pay a[download]').href = data.qr;
        $('.vl-topup-pay h2').textContent = 'Paga Bs ' + data.amount;
        $('.vl-topup-gets').textContent = 'Recibes ' + number(data.coins) + ' monedas' + (data.change ? ' y ' + data.change + ' de cambio en tu cuenta.' : '.');
        show('pay');
        $('.vl-topup-pay h2').focus();
        tick();
        clock = setInterval(tick, 1000);
        poll = setTimeout(check, 4000);
    }

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (submit.disabled || purchase) return;
        if (!report()) { input.focus(); return; }
        submit.disabled = true;
        status.textContent = 'Generando el QR…';
        try {
            const res = await call('onTopup', {amount: amount()});
            status.textContent = '';
            if (res.needsAccount) window.viralAccount.open(() => { submit.disabled = false; form.requestSubmit(); });
            else pay(res.purchase);
        } catch (err) { status.textContent = err.message; }
        submit.disabled = false;
    });

    $('#vl-topup-cancel').addEventListener('click', () => {
        const id = purchase?.id;
        stop();
        show('pick');
        if (id) call('onCancelTopup', {id}).catch(() => {});
    });

    $('#vl-topup-change')?.addEventListener('click', async e => {
        e.target.disabled = true;
        try { await call('onUseChange', {}); location.reload(); }
        catch (err) { status.textContent = err.message; e.target.disabled = false; }
    });

    // Al volver de la app del banco se pregunta enseguida.
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });

    refresh();
    const pending = JSON.parse(form.dataset.pending);
    if (pending) pay(pending);
})();

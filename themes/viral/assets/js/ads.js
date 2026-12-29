// Ads IA (/ads-ia): formulario público; la cuenta se pide al generar. El servidor comprueba todo.
(function () {
    const form = document.getElementById('vl-ad-form');
    if (!form) return;
    const el = form.elements;
    const status = form.querySelector('.vl-video-status');
    const list = document.querySelector('.vl-logo-runs');
    const adjusting = form.querySelector('.vl-logo-adjusting');
    const generate = form.querySelector('.vl-generate');
    const promptLabel = form.querySelector('label[for=ad-prompt]');
    const LABELS = {queued: 'En cola', working: 'Diseñando (1 a 5 minutos)', failed: 'Falló'};

    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };

    async function call(handler, body) {
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralAds::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function setAdjusting(on) {
        adjusting.hidden = !on;
        el.name.readOnly = on;
        form.querySelectorAll('.vl-ad-new').forEach(n => { n.hidden = on; });
        promptLabel.textContent = on ? '¿Qué quieres cambiar?' : '¿Qué vendes u ofreces?';
        generate.textContent = on ? 'Hacer cambios' : 'Crear anuncios';
    }

    function adjust(ad, concept) {
        el.parent_id.value = ad.id;
        el.concept.value = concept.index;
        el.name.value = ad.name;
        el.prompt.value = el.text.value = el.contact.value = '';
        el.photo.value = el.logo.value = '';
        el.format.value = 'auto';
        el.palette.value = 'auto';
        el.ratio.value = ad.ratio;
        setAdjusting(true);
        adjusting.querySelector('span').textContent = 'Cambios a «' + concept.title + '».';
        el.prompt.focus();
        form.scrollIntoView({behavior: 'smooth'});
    }

    adjusting.querySelector('button').addEventListener('click', () => {
        el.parent_id.value = el.concept.value = el.prompt.value = el.name.value = '';
        setAdjusting(false);
    });

    function paint(box, ad) {
        box.textContent = '';
        box.append(node('h3', {textContent: ad.name}),
            node('p', {textContent: ad.date + ' · ' + (LABELS[ad.status] || 'Listo') + (ad.error ? ': ' + ad.error : '') + ' · ' + ad.ratio + (ad.mode === 'turbo' ? ' · Turbo' : '') + ' · ' + ad.prompt}));
        const grid = node('div', {className: 'vl-logo-grid'});
        ad.concepts.forEach(c => {
            const change = node('button', {type: 'button', className: 'btn vl-vid-save', textContent: 'Hacer cambios'});
            change.addEventListener('click', () => adjust(ad, c));
            grid.append(node('figure', {},
                node('a', {href: c.image, target: '_blank', rel: 'noopener', className: 'vl-ad-art'}, node('img', {src: c.image, alt: 'Anuncio ' + c.title, loading: 'lazy'})),
                node('figcaption', {}, node('b', {textContent: c.title}), node('span', {textContent: c.format + ' · ' + c.idea})),
                node('a', {href: c.image, download: '', textContent: 'Descargar PNG'}), change));
        });
        box.append(grid);
    }

    function watch(box, ad) {
        if (['ready', 'failed'].includes(ad.status)) return;
        setTimeout(async () => {
            try {
                const body = new FormData();
                body.append('ad_id', ad.id);
                const next = (await call('onStatus', body)).ad;
                if (next.status !== ad.status) paint(box, next);
                ad = next;
            } catch (e) { /* se reintenta en la siguiente vuelta */ }
            watch(box, ad);
        }, 5000);
    }

    list.querySelectorAll('article').forEach(box => {
        const ad = JSON.parse(box.dataset.ad);
        paint(box, ad);
        watch(box, ad);
    });

    // Sin foto no se pueden elegir los formatos que la necesitan.
    function syncFormats() {
        form.querySelectorAll('[data-needs-photo] input').forEach(input => {
            input.disabled = !el.photo.files.length;
            if (input.disabled && input.checked) el.format.value = 'auto';
        });
    }
    el.photo.addEventListener('change', syncFormats);
    syncFormats();

    // ── cuenta: se abre encima del formulario para no perder nada ──
    const dialog = document.getElementById('vl-account');
    const account = dialog.querySelector('form');
    let mode = 'register';
    let resume = false;

    function setMode(next) {
        mode = next;
        const register = mode === 'register';
        dialog.querySelector('h2').textContent = register ? 'Crea tu cuenta para diseñar' : 'Entra a tu cuenta';
        dialog.querySelector('.vl-acc-name').hidden = !register;
        dialog.querySelector('[type=submit]').textContent = register ? 'Crear cuenta' : 'Entrar';
        dialog.querySelector('.vl-acc-switch').textContent = register ? 'Ya tengo cuenta' : 'Crear una cuenta';
        account.elements.password.autocomplete = register ? 'new-password' : 'current-password';
        dialog.querySelector('.vl-acc-error').textContent = '';
    }

    function openAccount(thenGenerate, next) {
        resume = thenGenerate;
        setMode(next);
        dialog.showModal();
    }

    dialog.querySelector('.vl-acc-switch').addEventListener('click', () => setMode(mode === 'register' ? 'login' : 'register'));
    dialog.querySelector('.vl-acc-close').addEventListener('click', () => dialog.close());
    account.addEventListener('submit', async () => {
        const button = account.querySelector('[type=submit]');
        button.disabled = true;
        try {
            const body = new FormData(account);
            body.append('mode', mode);
            const res = await call('onAccount', body);
            window.viralCsrf = res.csrf;
            dialog.close();
            document.getElementById('vl-login')?.replaceWith(node('span', {className: 'vl-vid-who', textContent: res.email}));
            if (resume) generate.click();
            else location.reload();
        } catch (e) {
            dialog.querySelector('.vl-acc-error').textContent = e.message;
        }
        button.disabled = false;
    });
    document.getElementById('vl-login')?.addEventListener('click', () => openAccount(false, 'login'));
    document.getElementById('vl-logout')?.addEventListener('click', async () => {
        await call('onLogout', new FormData());
        location.reload();
    });

    generate.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        generate.disabled = true;
        status.textContent = 'Enviando…';
        try {
            const {ad, needsAccount} = await call('onCreate', new FormData(form));
            if (needsAccount) {
                status.textContent = '';
                openAccount(true, 'register');
            } else {
                const box = document.createElement('article');
                paint(box, ad);
                list.prepend(box);
                watch(box, ad);
                status.textContent = 'Pedido en cola: aparecerá abajo. Puedes cerrar la página.';
            }
        } catch (e) {
            status.textContent = e.message;
        }
        generate.disabled = false;
    });
})();

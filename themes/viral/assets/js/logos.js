// Logos IA (/logos-ia): formulario público; la cuenta se pide al generar. El servidor comprueba todo.
(function () {
    const form = document.getElementById('vl-logo-form');
    if (!form) return;
    const el = form.elements;
    const status = form.querySelector('.vl-video-status');
    const list = document.querySelector('.vl-logo-runs');
    const adjusting = form.querySelector('.vl-logo-adjusting');
    const generate = form.querySelector('.vl-generate');
    const LABELS = {queued: 'En cola', working: 'Diseñando (1 a 4 minutos)', failed: 'Falló'};

    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };

    async function call(handler, body) {
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralLogos::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function adjust(logo, concept) {
        el.parent_id.value = logo.id;
        el.concept.value = concept.index;
        el.name.value = logo.name;
        el.name.readOnly = true;
        el.prompt.value = '';
        el.layout.value = logo.layout;
        el.font.value = 'auto';
        el.palette.value = 'auto';
        el.theme.value = logo.theme;
        paletteLabel.textContent = 'Los mismos';
        el.prompt.required = false;
        autoLabel.textContent = logo.font ? 'La misma' : 'Automática';
        syncPick();
        adjusting.hidden = false;
        adjusting.querySelector('span').textContent = 'Cambios a «' + concept.name + '»: escribe qué quieres cambiar, o solo elige otro color, fuente o disposición.';
        generate.textContent = 'Hacer cambios';
        el.prompt.focus();
        form.scrollIntoView({behavior: 'smooth'});
    }

    adjusting.querySelector('button').addEventListener('click', () => {
        el.parent_id.value = el.concept.value = el.prompt.value = el.name.value = '';
        el.name.readOnly = false;
        el.prompt.required = !el.image.files.length;
        paletteLabel.textContent = 'Automáticos';
        autoLabel.textContent = 'Automática';
        samples();
        adjusting.hidden = true;
        generate.textContent = 'Diseñar logo';
    });

    function paint(box, logo) {
        box.textContent = '';
        box.append(node('h3', {textContent: logo.name}),
            node('p', {textContent: logo.date + ' · ' + (LABELS[logo.status] || 'Listo') + (logo.error ? ': ' + logo.error : '') + (logo.mode === 'turbo' ? ' · Turbo' : '') + (logo.font ? ' · ' + logo.font : '') + ' · ' + logo.prompt}));
        const grid = node('div', {className: 'vl-logo-grid'});
        logo.concepts.forEach(c => {
            const change = node('button', {type: 'button', className: 'btn vl-vid-save', textContent: 'Hacer cambios'});
            change.addEventListener('click', () => adjust(logo, c));
            grid.append(node('figure', {},
                node('div', {className: 'vl-logo-art' + (logo.theme === 'dark' ? ' dark' : '')}, node('img', {src: c.lockup, alt: 'Logo ' + c.name})),
                node('figcaption', {}, node('b', {textContent: c.name}), node('span', {textContent: c.type + ' · ' + c.idea})),
                node('a', {href: c.kit, download: '', textContent: 'Descargar kit (SVG y PNG)'}), change));
        });
        box.append(grid);
    }

    function watch(box, logo) {
        if (['ready', 'failed'].includes(logo.status)) return;
        setTimeout(async () => {
            try {
                const body = new FormData();
                body.append('logo_id', logo.id);
                const next = (await call('onStatus', body)).logo;
                if (next.status !== logo.status) paint(box, next);
                logo = next;
            } catch (e) { /* se reintenta en la siguiente vuelta */ }
            watch(box, logo);
        }, 5000);
    }

    list.querySelectorAll('article').forEach(box => {
        const logo = JSON.parse(box.dataset.logo);
        paint(box, logo);
        watch(box, logo);
    });

    el.image.addEventListener('change', () => {
        form.querySelector('.vl-logo-use').hidden = !el.image.files.length;
        el.prompt.required = !el.image.files.length && !el.parent_id.value;
    });

    // ── disposición y tipografía ──
    const autoLabel = form.querySelector('.vl-fonts b');
    const paletteLabel = form.querySelector('.vl-palettes em');
    function samples() {
        const name = el.name.value.trim() || 'Tu marca';
        form.querySelectorAll('.vl-sample').forEach(n => { n.textContent = name; });
    }
    function syncPick() {
        form.querySelector('.vl-fonts').hidden = el.layout.value === 'icon';
        form.querySelector('.vl-font-other').hidden = el.font.value !== 'other';
        form.querySelector('.vl-font-upload').hidden = el.font.value !== 'upload';
        el.font_family.required = el.layout.value !== 'icon' && el.font.value === 'other';
        el.font_file.required = el.layout.value !== 'icon' && el.font.value === 'upload';
        samples();
    }
    // Un grupo al azar de la preselección; la fuente elegida se queda al pedir otras.
    const batch = form.querySelector('.vl-font-batch');
    const FAMILIES = Object.keys(window.viralFonts);
    let queue = [];
    function shuffle() {
        const kept = batch.querySelector('input:checked')?.value;
        const next = kept ? [kept] : [];
        while (next.length < 12) {
            if (!queue.length) queue = FAMILIES.slice().sort(() => Math.random() - 0.5);
            const family = queue.pop();
            if (!next.includes(family)) next.push(family);
        }
        batch.textContent = '';
        next.forEach(family => {
            const sample = node('b', {className: 'vl-sample'});
            sample.style.fontFamily = "'" + family + "'";
            sample.style.fontWeight = window.viralFonts[family];
            batch.append(node('label', {}, node('input', {type: 'radio', name: 'font', value: family, checked: family === kept}),
                node('span', {}, sample, node('small', {textContent: family}))));
        });
        const query = next.map(f => 'family=' + encodeURIComponent(f) + ':wght@' + window.viralFonts[f]).join('&');
        document.head.append(node('link', {rel: 'stylesheet', href: 'https://fonts.googleapis.com/css2?' + query + '&display=swap'}));
        samples();
    }
    form.querySelector('.vl-font-shuffle').addEventListener('click', shuffle);
    el.name.addEventListener('input', samples);
    form.addEventListener('change', syncPick);
    shuffle();
    syncPick();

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
            const {logo, needsAccount} = await call('onCreate', new FormData(form));
            if (needsAccount) {
                status.textContent = '';
                openAccount(true, 'register');
            } else {
                const box = document.createElement('article');
                paint(box, logo);
                list.prepend(box);
                watch(box, logo);
                status.textContent = 'Diseño en cola: aparecerá abajo. Puedes cerrar la página.';
            }
        } catch (e) {
            status.textContent = e.message;
        }
        generate.disabled = false;
    });
})();

// Panel: todo lo generado (corregir, borrar, descargar), pestañas y recarga por QR.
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

    // Cómo cobras: verificar identidad y subir el QR del banco.
    const payout = document.querySelector('.vl-panel-payout');
    if (payout) {
        const note = payout.querySelector('.vl-video-status');
        const kyc = document.getElementById('vl-kyc');
        kyc?.addEventListener('click', async () => {
            kyc.disabled = true; note.textContent = '';
            try { location.href = (await call('onStartKyc', {})).url; }
            catch (e) { note.textContent = e.message; kyc.disabled = false; }
        });
        document.getElementById('vl-payout-qr')?.addEventListener('change', async e => {
            const file = e.target.files[0]; e.target.value = '';
            if (!file) return;
            note.textContent = 'Subiendo…';
            try { await call('onPayoutQr', {qr: file}); location.reload(); }
            catch (err) { note.textContent = err.message; }
        });
        // Al volver de la verificación, el resultado llega por webhook unos segundos después.
        if (kyc && new URLSearchParams(location.search).has('kyc')) setTimeout(() => location.reload(), 8000);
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

    // ── pestañas ──
    function show(tab) {
        if (!document.querySelector('[data-panel="' + tab + '"]')) tab = 'generaciones';
        document.querySelectorAll('[data-panel]').forEach(n => { n.hidden = n.dataset.panel !== tab; });
        document.querySelectorAll('[data-tab]').forEach(n => n.setAttribute('aria-selected', n.dataset.tab === tab));
    }
    document.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => { history.replaceState(null, '', '#' + b.dataset.tab); show(b.dataset.tab); }));
    show(new URLSearchParams(location.search).has('kyc') ? 'saldo' : location.hash.slice(1));

    document.querySelectorAll('[data-delete-preset]').forEach(button => button.addEventListener('click', async () => {
        if (!confirm('¿Borrar el estilo «' + button.dataset.name + '»?')) return;
        try { await call('onDeletePreset', {id: button.dataset.deletePreset}); button.closest('li').remove(); }
        catch (e) { alert(e.message); }
    }));

    // ── generaciones ──
    const box2 = document.querySelector('.vl-items');
    if (!box2) return;
    const section = box2.closest('.vl-tab');
    const note = section.querySelector('.vl-video-status');
    const empty = section.querySelector('.vl-vid-empty');
    const music = JSON.parse(box2.dataset.music);
    const admin = box2.dataset.admin === '1';
    const LABELS = {queued: 'En cola', voice: 'Grabando la voz', storyboard: 'Diseñando las escenas', render: 'Renderizando (unos 5 minutos)',
        working: 'Diseñando (1 a 5 minutos)', producing: 'Produciendo (tarda unos minutos)', ready: 'Listo', failed: 'Falló'};
    const NAMES = {video: 'Video', logo: 'Logo', ad: 'Anuncios', character: 'Avatar', voice: 'Voz'};
    let items = JSON.parse(box2.dataset.items);
    let filter = '';
    let poll = null;

    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };
    const field = (label, control, value) => { control.value = value; return node('label', {textContent: label}, control); };
    const download = (href, text) => node('a', {href, download: '', textContent: text});

    function fixForm(item) {
        const f = item.fix;
        const instructions = node('textarea', {rows: 4, maxLength: 1000, name: 'instructions'});
        const track = node('select', {name: 'music'}, node('option', {value: '', textContent: 'Sin música'}), ...music.map(m => node('option', {value: m, textContent: m})));
        const mode = node('select', {name: 'mode'}, node('option', {value: 'normal', textContent: 'Normal'}), node('option', {value: 'turbo', textContent: 'Turbo'}));
        const form = node('form', {className: 'vl-item-fix', hidden: true},
            field('Indicaciones (si cambias esto, se rediseñan las escenas)', instructions, f.instructions),
            field('Música', track, f.music),
            field('Modo', mode, f.mode),
            field('Color de marca', node('input', {type: 'color', name: 'accent'}), f.accent),
            field('Cómo se pronuncia la marca', node('input', {name: 'brand_say', maxLength: 40}), f.brand_say),
            field('Dirección del cierre', node('input', {name: 'brand_url', maxLength: 34}), f.brand_url),
            node('p', {className: 'vl-item-note', textContent: 'Se usa la misma voz, sin costo de voz. Para cambiar el guion hay que crear un video nuevo.'}),
            node('button', {type: 'submit', className: 'btn', textContent: 'Generar versión corregida'}));
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const button = form.querySelector('[type=submit]');
            button.disabled = true;
            try {
                items = (await call('onRevise', {id: item.id, ...Object.fromEntries(new FormData(form))})).items;
                note.textContent = 'Versión nueva en cola.';
                render(true);
                window.scrollTo({top: 0, behavior: 'smooth'});
            } catch (err) { note.textContent = err.message; alert(err.message); button.disabled = false; }
        });
        return form;
    }

    function card(item) {
        const title = item.title || item.name || NAMES[item.type];
        const info = [NAMES[item.type], item.date, LABELS[item.status] || item.status, item.mode === 'turbo' ? 'Turbo' : '', item.ratio, item.prompt].filter(Boolean).join(' · ');
        const article = node('article', {className: 'vl-item', id: item.key}, node('h3', {textContent: title}),
            node('p', {textContent: info + (item.error ? ': ' + item.error : '')}));
        const actions = node('div', {className: 'vl-item-actions'});
        const button = (text, run) => { const b = node('button', {type: 'button', className: 'btn', textContent: text}); b.addEventListener('click', () => run(b)); actions.append(b); return b; };

        if (item.url) {
            article.append(node('video', {src: item.url, controls: true, playsInline: true, preload: 'metadata'}));
            actions.append(download(item.url, 'Descargar'));
        }
        if (item.audio) {
            article.append(node('audio', {src: item.audio, controls: true, preload: 'none'}));
            actions.append(download(item.audio, 'Descargar MP3'));
        }
        if (item.concepts?.length) {
            article.append(node('div', {className: 'vl-logo-grid'}, ...item.concepts.map(c => node('figure', {},
                item.type === 'logo'
                    ? node('div', {className: 'vl-logo-art' + (item.theme === 'dark' ? ' dark' : '')}, node('img', {src: c.lockup, alt: 'Logo ' + c.name}))
                    : node('a', {href: c.image, target: '_blank', rel: 'noopener', className: 'vl-ad-art'}, node('img', {src: c.image, alt: 'Anuncio ' + c.title, loading: 'lazy'})),
                node('figcaption', {}, node('b', {textContent: c.name || c.title}), node('span', {textContent: (c.type || c.format) + ' · ' + c.idea})),
                download(item.type === 'logo' ? c.kit : c.image, item.type === 'logo' ? 'Descargar kit (SVG y PNG)' : 'Descargar PNG'),
                node('a', {href: (item.type === 'logo' ? '/logos-ia' : '/ads-ia') + '?ajustar=' + item.id + '&concepto=' + c.index, textContent: 'Corregir o mejorar'})))));
        }
        if (item.fix && !item.running) {
            const form = fixForm(item);
            button('Corregir o mejorar', () => { form.hidden = !form.hidden; });
            article.append(actions, form);
        } else {
            article.append(actions);
        }
        if (admin && item.type === 'video' && item.status === 'ready') {
            button('Guardar como estilo', async b => {
                const name = prompt('Nombre del estilo');
                if (!name) return;
                b.disabled = true;
                try { await call('onSavePreset', {id: item.id, name}); location.hash = 'estilos'; location.reload(); }
                catch (e) { alert(e.message); b.disabled = false; }
            });
        }
        if (!item.running) {
            button('Borrar', async b => {
                if (!confirm('¿Borrar «' + title + '» y sus archivos? No se puede deshacer.')) return;
                b.disabled = true;
                try { items = (await call('onDelete', {type: item.type, id: item.id})).items; render(); }
                catch (e) { alert(e.message); b.disabled = false; }
            });
        }
        return article;
    }

    // Solo se redibuja lo que cambió, para no cortar la reproducción de los demás.
    function render(all) {
        const old = new Map(Array.from(box2.children, n => [n.id, n]));
        const nodes = items.map(item => {
            const state = item.status + '|' + (item.error || '');
            let n = old.get(item.key);
            if (!n || all || n.dataset.state !== state) { n = card(item); n.dataset.state = state; }
            n.hidden = !!filter && item.type !== filter;
            return n;
        });
        if (nodes.length !== box2.children.length || nodes.some((n, i) => n !== box2.children[i])) box2.replaceChildren(...nodes);
        empty.hidden = nodes.some(n => !n.hidden);
        clearTimeout(poll);
        if (items.some(i => i.running)) {
            poll = setTimeout(async () => {
                try { items = (await call('onItems', {})).items; } catch (e) { /* se reintenta */ }
                render();
            }, 8000);
        }
    }

    section.querySelectorAll('[data-filter]').forEach(b => b.addEventListener('click', () => {
        filter = b.dataset.filter;
        section.querySelectorAll('[data-filter]').forEach(n => n.setAttribute('aria-pressed', n === b));
        render();
    }));
    render(true);
    // Al llegar desde un formulario, a lo recién pedido.
    const target = location.hash && document.getElementById(location.hash.slice(1));
    if (target?.classList.contains('vl-item')) target.scrollIntoView();
})();

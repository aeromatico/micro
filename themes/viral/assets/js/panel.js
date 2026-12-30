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
        if (!document.querySelector('[data-panel="' + tab + '"]')) tab = 'proyectos';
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

    // ── proyectos: todo lo generado ──
    const grid = document.querySelector('.vl-gens');
    if (!grid) return;
    const section = grid.closest('.vl-tab');
    const note = section.querySelector('.vl-video-status');
    const empty = section.querySelector('.vl-vid-empty');
    const music = JSON.parse(grid.dataset.music);
    const admin = grid.dataset.admin === '1';
    // Etapas reales de cada generador: [estado, nombre corto, qué está pasando].
    const QUEUE = ['queued', 'En cola', 'Tu pedido está en cola'];
    const TYPES = {
        video: {name: 'Video', icon: 'video', takes: 'entre 3 y 13 minutos', steps: [QUEUE, ['voice', 'Voz', 'Grabando la voz'], ['storyboard', 'Escenas', 'Diseñando las escenas'], ['render', 'Video', 'Armando el video']]},
        logo: {name: 'Logo', icon: 'logo', takes: 'entre 1 y 5 minutos', steps: [QUEUE, ['working', 'Diseño', 'Dibujando tus logos']]},
        ad: {name: 'Anuncio', icon: 'ad', takes: 'entre 1 y 5 minutos', steps: [QUEUE, ['working', 'Diseño', 'Componiendo tus anuncios']]},
        voice: {name: 'Voz', icon: 'voice', takes: 'unos segundos', steps: [QUEUE, ['working', 'Audio', 'Grabando la voz']]},
        character: {name: 'Avatar', icon: 'character', takes: 'unos minutos', steps: [QUEUE, ['producing', 'Video', 'Grabando con tu avatar']]},
    };
    // Lucide
    const ICONS = {
        download: '<path d="M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5"/>',
        fix: '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497zM15 5l4 4"/>',
        trash: '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"/>',
        save: '<path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>',
        open: '<path d="M15 3h6v6M21 3l-7 7M3 21l7-7M9 21H3v-6"/>',
        check: '<path d="M20 6 9 17l-5-5"/>',
        alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3M12 9v4M12 17h.01"/>',
        video: '<path d="m16 13 5.223 3.482a.5.5 0 0 0 .777-.416V7.87a.5.5 0 0 0-.752-.432L16 10.5"/><rect x="2" y="6" width="14" height="12" rx="2"/>',
        logo: '<path d="M8.3 10a.7.7 0 0 1-.626-1.079L11.4 3a.7.7 0 0 1 1.198-.043L16.3 8.9a.7.7 0 0 1-.572 1.1Z"/><rect x="3" y="14" width="7" height="7" rx="1"/><circle cx="17.5" cy="17.5" r="3.5"/>',
        ad: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
        voice: '<path d="M12 19v3M19 10v2a7 7 0 0 1-14 0v-2"/><rect x="9" y="2" width="6" height="13" rx="3"/>',
        character: '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    };
    // Lo que se ve mientras se produce: un dibujo por etapa.
    const SCENES = {
        voice: '<div class="g-wave">' + '<i></i>'.repeat(13) + '</div>',
        storyboard: '<div class="g-frames">' + '<i><b></b><b></b><b></b></i>'.repeat(3) + '</div>',
        render: '<div class="g-screen"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></div>',
        logo: '<svg class="g-draw" viewBox="0 0 120 120"><path class="g" d="M10 60h100M60 10v100M22 22l76 76M98 22 22 98"/><circle pathLength="1" cx="60" cy="60" r="38"/><path pathLength="1" d="M60 26 90 78H30z"/><circle pathLength="1" cx="60" cy="60" r="16"/></svg>',
        ad: '<div class="g-layout"><i></i><i></i><i></i><i></i></div>',
    };
    let items = JSON.parse(grid.dataset.items);
    let filter = '';
    let poll = null;

    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };
    const icon = name => {
        const t = document.createElement('template');
        t.innerHTML = '<svg class="g-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[name] + '</svg>';
        return t.content.firstChild;
    };
    const field = (label, control, value) => { control.value = value; return node('label', {textContent: label}, control); };
    const link = (name, text, href, props) => node('a', {href, className: 'btn', ...props}, icon(name), text);
    // Solo icono: el nombre va en el título y para lectores de pantalla.
    const small = (name, label, run) => {
        const b = node('button', {type: 'button', className: 'btn g-small', title: label, ariaLabel: label}, icon(name));
        b.addEventListener('click', () => run(b));
        return b;
    };
    const elapsed = item => {
        const s = Math.max(0, Math.floor(Date.now() / 1000 - item.sort));
        return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    };

    function fixDialog(item) {
        const f = item.fix;
        const instructions = node('textarea', {rows: 4, maxLength: 1000, name: 'instructions'});
        const track = node('select', {name: 'music'}, node('option', {value: '', textContent: 'Sin música'}), ...music.map(m => node('option', {value: m, textContent: m})));
        const mode = node('select', {name: 'mode'}, node('option', {value: 'normal', textContent: 'Normal'}), node('option', {value: 'turbo', textContent: 'Turbo'}));
        const error = node('p', {className: 'vl-acc-error'});
        error.setAttribute('role', 'alert');
        const cancel = node('button', {type: 'button', className: 'btn', textContent: 'Cancelar'});
        const form = node('form', {className: 'vl-item-fix'},
            node('h3', {textContent: 'Corregir «' + item.title + '»'}),
            field('Indicaciones (si cambias esto, se rediseñan las escenas)', instructions, f.instructions),
            field('Música', track, f.music),
            field('Modo', mode, f.mode),
            field('Color de marca', node('input', {type: 'color', name: 'accent'}), f.accent),
            field('Cómo se pronuncia la marca', node('input', {name: 'brand_say', maxLength: 40}), f.brand_say),
            field('Dirección del cierre', node('input', {name: 'brand_url', maxLength: 34}), f.brand_url),
            node('p', {className: 'vl-item-note', textContent: 'Se usa la misma voz, sin costo de voz. Para cambiar el guion hay que crear un video nuevo.'}),
            error,
            node('div', {className: 'vl-gen-actions'}, node('button', {type: 'submit', className: 'btn main'}, icon('fix'), 'Generar versión corregida'), cancel));
        const dialog = node('dialog', {className: 'vl-gen-dialog', ariaLabel: 'Corregir video'}, form);
        cancel.addEventListener('click', () => dialog.close());
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const button = form.querySelector('[type=submit]');
            button.disabled = true; error.textContent = '';
            try {
                items = (await call('onRevise', {id: item.id, ...Object.fromEntries(new FormData(form))})).items;
                dialog.close();
                note.textContent = 'Versión nueva en cola.';
                render(true);
                section.scrollIntoView({behavior: 'smooth'});
            } catch (err) { error.textContent = err.message; button.disabled = false; }
        });
        return dialog;
    }

    function tag(item) {
        const text = [TYPES[item.type].name, item.date, item.mode === 'turbo' ? 'Turbo' : '', item.ratio].filter(Boolean).join(' · ');
        return node('p', {className: 'vl-gen-tag'}, icon(TYPES[item.type].icon), text);
    }

    // En producción: a todo el ancho, con la etapa en la que va y el tiempo que lleva.
    function making(item, title) {
        const type = TYPES[item.type];
        const at = Math.max(0, type.steps.findIndex(s => s[0] === item.status));
        const stage = node('div', {className: 'vl-gen-stage'});
        const scene = item.status === 'queued' ? null : SCENES[item.status] || SCENES[{voice: 'voice', character: 'render'}[item.type] || item.type];
        if (scene) stage.innerHTML = scene; else stage.append(node('div', {className: 'g-wait'}, icon(type.icon)));
        stage.setAttribute('aria-hidden', 'true');
        const steps = node('ol', {className: 'vl-gen-steps'}, ...type.steps.map(([, name], i) => {
            const li = node('li', {className: i < at ? 'done' : i === at ? 'now' : ''}, node('span', {}, i < at ? icon('check') : String(i + 1)), name);
            if (i === at) li.setAttribute('aria-current', 'step');
            return li;
        }));
        const time = node('b', {className: 'vl-gen-time', textContent: elapsed(item)});
        time.dataset.key = item.key;
        const body = node('div', {className: 'vl-gen-body'}, tag(item), node('h3', {textContent: title}));
        if (item.prompt) body.append(node('p', {className: 'vl-gen-text', textContent: item.prompt}));
        body.append(node('p', {className: 'vl-gen-now', textContent: type.steps[at][2] + '…'}), steps,
            node('p', {className: 'vl-gen-clock'}, 'Lleva ', time, ' · suele tardar ' + type.takes + '. Puedes cerrar esta página: seguimos trabajando.'));
        return node('article', {className: 'vl-gen making', id: item.key}, stage, body);
    }

    function card(item) {
        const title = item.title || item.name || TYPES[item.type].name;
        if (item.running) return making(item, title);

        const stage = node('div', {className: 'vl-gen-stage'});
        const more = node('span', {className: 'g-more'});
        const body = node('div', {className: 'vl-gen-body'}, node('div', {className: 'vl-gen-top'}, tag(item), more), node('h3', {textContent: title}));
        const article = node('article', {className: 'vl-gen ' + item.type + (item.status === 'failed' ? ' failed' : ''), id: item.key}, stage, body);
        const actions = node('div', {className: 'vl-gen-actions'});

        if (item.status === 'failed') {
            stage.append(icon('alert'));
            body.append(node('p', {className: 'vl-gen-text', textContent: item.error || 'No se pudo generar.'}));
        } else if (item.url) {
            stage.append(node('video', {src: item.url, controls: true, playsInline: true, preload: 'metadata'}));
            actions.append(link('download', 'Descargar', item.url, {className: 'btn main', download: ''}));
        } else if (item.audio) {
            stage.append(icon('voice'), node('audio', {src: item.audio, controls: true, preload: 'none'}));
            actions.append(link('download', 'Descargar', item.audio, {className: 'btn main', download: '', title: 'Descargar MP3'}));
        } else if (item.concepts?.length) {
            const logo = item.type === 'logo';
            const image = node('img', {});
            const idea = node('p', {className: 'vl-gen-text'});
            const down = link('download', 'Descargar', '', {className: 'btn main', download: '', title: logo ? 'Descargar kit (SVG y PNG)' : 'Descargar PNG'});
            const fix = link('fix', 'Corregir', '');
            const open = logo ? null : node('a', {className: 'vl-gen-open', target: '_blank', rel: 'noopener', title: 'Ver en grande', ariaLabel: 'Ver en grande'}, icon('open'));
            const thumbs = item.concepts.map((c, i) => {
                const b = node('button', {type: 'button', ariaLabel: 'Ver opción ' + (i + 1) + ': ' + (c.name || c.title)}, node('img', {src: logo ? c.lockup : c.image, alt: '', loading: 'lazy'}));
                b.addEventListener('click', () => pick(i));
                return b;
            });
            const pick = i => {
                const c = item.concepts[i];
                image.src = logo ? c.lockup : c.image;
                image.alt = (logo ? 'Logo ' : 'Anuncio ') + (c.name || c.title);
                idea.textContent = [c.format, c.idea].filter(Boolean).join(' · ');
                idea.title = idea.textContent;
                down.href = logo ? c.kit : c.image;
                fix.href = (logo ? '/logos-ia' : '/ads-ia') + '?ajustar=' + item.id + '&concepto=' + c.index;
                if (open) open.href = c.image;
                thumbs.forEach((b, n) => b.setAttribute('aria-pressed', n === i));
            };
            stage.classList.toggle('dark', logo && item.theme === 'dark');
            stage.append(image);
            if (open) stage.append(open);
            if (thumbs.length > 1) body.prepend(node('div', {className: 'vl-gen-thumbs' + (logo && item.theme === 'dark' ? ' dark' : '')}, ...thumbs));
            body.append(idea);
            actions.append(down, fix);
            pick(0);
        }
        if (item.fix) {
            const dialog = fixDialog(item);
            const b = node('button', {type: 'button', className: 'btn'}, icon('fix'), 'Corregir');
            b.addEventListener('click', () => dialog.showModal());
            actions.append(b);
            article.append(dialog);
        }
        if (admin && item.type === 'video' && item.status === 'ready') {
            more.append(small('save', 'Guardar como estilo', async b => {
                const name = prompt('Nombre del estilo');
                if (!name) return;
                b.disabled = true;
                try { await call('onSavePreset', {id: item.id, name}); location.hash = 'estilos'; location.reload(); }
                catch (e) { alert(e.message); b.disabled = false; }
            }));
        }
        more.append(small('trash', 'Borrar', async b => {
            if (!confirm('¿Borrar «' + title + '» y sus archivos? No se puede deshacer.')) return;
            b.disabled = true;
            try { items = (await call('onDelete', {type: item.type, id: item.id})).items; render(); }
            catch (e) { alert(e.message); b.disabled = false; }
        }));
        if (actions.children.length) body.append(actions);
        return article;
    }

    // Solo se redibuja lo que cambió, para no cortar la reproducción de los demás.
    function render(all) {
        const old = new Map(Array.from(grid.children, n => [n.id, n]));
        // Lo que se está produciendo va primero.
        const nodes = [...items.filter(i => i.running), ...items.filter(i => !i.running)].map(item => {
            const state = item.status + '|' + (item.error || '');
            const before = old.get(item.key);
            let n = before;
            if (!n || all || n.dataset.state !== state) {
                n = card(item);
                n.dataset.state = state;
                if (before?.classList.contains('making') && item.status === 'ready') {
                    n.classList.add('fresh');
                    note.textContent = '«' + n.querySelector('h3').textContent + '» ya está listo.';
                }
            }
            n.hidden = !!filter && item.type !== filter;
            return n;
        });
        if (nodes.length !== grid.children.length || nodes.some((n, i) => n !== grid.children[i])) grid.replaceChildren(...nodes);
        empty.hidden = nodes.some(n => !n.hidden);
        clearTimeout(poll);
        if (items.some(i => i.running)) {
            poll = setTimeout(async () => {
                try { items = (await call('onItems', {})).items; } catch (e) { /* se reintenta */ }
                render();
            }, 8000);
        }
    }
    setInterval(() => grid.querySelectorAll('.vl-gen-time').forEach(n => {
        const item = items.find(i => i.key === n.dataset.key);
        if (item) n.textContent = elapsed(item);
    }), 1000);

    section.querySelectorAll('[data-filter]').forEach(b => {
        if (TYPES[b.dataset.filter]) b.prepend(icon(TYPES[b.dataset.filter].icon));
        b.addEventListener('click', () => {
            filter = b.dataset.filter;
            section.querySelectorAll('[data-filter]').forEach(n => n.setAttribute('aria-pressed', n === b));
            render();
        });
    });
    render(true);
    // Al llegar desde un formulario, a lo recién pedido.
    const target = location.hash && document.getElementById(location.hash.slice(1));
    if (target && target.classList.contains('vl-gen')) target.scrollIntoView();
})();

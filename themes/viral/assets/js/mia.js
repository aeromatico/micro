// Mia (partials/mia): conversa, bosqueja y propone valores para el formulario que tiene al lado.
// Los campos se leen de la página en cada mensaje, así que un formulario nuevo funciona sin tocar este archivo.
// El Markdown y el trato del texto son los del chat de Mia del panel (aero/help): todo se escapa antes de mostrarse.
(function () {
    const root = document.querySelector('.vl-mia');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';
    const card = JSON.parse(root.dataset.mia);
    const $ = s => root.querySelector(s);
    const thread = $('.vl-mia-thread'), tail = $('.vl-mia-tail'), feed = $('.vl-mia-feed'), list = $('.vl-mia-list');
    const input = $('textarea'), sendButton = $('.vl-mia-send'), plan = $('.vl-mia-plan');
    const starters = tail.firstElementChild;
    const work = root.closest('.vl-work');
    const STORE = 'vl-mia-' + card.area;
    const RESUME = 6 * 36e5; // después de 6 horas se ofrece retomar en vez de abrir solo
    let session = '', busy = false, resources = [], home = null;
    const by = new Map(); // clave del campo → quién puso su valor

    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };
    const squash = s => String(s || '').replace(/\s+/g, ' ').trim();

    /* ---------- Markdown mínimo y seguro ---------- */

    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    function inline(t) {
        return t.replace(/\[([^\]]+)\]\(((?:https?:\/\/|\/(?!\/))[^)\s]*)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>')
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[^*])\*([^*\s][^*]*)\*/g, '$1<em>$2</em>')
            .replace(/`([^`]+)`/g, '<code>$1</code>');
    }
    function md(text) {
        const out = [], open = [];
        const shut = n => { while (open.length > n) out.push('</' + open.pop() + '>'); };
        esc(text).split('\n').forEach(line => {
            if (!line.trim() || /^\s*(-{3,}|_{3,}|```.*)\s*$/.test(line)) return;
            if (/^\s*:::\s*bosquejo/i.test(line)) { shut(0); if (!out.sketch) { out.sketch = true; out.push('<div class="vl-mia-sketch">'); } return; }
            if (/^\s*:::\s*$/.test(line)) { shut(0); if (out.sketch) { out.sketch = false; out.push('</div>'); } return; }
            const li = /^(\s*)(?:[-*•]|(\d+)[.)])\s+(.*)$/.exec(line);
            if (li) {
                const tag = li[2] ? 'ol' : 'ul', depth = li[1].length > 1 && open.length ? 2 : 1;
                shut(depth);
                if (open[depth - 1] !== tag) { shut(depth - 1); out.push('<' + tag + '>'); open.push(tag); }
                out.push('<li' + (li[2] ? ' value="' + li[2] + '"' : '') + '>' + inline(li[3]));
                return;
            }
            shut(0);
            const title = /^#{1,5}\s+(.*)$/.exec(line);
            out.push(title ? '<h4>' + inline(title[1]) + '</h4>' : '<p>' + inline(line.trim()) + '</p>');
        });
        shut(0);
        if (out.sketch) out.push('</div>');
        return out.join('');
    }

    /* ---------- leer y llenar el formulario ---------- */

    // Datos personales, claves y archivos nunca salen de la página.
    const PRIVATE = /^(name|given-name|family-name|email|tel.*|.*password|one-time-code|street-address)$/;
    const SKIP = ['password', 'email', 'tel', 'file', 'hidden', 'submit', 'button', 'reset', 'search'];

    const form = () => (home && root.closest('dialog')?.querySelector('form')) || (root.dataset.form ? document.querySelector(root.dataset.form) : null);
    const keyOf = el => el.name || (el.closest('.vl-lib') ? '' : el.id);

    function controls() {
        const groups = new Map();
        form()?.querySelectorAll('input, select, textarea').forEach(el => {
            const key = keyOf(el);
            if (!key || root.contains(el) || SKIP.includes(el.type) || el.tabIndex < 0 || el.readOnly || el.inputMode === 'tel') return;
            if (PRIVATE.test(el.autocomplete || '') || !el.getClientRects().length) return;
            groups.has(key) ? groups.get(key).push(el) : groups.set(key, [el]);
        });
        return groups;
    }

    const labelOf = el => el.labels?.[0] || null;
    function own(label) {
        const copy = label.cloneNode(true);
        copy.querySelectorAll('input, select, textarea, small, output, button, svg').forEach(n => n.remove());
        return squash(copy.textContent);
    }
    // Lo que se lee en cada opción; si dos se leen igual (las muestras de tipografía), su valor.
    function optionTexts(els) {
        const texts = els.map(el => (labelOf(el) && own(labelOf(el))) || el.value);
        return new Set(texts).size === texts.length ? texts : els.map(el => el.value);
    }

    function read() {
        const fields = [];
        controls().forEach((els, key) => {
            const el = els[0], f = {key, by: by.get(key) || 'estilo', required: el.required};
            if (el.type === 'radio') {
                const usable = els.filter(e => !e.disabled), texts = optionTexts(usable);
                f.type = 'opciones';
                f.label = squash(el.closest('fieldset')?.querySelector('legend')?.textContent);
                f.options = texts;
                f.value = texts[usable.findIndex(e => e.checked)] || '';
            } else if (el.tagName === 'SELECT') {
                f.type = 'opciones';
                f.options = Array.from(el.options, o => squash(o.textContent));
                f.value = squash(el.selectedOptions[0]?.textContent);
            } else {
                f.type = {checkbox: 'casilla', number: 'número', range: 'número', color: 'color'}[el.type] || 'texto';
                f.value = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;
                if (el.maxLength > 0) f.max = el.maxLength;
            }
            f.label = f.label || (labelOf(el) && own(labelOf(el))) || el.getAttribute('aria-label') || key;
            fields.push(f);
        });
        return fields;
    }

    const fire = el => ['input', 'change'].forEach(type => el.dispatchEvent(new Event(type, {bubbles: true})));

    function set(els, value) {
        const el = els[0], same = t => squash(t).toLowerCase() === squash(value).toLowerCase();
        if (el.type === 'radio') {
            const usable = els.filter(e => !e.disabled), pick = usable[optionTexts(usable).findIndex(same)];
            if (!pick || pick.checked) return !!pick;
            pick.checked = true;
            fire(pick);
            return true;
        }
        if (el.tagName === 'SELECT') {
            const option = Array.from(el.options).find(o => same(o.textContent));
            if (!option) return false;
            el.value = option.value;
        } else if (el.type === 'checkbox') {
            el.checked = value === '1';
        } else {
            el.value = value;
        }
        fire(el);
        return true;
    }

    /** Pone valores en orden de aparición. Elegir un estilo reescribe otros campos: lo que ya había se respeta. */
    function fill(values, who) {
        const before = new Map(read().map(f => [f.key, f]));
        const done = [];
        // Dos vueltas: una opción puede mostrar campos que antes no estaban.
        for (let round = 0; round < 2; round++) {
            Array.from(controls().keys()).forEach(key => {
                const els = controls().get(key);
                if (els && key in values && !done.includes(key) && set(els, values[key])) done.push(key);
            });
        }
        if (who === 'mia') {
            const now = new Map(read().map(f => [f.key, f]));
            before.forEach((f, key) => {
                if (key in values || (f.by === 'estilo') || !now.has(key) || now.get(key).value === f.value) return;
                set(controls().get(key), f.value);
            });
        }
        done.forEach(key => {
            by.set(key, who);
            const target = controls().get(key)?.[0];
            const box = target && (target.type === 'radio' ? target.closest('fieldset') : target);
            if (box) { box.classList.remove('vl-mia-filled'); void box.offsetWidth; box.classList.add('vl-mia-filled'); }
        });
        return {done, before};
    }

    function undo(before) {
        const values = {};
        before.forEach((f, key) => { values[key] = f.value; });
        fill(values, 'estilo');
        before.forEach((f, key) => by.set(key, f.by));
    }

    /* ---------- conversación ---------- */

    const bottom = () => { feed.scrollTop = feed.scrollHeight; };
    const chips = labels => node('div', {className: 'vl-mia-chips'}, ...labels.map(l => {
        const b = node('button', {type: 'button', textContent: typeof l === 'string' ? l : l.label});
        if (typeof l !== 'string') { b.classList.add('alt'); b.onclick = e => { e.stopPropagation(); l.run(); }; }
        return b;
    }));

    function proposal(m) {
        if (!m.fields?.length || !form()) return '';
        const box = node('div', {className: 'vl-mia-fields'}, node('b', {textContent: 'Para tu formulario'}),
            node('dl', {}, ...m.fields.flatMap(f => [node('dt', {textContent: f.label.replace(/^\d+\s*·\s*/, '').replace(/\s*\(.*\)$/, '')}), node('dd', {textContent: f.value})])));
        const button = node('button', {type: 'button', className: 'vl-mia-apply', textContent: 'Poner en el formulario'});
        const status = node('span', {role: 'status'});
        let before = null;
        button.onclick = () => {
            if (before) {
                undo(before);
                before = null;
                button.textContent = 'Poner en el formulario';
                status.textContent = 'Volvió a como estaba.';
                return;
            }
            const result = fill(Object.fromEntries(m.fields.map(f => [f.key, f.value])), 'mia');
            if (!result.done.length) { status.textContent = 'Esos campos no están a la vista ahora.'; return; }
            before = result.before;
            button.textContent = 'Deshacer';
            status.textContent = 'Listo. Revísalo y ajusta lo que quieras.';
        };
        box.append(button, status);
        return box;
    }

    function bubble(m) {
        if (m.role === 'user') return node('div', {className: 'vl-mia-msg me', textContent: m.content});
        const body = node('div', {className: 'vl-mia-text'});
        body.innerHTML = md(m.content);
        return node('div', {className: 'vl-mia-msg' + (m.note ? ' note' : '')}, m.note ? node('small', {textContent: 'Sobre lo que acabas de cambiar'}) : '', body, proposal(m));
    }

    function pin() {
        const sketches = thread.querySelectorAll('.vl-mia-sketch'), last = sketches[sketches.length - 1];
        plan.hidden = !last;
        if (last) plan.querySelector('div').innerHTML = last.innerHTML;
    }

    function start() {
        root.classList.add('on');
        $('.vl-mia-new').hidden = $('.vl-mia-projects').hidden = false;
        if (card.dock && work && !work.classList.contains('docked')) {
            work.classList.add('docked');
            document.querySelector('.vl-cast')?.classList.add('vl-has-mia');
        }
        // En escritorio el proyecto sigue en la columna; el flotante se cierra.
        if (column()) float(false);
        sync();
    }

    function remember() {
        try { session ? localStorage.setItem(STORE, JSON.stringify({id: session, at: Date.now()})) : localStorage.removeItem(STORE); } catch (e) { /* sin almacenamiento no se retoma sola */ }
    }

    async function stream(payload, onText) {
        const res = await fetch('/viral/mia', {
            method: 'POST', credentials: 'same-origin', body: JSON.stringify(payload),
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/event-stream'},
        });
        if (!res.ok || !res.body) throw new Error(res.status === 419 ? 'La página estuvo abierta mucho tiempo. Recárgala para seguir.' : res.status === 429 ? 'Vas muy rápido. Espera un momento.' : 'No pude responder. Inténtalo de nuevo.');
        const reader = res.body.getReader(), decoder = new TextDecoder();
        let buffer = '', text = '';
        for (;;) {
            const {value, done} = await reader.read();
            buffer += decoder.decode(value || new Uint8Array(), {stream: !done});
            let end;
            while ((end = buffer.indexOf('\n\n')) >= 0) {
                const line = buffer.slice(0, end);
                buffer = buffer.slice(end + 2);
                if (!line.startsWith('data: ')) continue;
                const data = JSON.parse(line.slice(6));
                if (data.error) throw new Error(data.error);
                if ('done' in data) return data.done;
                text = 'text' in data ? data.text : text + data.add;
                onText?.(text);
            }
            if (done) throw new Error('Se cortó la conexión. Inténtalo de nuevo.');
        }
    }

    function about() {
        const parts = ['Página: ' + document.title];
        const adjusting = form()?.querySelector('.vl-logo-adjusting:not([hidden]) span');
        if (adjusting) parts.push('Está en modo cambios. ' + squash(adjusting.textContent));
        const profile = home && root.closest('dialog')?.querySelector('h2');
        if (profile) parts.push('Perfil abierto: ' + squash(profile.textContent));
        const pressed = Array.from(form()?.querySelectorAll('[role=group] [aria-pressed=true]') || []).filter(b => b.getClientRects().length).map(b => squash(b.innerText));
        if (pressed.length) parts.push('Eligió con botones: ' + pressed.join('; '));
        if (root.dataset.about) parts.push(Array.from(document.querySelectorAll(root.dataset.about), n => squash(n.textContent)).join(' · '));
        return parts.join('\n').slice(0, 2500);
    }

    const payload = extra => ({
        area: card.area, session, fields: read(), note: about(),
        resources: resources.map(a => ({name: a.name, kind: a.kind, role: a.role, description: a.description, seen: a.seen})), ...extra,
    });

    async function send(text) {
        text = String(text || '').trim();
        if (!text || busy) return;
        busy = true;
        sendButton.disabled = true;
        clearTimeout(watchTimer);
        changed.clear();
        start();
        showList(false);
        const mine = bubble({role: 'user', content: text});
        const live = node('div', {className: 'vl-mia-msg'}, node('div', {className: 'vl-mia-dots', ariaLabel: 'Mia está pensando'}, node('i'), node('i'), node('i')));
        thread.append(mine, live);
        tail.textContent = '';
        input.value = '';
        grow();
        bottom();
        // La conversación entera a la vista: al acoplarse o en el celular suele quedar cortada.
        const box = root.getBoundingClientRect();
        if (!floating() && (box.top < 0 || box.bottom > innerHeight)) root.scrollIntoView({behavior: 'smooth', block: 'start'});
        try {
            const done = await stream(payload({message: text}), partial => {
                const stick = feed.scrollHeight - feed.scrollTop - feed.clientHeight < 90;
                live.innerHTML = '<div class="vl-mia-text">' + md(partial) + '</div>';
                // Sigue la escritura sin pasar del comienzo del mensaje.
                if (stick) feed.scrollTop = Math.min(feed.scrollHeight, live.offsetTop - feed.offsetTop - 8);
            });
            session = done.session;
            remember();
            const final = bubble(done.message);
            live.replaceWith(final);
            tail.replaceChildren(chips(done.message.options));
            pin();
            feed.scrollTop = Math.min(feed.scrollHeight, mine.offsetTop - feed.offsetTop - 8);
        } catch (e) {
            live.remove();
            mine.remove();
            input.value = input.value || text;
            grow();
            tail.replaceChildren(node('p', {className: 'vl-mia-error', role: 'alert', textContent: e.message}), chips([{label: 'Reintentar', run: () => send(input.value)}]));
            bottom();
        }
        busy = false;
        sendButton.disabled = false;
    }

    /* ---------- opina sobre lo que se va llenando ---------- */

    let watchTimer = null, lastNote = 0, notes = 0;
    const changed = new Set();

    /* ---------- flotante: en todo el sitio, salvo mientras la columna está acoplada ---------- */

    const wide = matchMedia('(min-width:1080px)');
    const column = () => wide.matches && !!work?.classList.contains('docked');
    const floating = () => root.classList.contains('float');
    const closeButton = $('.vl-mia-close');
    let seen = false;
    const beacon = node('button', {type: 'button', className: 'vl-mia-beacon', ariaLabel: 'Conversar con Mia', title: 'Conversar con Mia'});
    beacon.setAttribute('aria-controls', 'vl-mia');
    beacon.append(root.querySelector('.vl-mia-face').cloneNode(true));
    document.body.append(beacon);

    function float(on, focus) {
        on = on && !column();
        root.classList.toggle('float', on);
        closeButton.hidden = !on;
        sync();
        if (on) { beacon.classList.remove('news'); bottom(); if (focus && wide.matches) input.focus(); }
        else if (focus) beacon.focus();
    }
    function sync() {
        beacon.hidden = floating() || column();
        beacon.setAttribute('aria-expanded', String(floating()));
    }
    beacon.onclick = () => float(true, true);
    closeButton.onclick = () => float(false, true);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && floating() && !root.closest('dialog')) float(false, true); });
    wide.addEventListener('change', () => float(floating()));
    new IntersectionObserver(([e]) => { seen = e.isIntersecting; if (seen) beacon.classList.remove('news'); }).observe(root);
    sync();

    async function watch() {
        if (busy || !session || !changed.size || document.hidden) return;
        const wait = lastNote + 25000 - Date.now();
        if (wait > 0) { watchTimer = setTimeout(watch, wait); return; }
        const labels = read().filter(f => changed.has(f.key)).map(f => f.label);
        changed.clear();
        if (!labels.length) return;
        lastNote = Date.now();
        notes++;
        busy = true;
        try {
            const done = await stream(payload({watch: labels}));
            if (done) {
                const stick = feed.scrollHeight - feed.scrollTop - feed.clientHeight < 90;
                thread.append(bubble(done.message));
                tail.replaceChildren(chips(done.message.options));
                pin();
                if (stick) bottom();
                if (!seen) beacon.classList.add('news');
            }
        } catch (e) { /* una opinión que no llega no interrumpe a nadie */ }
        busy = false;
        if (changed.size) { clearTimeout(watchTimer); watchTimer = setTimeout(watch, 5000); }
    }

    function touched(e) {
        const el = e.target;
        if (!e.isTrusted || root.contains(el) || !el.matches?.('input, select, textarea') || !form()?.contains(el)) return;
        const key = keyOf(el);
        if (!key) return;
        by.set(key, 'persona');
        if (!card.dock || !session || notes >= 15) return;
        changed.add(key);
        clearTimeout(watchTimer);
        // Mientras escribe se espera a que haga una pausa.
        watchTimer = setTimeout(watch, 5000);
    }
    document.addEventListener('input', touched);
    document.addEventListener('change', touched);
    document.addEventListener('viral:library', e => { resources = e.detail.assets; });

    /* ---------- proyectos ---------- */

    async function call(handler, data) {
        const body = new FormData();
        Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': root.dataset.alias + '::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) throw new Error(json.__ajax?.message || 'No se pudo completar. Recarga la página.');
        return json;
    }

    function showList(on) {
        list.hidden = !on;
        feed.hidden = on;
        $('.vl-mia-projects').textContent = on ? 'Volver' : 'Proyectos';
    }

    function paintList(projects) {
        list.replaceChildren(...(projects.length ? projects.map(p => {
            const open = node('button', {type: 'button', className: 'vl-mia-open'}, node('b', {textContent: p.title}), node('small', {textContent: p.date}));
            open.onclick = () => openProject(p.id).catch(fail);
            const remove = node('button', {type: 'button', textContent: 'Borrar', ariaLabel: 'Borrar ' + p.title});
            remove.onclick = async () => {
                if (!confirm('¿Borrar la conversación «' + p.title + '»?')) return;
                try {
                    paintList((await call('onRemove', {id: p.id})).projects);
                    if (p.id === session) fresh(true);
                } catch (e) { fail(e); }
            };
            return node('div', {}, open, remove);
        }) : [node('p', {textContent: 'Todavía no tienes proyectos aquí.'})]));
    }

    const fail = e => list.replaceChildren(node('p', {className: 'vl-mia-error', role: 'alert', textContent: e.message}));

    function fresh(keepList) {
        session = '';
        remember();
        thread.textContent = '';
        tail.replaceChildren(starters);
        pin();
        if (!keepList) { showList(false); input.focus(); }
    }

    async function openProject(id) {
        const {project} = await call('onOpen', {id});
        session = project.id;
        remember();
        start();
        showList(false);
        thread.replaceChildren(...project.messages.map(bubble));
        const last = project.messages[project.messages.length - 1];
        tail.replaceChildren(chips(last?.options || []));
        // El formulario se perdió al salir de la página: se puede recuperar.
        const now = Object.fromEntries(read().map(f => [f.key, f.value]));
        const lost = Object.entries(project.form).filter(([key, value]) => key in now && now[key] !== value);
        if (lost.length) {
            const back = chips([{label: 'Recuperar lo que tenía el formulario', run: () => { fill(Object.fromEntries(lost), 'persona'); back.remove(); }}]);
            tail.prepend(back);
        }
        pin();
        bottom();
    }

    $('.vl-mia-projects').onclick = () => {
        if (!list.hidden) { showList(false); return; }
        list.replaceChildren(node('p', {textContent: 'Cargando…'}));
        showList(true);
        call('onProjects').then(r => paintList(r.projects)).catch(fail);
    };
    $('.vl-mia-new').onclick = () => { if (!busy) fresh(); };

    /* ---------- escribir ---------- */

    function grow() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight + 4, 140) + 'px';
    }
    input.addEventListener('input', grow);
    input.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(input.value); }
    });
    sendButton.onclick = () => send(input.value);
    tail.addEventListener('click', e => { const b = e.target.closest('.vl-mia-chips button:not(.alt)'); if (b) send(b.textContent); });

    // Cuando el formulario vive en una ventana, Mia se muda a su cabeza y vuelve al cerrarla.
    if (root.dataset.dialogs) {
        const place = document.createComment('mia');
        root.after(place);
        document.querySelectorAll(root.dataset.dialogs).forEach(dialog => new MutationObserver(() => {
            if (dialog.open) { float(false); home = place; dialog.querySelector('form').before(root); }
            else if (root.closest('dialog') === dialog) { place.before(root); home = null; }
        }).observe(dialog, {attributes: true, attributeFilter: ['open']}));
    }

    let saved = null;
    try { saved = JSON.parse(localStorage.getItem(STORE) || 'null'); } catch (e) { /* nada guardado */ }
    if (saved?.id) {
        if (Date.now() - saved.at < RESUME) openProject(saved.id).catch(() => { session = ''; remember(); });
        else starters.prepend(...chips([{label: 'Retomar mi último proyecto', run: () => openProject(saved.id).catch(() => { fresh(); })}]).children);
    }
})();

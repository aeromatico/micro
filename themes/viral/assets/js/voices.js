// Voces IA (/voces-ia): escuchar muestras, generar audio y (administrador) elegir voces de Fish Audio.
(function () {
    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };

    async function call(handler, data) {
        const body = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralVoices::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    // Un solo reproductor para las muestras.
    const player = new Audio();
    let playing = null;
    const stop = () => { player.pause(); if (playing) playing.textContent = '▶'; playing = null; };
    player.addEventListener('ended', stop);
    function play(button, src) {
        if (playing === button) return stop();
        stop();
        player.src = src;
        playing = button;
        button.textContent = '■';
        player.play().catch(stop);
    }

    const form = document.getElementById('vl-voice-form');
    if (form) {
        const status = form.querySelector('.vl-video-status');
        const generate = form.querySelector('.vl-generate');
        const result = form.querySelector('.vl-voice-result');
        const search = form.querySelector('.vl-voice-search');
        const count = form.querySelector('.vl-voice-count');
        let kind = '';

        form.elements.text.addEventListener('input', () => {
            count.textContent = form.elements.text.value.length + ' / ' + form.elements.text.maxLength;
        });
        function filter() {
            const q = search.value.trim().toLowerCase();
            let shown = 0;
            form.querySelectorAll('.vl-voice').forEach(n => {
                n.hidden = (!!kind && n.dataset.kind !== kind) || !n.dataset.name.includes(q);
                if (!n.hidden) shown++;
            });
            form.querySelector('.vl-vid-empty').hidden = shown > 0;
        }
        search.addEventListener('input', filter);

        // Cada voz muestra solo los controles que su modelo respeta.
        const tune = form.querySelector('.vl-voice-tune');
        const expression = form.elements.expression;
        let provider = '';
        function controls() {
            const voice = form.querySelector('input[name=voice]:checked');
            if (!voice) return;
            const next = voice.value.startsWith('fish:') ? 'fish' : 'eleven';
            // Cada proveedor parte de su valor normal.
            if (next !== provider) { provider = next; expression.value = next === 'fish' ? 0.7 : 0.5; }
            const classic = provider === 'eleven' && form.elements.engine.value === 'classic';
            tune.hidden = false;
            tune.querySelectorAll('[data-for]').forEach(n => {
                const list = n.dataset.for.split(' ');
                n.hidden = !(list.includes(provider) || (classic && list.includes('classic')));
            });
            form.querySelectorAll('[data-tags]').forEach(n => { n.hidden = classic || n.dataset.tags !== provider; });
            tune.querySelectorAll('input[type=range]').forEach(i => { i.parentNode.querySelector('output').textContent = i.value; });
        }
        form.querySelectorAll('input[name=voice], input[name=engine]').forEach(n => n.addEventListener('change', controls));
        tune.addEventListener('input', e => { if (e.target.type === 'range') e.target.parentNode.querySelector('output').textContent = e.target.value; });
        form.querySelectorAll('[data-tag]').forEach(b => b.addEventListener('click', () => {
            const t = form.elements.text;
            const insert = b.dataset.tag + ' ';
            if (t.value.length + insert.length > t.maxLength) return;
            t.setRangeText(insert, t.selectionStart, t.selectionEnd, 'end');
            t.focus();
            t.dispatchEvent(new Event('input'));
        }));
        controls();
        form.querySelectorAll('[data-kind].btn').forEach(b => b.addEventListener('click', () => {
            kind = b.dataset.kind;
            form.querySelectorAll('[data-kind].btn').forEach(n => n.setAttribute('aria-pressed', n === b));
            filter();
        }));
        form.querySelectorAll('.vl-voice-play').forEach(b => b.addEventListener('click', () => play(b, b.dataset.src)));

        generate.addEventListener('click', async () => {
            if (!form.reportValidity()) return;
            stop();
            generate.disabled = true;
            status.textContent = 'Generando…';
            try {
                const {audio, balance, needsAccount} = await call('onCreate', new FormData(form));
                if (needsAccount) {
                    status.textContent = '';
                    window.viralAccount.open(() => generate.click());
                } else {
                    status.textContent = '';
                    result.hidden = false;
                    result.querySelector('b').textContent = audio.title;
                    result.querySelector('audio').src = audio.audio;
                    result.querySelector('a[download]').href = audio.audio;
                    const left = form.querySelector('.vl-voice-balance');
                    if (left && balance !== null) left.textContent = balance;
                    result.querySelector('audio').play().catch(() => {});
                }
            } catch (e) {
                status.textContent = e.message;
            }
            generate.disabled = false;
        });
    }

    const admin = document.querySelector('.vl-voice-admin');
    if (!admin) return;
    const note = admin.querySelector('.vl-video-status');
    const q = document.getElementById('fish-q');
    const results = document.getElementById('fish-results');
    const more = document.getElementById('fish-more');
    let page = 1;

    async function add(reference, kind, button) {
        button.disabled = true;
        note.textContent = 'Agregando…';
        try {
            const voice = await call('onAddFish', {reference, kind});
            note.textContent = '«' + voice.name + '» quedó como ' + (voice.kind === 'character' ? 'personaje' : 'nativa') + '. Recarga para verla arriba.';
            button.textContent = 'Agregada';
        } catch (e) {
            note.textContent = e.message;
            button.disabled = false;
        }
    }

    function card(v) {
        const actions = node('div', {className: 'vl-item-actions'});
        const button = (text, run) => { const b = node('button', {type: 'button', className: 'btn', textContent: text}); b.addEventListener('click', () => run(b)); actions.append(b); };
        if (v.sample) button('▶', b => play(b, v.sample));
        button(v.added === 'native' ? 'Ya es nativa' : 'Agregar como nativa', b => add(v.id, 'native', b));
        button(v.added === 'character' ? 'Ya es personaje' : 'Agregar como personaje', b => add(v.id, 'character', b));
        return node('article', {className: 'vl-item'}, node('h3', {textContent: v.name}),
            node('p', {textContent: [v.author && 'de ' + v.author, v.uses.toLocaleString('es') + ' usos', v.description].filter(Boolean).join(' · ')}),
            actions);
    }

    async function find(next) {
        const value = q.value.trim();
        const id = value.match(/[a-f0-9]{32}/);
        note.textContent = 'Buscando…';
        more.hidden = true;
        try {
            if (id) {
                results.replaceChildren(card({id: id[0], name: 'Voz ' + id[0], uses: 0}));
                note.textContent = '';
                return;
            }
            const data = await call('onSearchFish', {q: value, page: next});
            page = next;
            const cards = data.items.map(card);
            if (next === 1) results.replaceChildren(...cards); else results.append(...cards);
            note.textContent = results.children.length ? '' : 'Sin resultados.';
            more.hidden = !data.items.length || results.children.length >= data.total;
        } catch (e) {
            note.textContent = e.message;
        }
    }

    document.getElementById('fish-search').addEventListener('click', () => find(1));
    q.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); find(1); } });
    more.addEventListener('click', () => find(page + 1));

    admin.querySelectorAll('[data-move]').forEach(b => b.addEventListener('click', async () => {
        b.disabled = true;
        try { await call('onAddFish', {reference: b.dataset.move, kind: b.dataset.to}); location.reload(); }
        catch (e) { note.textContent = e.message; b.disabled = false; }
    }));
    admin.querySelectorAll('[data-remove]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('¿Quitar «' + b.dataset.name + '» del catálogo?')) return;
        try { await call('onRemoveFish', {id: b.dataset.remove}); b.closest('li').remove(); }
        catch (e) { note.textContent = e.message; }
    }));
})();

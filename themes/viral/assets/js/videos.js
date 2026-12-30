// Videos IA (/videos-ia): formulario público; la cuenta se pide al generar. El servidor comprueba todo.
(function () {
    const form = document.getElementById('vl-vid');
    if (!form) return;
    const el = form.elements;
    const status = form.querySelector('.vl-video-status');
    async function call(handler, body) {
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralVideos::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function node(tag, props) {
        return Object.assign(document.createElement(tag), props);
    }

    const count = form.querySelector('.vl-count');
    const updateCount = () => {
        const words = el.script.value.trim().split(/\s+/).filter(Boolean).length;
        count.textContent = el.script.value.length + ' / ' + el.script.maxLength + ' caracteres · aprox. ' + Math.ceil(words / 2.3 + 4) + ' s de video';
    };
    el.script.addEventListener('input', updateCount);

    const example = form.querySelector('.vl-vid-example');
    function showExample(url) {
        const player = example.querySelector('video');
        example.hidden = !url;
        if (player.getAttribute('src') === (url || null)) return;
        player.pause();
        if (url) {
            player.poster = url.replace(/\.mp4$/, '.jpg');
            player.src = url;
        } else {
            player.removeAttribute('src');
        }
    }

    function addVoice(select, id, name) {
        if (id && !select.querySelector('option[value="' + CSS.escape(id) + '"]')) {
            select.append(node('option', {value: id, textContent: name || 'Voz de la plantilla'}));
        }
    }

    // Un ID de Fish Audio pegado a mano se agrega a la lista y queda elegido.
    form.querySelectorAll('.vl-vid-fish').forEach(input => input.addEventListener('input', () => {
        const id = input.value.trim().toLowerCase();
        if (!/^[a-f0-9]{32}$/.test(id)) return;
        const select = el[input.dataset.for];
        addVoice(select, 'fish:' + id, 'Fish Audio ' + id.slice(0, 6));
        select.value = 'fish:' + id;
    }));

    const info = document.querySelector('.vl-vid-info');
    document.querySelector('.vl-vid-info-open').addEventListener('click', () => { info.showModal(); info.scrollTop = 0; });
    info.querySelector('.vl-vid-info-close').addEventListener('click', () => info.close());

    function apply(radio) {
        showExample(radio.dataset.example);
        const preset = JSON.parse(radio.dataset.preset || '{}');
        const brand = preset.brand || {};
        el.script.value = preset.script || '';
        el.brand_name.value = brand.name || '';
        el.brand_say.value = brand.say || '';
        el.brand_url.value = brand.url || '';
        el.accent.value = brand.accent || '#6ee7b7';
        el.instructions.value = preset.instructions || '';
        el.music.value = preset.music || '';
        el.sfx.value = preset.sfx === false ? '0' : '1';
        el.layout.value = preset.layout || '';
        if (preset.voice_id && !el.voice.querySelector('option[value="' + CSS.escape(preset.voice_id) + '"]')) {
            el.voice.append(node('option', {value: preset.voice_id, textContent: preset.voice_name || 'Voz de la plantilla'}));
        }
        el.voice.value = preset.voice_id || '';
        addVoice(el.voice2, preset.voice2_id, preset.voice2_name);
        el.voice2.value = preset.voice2_id || '';
        form.querySelectorAll('.vl-vid-fish').forEach(input => { input.value = ''; });
        updateCount();
    }

    form.querySelectorAll('input[name="preset"]').forEach(radio => radio.addEventListener('change', () => apply(radio)));
    // Desde «Estilos» del panel llega con el estilo elegido.
    const wanted = new URLSearchParams(location.search).get('estilo');
    const chosen = wanted && form.querySelector('input[name="preset"][value="' + CSS.escape(wanted) + '"]');
    if (chosen) chosen.checked = true;
    apply(form.querySelector('input[name="preset"]:checked'));

    const audio = form.querySelector('audio');
    form.querySelector('.vl-vid-listen').addEventListener('click', () => {
        const preview = el.voice.selectedOptions[0].dataset.preview;
        if (!preview) { status.textContent = 'Esta voz no tiene muestra.'; return; }
        audio.src = preview;
        audio.hidden = false;
        audio.play().catch(() => {});
    });

    // Que se sepa antes de generar si los recursos van a salir.
    let shown = 0;
    const uses = form.querySelector('.vl-vid-uses');
    function syncUses() {
        const radio = form.querySelector('input[name="preset"]:checked');
        const textOnly = JSON.parse(radio.dataset.preset || '{}').look === 'tipografia' && el.layout.value !== 'split';
        uses.textContent = !shown ? '' : textOnly
            ? 'Este estilo es solo texto y no muestra tus recursos: elige otro estilo o la pantalla dividida.'
            : shown === 1 ? 'Vamos a usar tu recurso.' : 'Vamos a usar tus ' + shown + ' recursos.';
    }
    form.addEventListener('viral:library', e => {
        shown = e.detail.assets.filter(a => ['image', 'video'].includes(a.kind) && !['logo', 'reference'].includes(a.role)).length;
        syncUses();
    });
    form.addEventListener('change', syncUses);

    const generate = form.querySelector('.vl-generate');

    generate.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        if (!el.voice.value) { status.textContent = 'Elige una voz.'; return; }
        generate.disabled = true;
        status.textContent = 'Enviando…';
        try {
            await window.viralLibraryReady?.();
            const {video, needsAccount, needsCredits} = await call('onCreate', new FormData(form));
            if (needsAccount) {
                generate.disabled = false;
                status.textContent = '';
                window.viralAccount.open(() => generate.click());
                return;
            }
            if (needsCredits) {
                generate.disabled = false;
                status.textContent = needsCredits + ' ';
                // En otra pestaña para no perder lo escrito.
                status.append(node('a', {href: '/creditos', target: '_blank', textContent: 'Recargar'}));
                return;
            }
            location.href = '/panel#video-' + video.id;
            return;
        } catch (e) {
            status.textContent = e.message;
        }
        generate.disabled = false;
    });
})();

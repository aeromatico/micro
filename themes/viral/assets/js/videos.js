// Videos IA (/videos): solo administrador; el servidor lo vuelve a comprobar.
(function () {
    const form = document.getElementById('vl-vid');
    if (!form) return;
    const el = form.elements;
    const status = form.querySelector('.vl-video-status');
    const list = document.querySelector('.vl-vid-list ul');
    const LABELS = {queued: 'En cola', voice: 'Grabando la voz', storyboard: 'Diseñando las escenas', render: 'Renderizando (unos 5 minutos)', ready: 'Listo', failed: 'Falló'};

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

    function data(values) {
        const body = new FormData();
        Object.entries(values).forEach(([k, v]) => body.append(k, v));
        return body;
    }

    function node(tag, props) {
        return Object.assign(document.createElement(tag), props);
    }

    function paint(li, video) {
        li.textContent = '';
        li.append(node('b', {textContent: video.title}), node('span', {textContent: video.date + ' · ' + (LABELS[video.status] || video.status) + (video.error ? ': ' + video.error : '')}));
        if (video.url) {
            const save = node('button', {type: 'button', className: 'btn vl-vid-save', textContent: 'Guardar como plantilla'});
            save.addEventListener('click', async () => {
                const name = prompt('Nombre de la plantilla');
                if (!name) return;
                save.disabled = true;
                try {
                    await call('onSavePreset', data({video_id: video.id, name}));
                    location.reload();
                } catch (e) {
                    alert(e.message);
                    save.disabled = false;
                }
            });
            li.append(node('video', {src: video.url, controls: true, playsInline: true, preload: 'metadata'}), node('a', {href: video.url, download: '', textContent: 'Descargar'}), save);
        }
    }

    function watch(li, video) {
        if (['ready', 'failed'].includes(video.status)) return;
        setTimeout(async () => {
            try {
                const next = (await call('onStatus', data({video_id: video.id}))).video;
                if (next.status !== video.status) paint(li, next);
                video = next;
            } catch (e) { /* se reintenta en la siguiente vuelta */ }
            watch(li, video);
        }, 10000);
    }

    list.querySelectorAll('li').forEach(li => {
        const video = JSON.parse(li.dataset.video);
        paint(li, video);
        watch(li, video);
    });

    const count = form.querySelector('.vl-count');
    const updateCount = () => {
        const words = el.script.value.trim().split(/\s+/).filter(Boolean).length;
        count.textContent = el.script.value.length + ' / ' + el.script.maxLength + ' caracteres · aprox. ' + Math.ceil(words / 2.3 + 4) + ' s de video';
    };
    el.script.addEventListener('input', updateCount);

    function apply(radio) {
        const preset = JSON.parse(radio.dataset.preset || '{}');
        const brand = preset.brand || {};
        el.script.value = preset.script || '';
        el.brand_name.value = brand.name || '';
        el.brand_say.value = brand.say || '';
        el.brand_url.value = brand.url || '';
        el.accent.value = brand.accent || '#6ee7b7';
        el.instructions.value = preset.instructions || '';
        el.music.value = preset.music || '';
        if (preset.voice_id && !el.voice.querySelector('option[value="' + CSS.escape(preset.voice_id) + '"]')) {
            el.voice.append(node('option', {value: preset.voice_id, textContent: preset.voice_name || 'Voz de la plantilla'}));
        }
        el.voice.value = preset.voice_id || '';
        updateCount();
    }

    form.querySelectorAll('input[name="preset"]').forEach(radio => radio.addEventListener('change', () => apply(radio)));
    apply(form.querySelector('input[name="preset"]:checked'));

    const audio = form.querySelector('audio');
    form.querySelector('.vl-vid-listen').addEventListener('click', () => {
        const preview = el.voice.selectedOptions[0].dataset.preview;
        if (!preview) { status.textContent = 'Esta voz no tiene muestra.'; return; }
        audio.src = preview;
        audio.hidden = false;
        audio.play().catch(() => {});
    });

    const generate = form.querySelector('.vl-generate');
    generate.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        if (!el.voice.value) { status.textContent = 'Elige una voz.'; return; }
        if (!confirm('Se generará el video y se gastará saldo de ElevenLabs y de IA. ¿Continuar?')) return;
        generate.disabled = true;
        status.textContent = 'Enviando…';
        try {
            const {video} = await call('onCreate', new FormData(form));
            const li = document.createElement('li');
            paint(li, video);
            list.prepend(li);
            watch(li, video);
            status.textContent = 'Video en cola. Puedes cerrar la página: seguirá produciéndose.';
        } catch (e) {
            status.textContent = e.message;
        }
        generate.disabled = false;
    });
})();

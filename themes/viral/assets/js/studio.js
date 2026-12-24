// Probar voces y generar videos en /personajes (solo administrador; el servidor lo vuelve a comprobar).
(function () {
    async function call(handler, data) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralCharacters::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    const LABELS = {queued: 'En cola', producing: 'Produciendo (tarda unos minutos)', ready: 'Listo', failed: 'Falló'};

    function paint(li, video) {
        li.dataset.status = video.status;
        li.textContent = video.date + ' · ' + video.excerpt + ' — ' + (LABELS[video.status] || video.status);
        if (video.error) li.append(': ' + video.error);
        if (video.url) {
            const player = document.createElement('video');
            Object.assign(player, {src: video.url, controls: true, playsInline: true, preload: 'metadata'});
            const link = document.createElement('a');
            Object.assign(link, {href: video.url, download: '', textContent: 'Descargar'});
            li.append(player, link);
        }
    }

    function watch(li) {
        if (!['queued', 'producing'].includes(li.dataset.status)) return;
        setTimeout(async () => {
            try {
                const {video} = await call('onVideoStatus', {video_id: li.dataset.video});
                if (video.status !== li.dataset.status) paint(li, video);
            } catch (e) { /* se reintenta en la siguiente vuelta */ }
            watch(li);
        }, 15000);
    }

    document.querySelectorAll('.vl-video-form').forEach(form => {
        const audio = form.querySelector('.vl-voice-test audio');
        if (!audio) return;
        const status = form.querySelector('.vl-video-status');
        const list = form.querySelector('.vl-results ul');
        const script = form.elements.script;
        const count = form.querySelector('.vl-count');
        const data = () => {
            const out = Object.fromEntries(new FormData(form));
            if (out.background !== 'image') delete out.background_image;
            out.character_id = form.dataset.character;
            return out;
        };

        list.querySelectorAll('li').forEach(li => {
            const [date, ...rest] = li.dataset.label.split(' · ');
            paint(li, {status: li.dataset.status, url: li.dataset.url, error: li.dataset.error, date, excerpt: rest.join(' · ')});
            watch(li);
        });

        const updateCount = () => {
            const words = script.value.trim().split(/\s+/).filter(Boolean).length;
            count.textContent = script.value.length + ' / ' + script.maxLength + ' caracteres · aprox. ' + Math.ceil(words / 2.5) + ' s';
        };
        script.addEventListener('input', updateCount);
        updateCount();

        function play(src) {
            audio.src = src;
            audio.hidden = false;
            audio.play().catch(() => {});
        }

        async function busy(button, task) {
            button.disabled = true;
            status.textContent = 'Un momento…';
            try {
                await task();
            } catch (e) {
                status.textContent = e.message;
            }
            button.disabled = false;
        }

        form.querySelector('.vl-voice-sample').addEventListener('click', e => busy(e.currentTarget, async () => {
            const preview = form.elements.voice.selectedOptions[0].dataset.preview;
            if (preview) play(preview);
            else play((await call('onVoiceSample', {character_id: form.dataset.character, voice: form.elements.voice.value, look_id: form.elements.look_id.value})).audio);
            status.textContent = '';
        }));

        form.querySelector('.vl-voice-script').addEventListener('click', e => busy(e.currentTarget, async () => {
            if (!form.elements.voice.value) throw new Error('Con la voz predeterminada solo hay muestra; elige una voz de ElevenLabs para probar tu guion.');
            play((await call('onVoiceSample', data())).audio);
            status.textContent = 'Muestra de los primeros 250 caracteres.';
        }));

        const generate = form.querySelector('.vl-generate');
        generate.addEventListener('click', () => {
            if (!script.value.trim()) { status.textContent = 'Escribe el guion del video.'; return; }
            if (form.elements.background.value === 'image' && !form.elements.background_image.files.length) { status.textContent = 'Elige una imagen de fondo.'; return; }
            if (!confirm('Se generará un video de ' + form.dataset.name + ' y se descontará saldo de HeyGen. ¿Continuar?')) return;
            busy(generate, async () => {
                const {video} = await call('onGenerate', data());
                const li = document.createElement('li');
                li.dataset.video = video.id;
                paint(li, video);
                list.prepend(li);
                watch(li);
                status.textContent = 'Video en cola. Puedes cerrar la página: seguirá produciéndose.';
            });
        });
    });
})();

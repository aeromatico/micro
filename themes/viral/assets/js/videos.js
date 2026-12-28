// Videos IA (/videos-ia): formulario público; la cuenta se pide al generar. El servidor comprueba todo.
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
            li.append(node('video', {src: video.url, controls: true, playsInline: true, preload: 'metadata'}), node('a', {href: video.url, download: '', textContent: 'Descargar'}));
        }
        if (video.url && window.viralAdmin) {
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
            li.append(save);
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

    // ── recursos: se guardan aquí y se mandan al generar ──
    const picker = document.getElementById('vid-resources');
    const drop = form.querySelector('.vl-drop');
    const files = form.querySelector('.vl-files');
    let resources = [];

    function renderFiles() {
        files.textContent = '';
        resources.forEach((item, i) => {
            const video = item.file.type.startsWith('video/');
            const thumb = node(video ? 'video' : 'img', {src: item.url});
            if (video) thumb.muted = true;
            else thumb.alt = '';
            const about = node('input', {value: item.about, maxLength: 90, placeholder: '¿Qué se ve? Ej.: nuestro local'});
            about.setAttribute('aria-label', 'Descripción de ' + item.file.name);
            about.addEventListener('input', () => { item.about = about.value; });
            const remove = node('button', {type: 'button', textContent: 'Quitar'});
            remove.addEventListener('click', () => {
                URL.revokeObjectURL(item.url);
                resources.splice(i, 1);
                renderFiles();
            });
            const li = node('li', {});
            li.append(thumb, node('span', {textContent: item.file.name}), about, remove);
            files.append(li);
        });
    }

    function addFiles(list) {
        const problems = [];
        Array.from(list).forEach(file => {
            if (!/^(image\/(jpeg|png|webp)|video\/(mp4|quicktime|webm))$/.test(file.type)) problems.push(file.name + ': formato no admitido.');
            else if (file.size > 40 * 1048576) problems.push(file.name + ': pasa de 40 MB.');
            else if (resources.length >= 16) problems.push(file.name + ': ya hay 16 recursos.');
            else resources.push({file, about: '', url: URL.createObjectURL(file)});
        });
        status.textContent = problems.join(' ');
        renderFiles();
    }

    picker.addEventListener('change', () => { addFiles(picker.files); picker.value = ''; });
    ['dragenter', 'dragover'].forEach(name => drop.addEventListener(name, e => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(name => drop.addEventListener(name, e => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', e => addFiles(e.dataTransfer.files));

    const logo = document.getElementById('vid-logo');
    const logoPreview = form.querySelector('.vl-logo-preview');
    logo.addEventListener('change', () => {
        logoPreview.hidden = !logo.files[0];
        if (logo.files[0]) logoPreview.src = URL.createObjectURL(logo.files[0]);
    });

    function payload() {
        const body = new FormData(form);
        if (!el.logo.files.length) body.delete('logo');
        if (!el.audio.files.length) body.delete('audio');
        resources.forEach((item, i) => {
            body.append('resources[' + i + ']', item.file);
            body.append('descriptions[' + i + ']', item.about);
        });
        return body;
    }

    function tooBig() {
        const size = [...resources.map(r => r.file), el.logo.files[0], el.audio.files[0]].reduce((sum, f) => sum + (f ? f.size : 0), 0);
        return size > 45 * 1048576;
    }

    // ── cuenta: se abre encima del formulario para no perder nada ──
    const dialog = document.getElementById('vl-account');
    const account = dialog.querySelector('form');
    let mode = 'register';
    let resume = false;

    function setMode(next) {
        mode = next;
        const register = mode === 'register';
        dialog.querySelector('h2').textContent = register ? 'Crea tu cuenta para generar' : 'Entra a tu cuenta';
        dialog.querySelector('.vl-acc-name').hidden = !register;
        dialog.querySelector('[type=submit]').textContent = register ? 'Crear cuenta' : 'Entrar';
        dialog.querySelector('.vl-acc-switch').textContent = register ? 'Ya tengo cuenta' : 'Crear una cuenta';
        account.elements.password.autocomplete = register ? 'new-password' : 'current-password';
        dialog.querySelector('.vl-acc-error').textContent = '';
    }

    function openAccount(thenGenerate, next = 'register') {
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
            const login = document.getElementById('vl-login');
            if (login) login.replaceWith(node('span', {className: 'vl-vid-who', textContent: res.email}));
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
        if (!el.voice.value) { status.textContent = 'Elige una voz.'; return; }
        if (tooBig()) { status.textContent = 'Los archivos pasan de 45 MB en total. Quita alguno.'; return; }
        generate.disabled = true;
        status.textContent = 'Subiendo…';
        try {
            const {video, needsAccount} = await call('onCreate', payload());
            if (needsAccount) {
                generate.disabled = false;
                status.textContent = '';
                openAccount(true);
                return;
            }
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

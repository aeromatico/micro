// Biblioteca de recursos (partials/library): carpetas, subida por partes y para qué sirve cada archivo.
(function () {
    const TYPES = {
        image: {label: 'JPG, PNG o WebP', accept: '.jpg,.jpeg,.png,.webp', ext: /\.(jpe?g|png|webp)$/i},
        video: {label: 'MP4, MOV o WebM', accept: '.mp4,.mov,.webm', ext: /\.(mp4|mov|webm)$/i},
        audio: {label: 'MP3, WAV o M4A', accept: '.mp3,.wav,.m4a', ext: /\.(mp3|wav|m4a)$/i},
        font: {label: 'TTF u OTF', accept: '.ttf,.otf', ext: /\.(ttf|otf)$/i},
    };
    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };

    async function call(handler, data) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralLibrary::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    // Los formularios esperan aquí antes de enviar: una descripción recién escrita tiene que estar guardada.
    let pending = Promise.resolve();
    let failed = '';
    const hold = p => { pending = Promise.all([pending, p]); return p; };
    window.viralLibraryReady = async () => {
        await pending;
        if (failed) { const message = failed; failed = ''; throw new Error('No se guardó la descripción de un recurso: ' + message); }
    };

    document.querySelectorAll('.vl-lib').forEach(root => {
        const config = JSON.parse(root.dataset.library);
        const kinds = root.dataset.accept.split(',');
        const $ = s => root.querySelector(s);
        const select = $('.vl-lib-folder');
        const name = $('.vl-lib-name');
        const input = $('.vl-lib-input');
        const drop = $('.vl-drop');
        const list = $('.vl-lib-files');
        const status = $('.vl-lib-status');
        const removeFolder = $('.vl-lib-remove');
        let logged = config.logged;
        let assets = [];

        input.accept = kinds.map(k => TYPES[k].accept).join(',');
        $('.vl-lib-formats').textContent = kinds.map(k => TYPES[k].label + ' (hasta ' + config.limits[k] + ' MB)').join(' · ');

        const say = message => { status.textContent = message || ''; };
        const announce = () => root.dispatchEvent(new CustomEvent('viral:library', {bubbles: true, detail: {assets}}));

        // Sin cuenta no hay dónde guardar: se pide ahí mismo y se sigue.
        function needAccount(then) {
            if (logged) return false;
            window.viralAccount?.open(() => { logged = true; then(); });
            return true;
        }

        function options(folders, selected) {
            select.length = 1;
            folders.forEach(f => select.append(node('option', {value: f.id, textContent: f.name + ' (' + f.count + ')'})));
            select.value = selected || '';
        }

        async function refresh() {
            const {folders} = await call('onFolders', {});
            options(folders, select.value);
        }

        async function load() {
            removeFolder.hidden = !select.value || root.dataset.manage !== '1';
            assets = select.value ? (await call('onAssets', {folder_id: select.value})).assets : [];
            paint();
        }

        function card(asset) {
            const preview = asset.kind === 'image' ? node('img', {src: asset.url, alt: '', loading: 'lazy'})
                : asset.kind === 'video' ? node('video', {src: asset.url, muted: true, controls: true, preload: 'metadata', playsInline: true})
                : asset.kind === 'audio' ? node('audio', {src: asset.url, controls: true, preload: 'none'})
                : node('div', {className: 'vl-lib-font', textContent: 'Aa'});
            const role = node('select', {}, node('option', {value: '', textContent: 'Sin marcar'}));
            Object.entries(config.roles).filter(([, r]) => r.kind === asset.kind)
                .forEach(([key, r]) => role.append(node('option', {value: key, textContent: r.label})));
            role.value = asset.role || '';
            role.setAttribute('aria-label', 'Uso de ' + asset.name);
            const about = node('textarea', {value: asset.description, maxLength: 300, rows: 2, placeholder: asset.kind === 'image' ? '¿Qué es o cómo usarla?' : '¿Qué se ve o qué suena?'});
            about.setAttribute('aria-label', 'Descripción de ' + asset.name);
            const save = async data => {
                try {
                    Object.assign(asset, (await call('onUpdateAsset', {asset: asset.id, ...data})).asset);
                    say('');
                    announce();
                } catch (e) { say(e.message); failed = e.message; }
            };
            role.addEventListener('change', () => hold(save({role: role.value})));
            about.addEventListener('change', () => hold(save({description: about.value})));
            const remove = node('button', {type: 'button', textContent: 'Borrar'});
            remove.addEventListener('click', async () => {
                if (!confirm('¿Borrar «' + asset.name + '»?')) return;
                try {
                    await call('onRemoveAsset', {asset: asset.id});
                    await load();
                    await refresh();
                } catch (e) { say(e.message); }
            });
            return node('li', {}, preview, node('span', {textContent: asset.name, title: asset.name}), ...(asset.seen ? [node('small', {className: 'vl-lib-seen', textContent: 'Vemos: ' + asset.seen})] : []), role, about, remove);
        }

        function paint() {
            list.textContent = '';
            list.append(...assets.map(card));
            announce();
        }

        async function create(folderName) {
            const res = await call('onCreateFolder', {name: folderName});
            options(res.folders, res.folder);
            name.value = '';
            await load();
        }

        async function send(file, folder) {
            const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => (b % 36).toString(36)).join('');
            const total = Math.max(1, Math.ceil(file.size / config.chunk));
            for (let index = 0; index < total; index++) {
                say('Subiendo ' + file.name + '… ' + Math.round(index / total * 100) + '%');
                await call('onUpload', {
                    folder_id: folder, upload_id: id, index, total, size: file.size, name: file.name,
                    chunk: file.slice(index * config.chunk, (index + 1) * config.chunk),
                });
            }
        }

        let busy = Promise.resolve();
        function upload(files) {
            const picked = Array.from(files);
            if (!picked.length || needAccount(() => upload(picked))) return;
            busy = hold(busy.then(async () => {
                const problems = [];
                try {
                    // Sin carpeta elegida se crea una al vuelo.
                    if (!select.value) await create(name.value.trim() || 'Recursos ' + new Date().toLocaleString('es', {day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit'}));
                    const folder = select.value;
                    for (const file of picked) {
                        const kind = kinds.find(k => TYPES[k].ext.test(file.name));
                        if (!kind) problems.push(file.name + ': formato no admitido aquí.');
                        else if (file.size > config.limits[kind] * 1048576) problems.push(file.name + ': pasa de ' + config.limits[kind] + ' MB.');
                        else {
                            try { await send(file, folder); } catch (e) { problems.push(file.name + ': ' + e.message); }
                        }
                    }
                    await refresh();
                    await load();
                } catch (e) { problems.push(e.message); }
                say(problems.join(' '));
            }));
        }

        input.addEventListener('change', () => { upload(input.files); input.value = ''; });
        ['dragenter', 'dragover'].forEach(n => drop.addEventListener(n, e => { e.preventDefault(); drop.classList.add('over'); }));
        ['dragleave', 'drop'].forEach(n => drop.addEventListener(n, e => { e.preventDefault(); drop.classList.remove('over'); }));
        drop.addEventListener('drop', e => upload(e.dataTransfer.files));
        select.addEventListener('change', () => load().catch(e => say(e.message)));

        const createNow = () => {
            if (needAccount(createNow)) return;
            create(name.value).then(() => say('')).catch(e => say(e.message));
        };
        $('.vl-lib-create').addEventListener('click', createNow);
        name.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); createNow(); } });
        removeFolder.addEventListener('click', async () => {
            if (!confirm('¿Borrar la carpeta y todos sus archivos? No se puede deshacer.')) return;
            try {
                options((await call('onDeleteFolder', {folder_id: select.value})).folders, '');
                await load();
            } catch (e) { say(e.message); }
        });
    });
})();

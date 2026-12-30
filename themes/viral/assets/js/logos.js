// Logos IA (/logos-ia): formulario público; la cuenta se pide al generar. El servidor comprueba todo.
(function () {
    const form = document.getElementById('vl-logo-form');
    if (!form) return;
    const el = form.elements;
    const status = form.querySelector('.vl-video-status');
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
        el.prompt.required = !hasImage;
        paletteLabel.textContent = 'Automáticos';
        autoLabel.textContent = 'Automática';
        samples();
        adjusting.hidden = true;
        generate.textContent = 'Diseñar logo';
    });

    // Con una referencia en la carpeta, el texto pasa a ser opcional.
    let hasImage = false;
    let usePicked = false;
    form.querySelector('.vl-logo-use').addEventListener('change', () => { usePicked = true; });
    form.addEventListener('viral:library', e => {
        const images = e.detail.assets.filter(a => a.kind === 'image');
        const used = images.find(a => a.role === 'reference') || images.find(a => a.role === 'logo') || images[0];
        hasImage = !!used;
        // Si es su logo actual se propone modernizarlo; la persona puede cambiarlo.
        if (used && !usePicked) el.image_use.value = used.role === 'logo' ? 'redesign' : 'sketch';
        form.querySelector('.vl-logo-use').hidden = !hasImage || !!el.parent_id.value;
        el.prompt.required = !hasImage && !el.parent_id.value;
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

    generate.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        generate.disabled = true;
        status.textContent = 'Enviando…';
        try {
            await window.viralLibraryReady?.();
            const {logo, needsAccount} = await call('onCreate', new FormData(form));
            if (needsAccount) {
                status.textContent = '';
                window.viralAccount.open(() => generate.click());
            } else {
                location.href = '/panel#logo-' + logo.id;
                return;
            }
        } catch (e) {
            status.textContent = e.message;
        }
        generate.disabled = false;
    });

    // Desde el panel: «Corregir o mejorar» abre este formulario en modo cambios.
    if (window.viralAdjust) adjust(window.viralAdjust.item, window.viralAdjust.concept);
})();

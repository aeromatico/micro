// Ads IA (/ads-ia): formulario público; la cuenta se pide al generar. El servidor comprueba todo.
(function () {
    const form = document.getElementById('vl-ad-form');
    if (!form) return;
    const el = form.elements;
    const status = form.querySelector('.vl-video-status');
    const adjusting = form.querySelector('.vl-logo-adjusting');
    const generate = form.querySelector('.vl-generate');
    const promptLabel = form.querySelector('label[for=ad-prompt]');
    const LABELS = {queued: 'En cola', working: 'Diseñando (1 a 5 minutos)', failed: 'Falló'};

    const node = (tag, props, ...children) => {
        const n = Object.assign(document.createElement(tag), props);
        n.append(...children);
        return n;
    };

    async function call(handler, body) {
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralAds::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function setAdjusting(on) {
        adjusting.hidden = !on;
        el.name.readOnly = on;
        form.querySelectorAll('.vl-ad-new').forEach(n => { n.hidden = on; });
        promptLabel.textContent = on ? '¿Qué quieres cambiar?' : '¿Qué vendes u ofreces?';
        generate.textContent = on ? 'Hacer cambios' : 'Crear anuncios';
    }

    function adjust(ad, concept) {
        el.parent_id.value = ad.id;
        el.concept.value = concept.index;
        el.name.value = ad.name;
        el.prompt.value = el.text.value = el.contact.value = '';
        el.format.value = 'auto';
        el.palette.value = 'auto';
        el.ratio.value = ad.ratio;
        setAdjusting(true);
        adjusting.querySelector('span').textContent = 'Cambios a «' + concept.title + '».';
        el.prompt.focus();
        form.scrollIntoView({behavior: 'smooth'});
    }

    adjusting.querySelector('button').addEventListener('click', () => {
        el.parent_id.value = el.concept.value = el.prompt.value = el.name.value = '';
        setAdjusting(false);
    });

    // Sin foto no se pueden elegir los formatos que la necesitan.
    let hasPhoto = false;
    function syncFormats() {
        form.querySelectorAll('[data-needs-photo] input').forEach(input => {
            input.disabled = !hasPhoto;
            if (input.disabled && input.checked) el.format.value = 'auto';
        });
    }
    form.addEventListener('viral:library', e => {
        hasPhoto = e.detail.assets.some(a => a.kind === 'image' && [null, 'product', 'photo', 'screenshot'].includes(a.role));
        // Que se sepa antes de pagar qué imágenes entran.
        const images = e.detail.assets.filter(a => a.kind === 'image').length;
        form.querySelector('.vl-ad-uses').textContent = !images ? '' : images === 1 ? 'Vamos a usar tu imagen.' : 'Vamos a usar tus ' + Math.min(images, 5) + ' imágenes' + (images > 5 ? ' (el máximo es 5).' : '.');
        syncFormats();
    });
    syncFormats();

    generate.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        generate.disabled = true;
        status.textContent = 'Enviando…';
        try {
            await window.viralLibraryReady?.();
            const {ad, needsAccount} = await call('onCreate', new FormData(form));
            if (needsAccount) {
                status.textContent = '';
                window.viralAccount.open(() => generate.click());
            } else {
                location.href = '/panel#ad-' + ad.id;
                return;
            }
        } catch (e) {
            status.textContent = e.message;
        }
        generate.disabled = false;
    });

    // Desde el panel: «Corregir» abre este formulario en modo cambios.
    if (window.viralAdjust) adjust(window.viralAdjust.item, window.viralAdjust.concept);
})();

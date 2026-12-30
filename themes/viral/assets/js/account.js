// Ventana de cuenta compartida: entrar o registrarse sin salir de la página.
(function () {
    const dialog = document.getElementById('vl-account');
    if (!dialog) return;
    const account = dialog.querySelector('form');
    let mode = 'register';
    let after = null;

    async function call(handler, body) {
        const res = await fetch(location.pathname, {
            method: 'POST', body, credentials: 'same-origin',
            headers: {'X-AJAX-HANDLER': 'viralAccount::' + handler, 'X-CSRF-TOKEN': window.viralCsrf, 'X-Requested-With': 'XMLHttpRequest'},
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || (json.__ajax && json.__ajax.ok === false)) {
            throw new Error((json.__ajax && json.__ajax.message) || json.message || 'No se pudo completar. Recarga la página.');
        }
        return json;
    }

    function setMode(next) {
        mode = next;
        const register = mode === 'register';
        dialog.querySelector('h2').textContent = register ? 'Crea tu cuenta' : 'Entra a tu cuenta';
        dialog.querySelector('.vl-acc-name').hidden = !register;
        dialog.querySelector('[type=submit]').textContent = register ? 'Crear cuenta' : 'Entrar';
        dialog.querySelector('.vl-acc-switch').textContent = register ? 'Ya tengo cuenta' : 'Crear una cuenta';
        account.elements.password.autocomplete = register ? 'new-password' : 'current-password';
        dialog.querySelector('.vl-acc-error').textContent = '';
    }

    function open(then, next) {
        after = then || null;
        setMode(next || 'register');
        dialog.showModal();
    }

    window.viralAccount = {open};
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
            if (after) after();
            else location.reload();
        } catch (e) {
            dialog.querySelector('.vl-acc-error').textContent = e.message;
        }
        button.disabled = false;
    });
    // La cabecera viene después de este script: se escucha desde el documento.
    document.addEventListener('click', async (event) => {
        if (event.target.closest('[data-vl-login]')) return open(null, 'login');
        if (!event.target.closest('[data-vl-logout]')) return;
        await call('onLogout', new FormData());
        location.reload();
    });
})();

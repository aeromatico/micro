/* Inserta grupos plegables en el riel izquierdo. El plan viene del servidor:
   números = entrada suelta; {n,c,i} = grupo (nombre, icono, posiciones). */
(function () {
    // Cómo dejó cada grupo este usuario (se guarda en su cuenta, no en el navegador).
    var settings = document.getElementById('aero-menu-config');
    if (!settings) return;
    var config = JSON.parse(settings.textContent);
    var state = config.open || {};

    function remember() {
        var body = new URLSearchParams();
        body.append('_token', config.token);
        body.append('state', JSON.stringify(state));
        // keepalive: el guardado termina aunque se cambie de página enseguida.
        fetch(config.save, {
            method: 'POST', body: body, keepalive: true, credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': config.token }
        }).catch(function () {});
    }

    // Para otros widgets que usan los mismos grupos (Acceso rápido).
    window.aeroMenuState = {
        set: function (name, open) {
            state[name] = open;
            remember();
        }
    };

    function build() {
        var source = document.getElementById('aero-menu-groups');
        if (!source || !document.body.classList.contains('main-menu-left')) return done();

        var plan = JSON.parse(source.textContent);
        document.querySelectorAll('ul.mainmenu-general').forEach(function (list) {
            if (list.dataset.aeroGrouped) return;

            var items = {};
            list.querySelectorAll(':scope > li[data-submenu-index]').forEach(function (li) {
                items[li.dataset.submenuIndex] = li;
            });
            if (!Object.keys(items).length) return;
            list.dataset.aeroGrouped = '1';

            plan.forEach(function (entry) {
                if (typeof entry === 'number') {
                    if (items[entry]) list.appendChild(items[entry]);
                    return;
                }

                var members = entry.i.map(function (i) { return items[i]; }).filter(Boolean);
                if (!members.length) return;

                var head = document.createElement('li');
                head.className = 'mainmenu-item aero-group';
                head.innerHTML = '<a href="#" role="button"><span class="nav-icon"><i></i></span>' +
                    '<span class="nav-label"></span><span class="aero-caret"></span></a>';
                head.querySelector('i').className = entry.c;
                head.querySelector('.nav-label').textContent = entry.n;
                head.firstChild.title = entry.n;
                if (members.some(function (li) { return li.querySelector('.counter:not(.empty)'); })) {
                    head.classList.add('has-counter');
                }
                list.appendChild(head);

                var current = members.some(function (li) { return li.classList.contains('active'); });
                head.classList.toggle('has-current', current);
                function show(yes) {
                    head.classList.toggle('is-open', yes);
                    head.firstChild.setAttribute('aria-expanded', yes);
                    members.forEach(function (li) { li.classList.toggle('aero-hidden', !yes); });
                }
                members.forEach(function (li, n) {
                    li.classList.add('aero-member');
                    if (n === members.length - 1) li.classList.add('aero-last');
                    list.appendChild(li);
                });
                // Manda lo que el usuario dejó. Un grupo nuevo para él se abre si
                // contiene la pantalla actual, y desde ahí queda recordado.
                var known = Object.prototype.hasOwnProperty.call(state, entry.n);
                show(known ? state[entry.n] : current);
                if (!known && current) {
                    state[entry.n] = true;
                    remember();
                }

                head.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var yes = !head.classList.contains('is-open');
                    show(yes);
                    state[entry.n] = yes;
                    remember();
                    window.dispatchEvent(new Event('resize'));
                });
            });
        });
        done();
    }

    function done() {
        document.documentElement.classList.remove('aero-grouping');
    }

    document.documentElement.classList.add('aero-grouping');
    setTimeout(done, 1500);
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', build) : build();
    document.addEventListener('page:loaded', build);
})();

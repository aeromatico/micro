/*
 * Chat con Mia y su equipo dentro del cajón de ayuda. Es la misma conversación que
 * en la app y en la Oficina: mismas sesiones, mismo saldo y mismos cobros.
 * help.js crea el cajón y le presta sus utilidades (`kit`); todo texto del servidor
 * pasa por textContent o por el Markdown seguro de help.js.
 */
window.AeroMiaChat = function (kit) {
    'use strict';
    var h = kit.h, call = kit.call, el = kit.el;
    var STORE = 'ahp.mia', FRESH_HOURS = 6;
    var data = null, slug = '', session = '', prev = null, view = 'chat', team = null, teamOpen = '', ask = '', working = false;
    var timer = null, writing = false, seq = 0, nodes = {}, ui = {};

    /* ---------- piezas ---------- */

    function btn(label, cls, onClick) {
        var b = h('button', { type: 'button', 'class': cls, text: label });
        b.addEventListener('click', onClick);
        return b;
    }

    function face(a) {
        if (!a || a.orchestrator) { return h('span', { 'class': 'ahp-av', 'aria-hidden': 'true', text: 'M' }); }
        var i = Math.max(0, Math.min(11, parseInt(a.avatar, 10) || 0)), n = h('span', { 'class': 'ahp-av pic', 'aria-hidden': 'true' });
        n.style.backgroundImage = 'url("' + encodeURI((data && data.avatars) || '') + '")';
        n.style.backgroundPosition = (i * 100 / 11) + '% 0';
        return n;
    }

    function dot(color) {
        var i = h('i', { 'class': 'ahp-coin' });
        if (/^#[0-9a-f]{3,8}$/i.test(color || '')) { i.style.background = color; }
        return i;
    }

    function price(a) {
        if (!data.charging || a.orchestrator) { return a.orchestrator ? 'Conversar con ' + a.name + ' es gratis' : ''; }
        var unit = ' ' + String(a.credit || 'créditos').toLowerCase(), parts = [];
        if (!a.hired) { parts.push(a.hire_fee > 0 ? 'Contratar: ' + a.hire_fee + unit : 'Contratar es gratis'); }
        parts.push(a.chat_fee > 0 ? a.chat_fee + unit + ' por respuesta' : 'Respuestas gratis');
        return parts.join(' · ');
    }

    function priceRow(a) {
        var text = price(a);
        return text ? h('div', { 'class': 'ahp-fee' }, [a.color && !a.orchestrator ? dot(a.color) : null, h('span', { text: text })]) : null;
    }

    /** Contratar cobra y despedir no reembolsa: ambos piden un segundo toque en el mismo botón. */
    function staffBtn(a, action) {
        var hire = action === 'Hire', key = action + a.slug;
        var cost = data.charging && a.hire_fee > 0;
        var sure = hire ? (cost ? 'Confirmar: ' + a.hire_fee + ' ' + String(a.credit || 'créditos').toLowerCase() : 'Confirmar contratación') : (cost ? 'Confirmar: sin reembolso' : 'Confirmar despido');
        var b = btn(hire ? 'Contratar' : 'Despedir', 'ahp-btn' + (hire ? ' primary' : ' danger'), function () {
            if (working) { return; }
            if (ask !== key) { ask = key; b.textContent = sure; return; }
            ask = ''; working = true; b.disabled = true; b.textContent = hire ? 'Contratando…' : 'Despidiendo…';
            call('onMia' + action, { agent: a.slug }).then(function (res) {
                team = res;
                if (!hire && slug === a.slug) { slug = ''; session = ''; }
                if (view === 'team') { paintTeam(); }
                return load().then(function () { if (hire) { hired(a); } });
            }).catch(function (e) {
                b.disabled = false; b.textContent = hire ? 'Contratar' : 'Despedir';
                notice(e.message);
            }).then(function () { working = false; });
        });
        return b;
    }

    /** Recién contratado: lo natural es volver al plan con Mia o hablarle directamente. */
    function hired(a) {
        show('chat');
        ui.tail.replaceChildren(
            h('div', { 'class': 'ahp-ok', role: 'status', text: a.name + ' ya está en tu equipo.' }),
            h('div', { 'class': 'ahp-chips' }, [
                data.agent.orchestrator ? btn('Seguir con el plan', 'ahp-chip', function () { send('Ya contraté a ' + a.name + '. Sigamos.'); }) : null,
                a.live ? btn('Hablar con ' + a.name, 'ahp-chip', function () { talk(a); }) : null
            ])
        );
        bottom();
    }

    function agentCard(a) {
        return h('div', { 'class': 'ahp-agent' }, [
            h('div', { 'class': 'ahp-agent-t' }, [face(a), h('div', {}, [h('b', { text: a.name }), h('small', { text: a.role })]), a.hired ? h('span', { 'class': 'ahp-tag', text: 'En tu equipo' }) : null]),
            a.reason ? h('p', { text: a.reason }) : null,
            priceRow(a),
            h('div', { 'class': 'ahp-esc-o' }, [
                a.hired && a.live ? btn('Hablar con ' + a.name, 'ahp-btn primary', function () { talk(a); }) : null,
                !a.hired && !a.training && a.plan_ok ? staffBtn(a, 'Hire') : null,
                a.url ? h('a', { 'class': 'ahp-btn', href: kit.safeUrl(a.url), text: 'Ver perfil' }) : null,
                !a.hired && !a.plan_ok ? h('small', { text: 'Disponible en el plan ' + a.plans }) : null
            ])
        ]);
    }

    function spend(m) {
        if (m.role !== 'assistant' || m.status === 'pending' || (!m.charges.length && !data.balance)) { return null; }
        return h('div', { 'class': 'ahp-spend' }, m.charges.length
            ? m.charges.map(function (c) { return h('span', {}, [dot(c.color), h('span', { text: c.agent + ': ' + c.points + ' ' + c.label })]); })
            : [h('span', { text: 'Gratis' })]);
    }

    function waiting(writing) {
        var who = writing ? data.agent.name + ' está escribiendo' : data.working && data.working.length ? data.working.join(', ') + (data.working.length > 1 ? ' están trabajando' : ' está trabajando') : (data.step || data.agent.name + ' está pensando');
        return h('div', { 'class': 'ahp-wait' }, [h('span', { 'class': 'ahp-dots', 'aria-hidden': 'true' }, [h('i'), h('i'), h('i')]), h('span', { text: who + '…' })]);
    }

    /** Lo que va escribiendo: solo se repinta ese mensaje, y la vista lo sigue sin pasar de su comienzo. */
    function typing(text) {
        var m = data.messages[data.messages.length - 1], old = m && nodes[m.id];
        if (!old || m.status !== 'pending') { return; }
        var stick = el.feed.scrollHeight - el.feed.scrollTop - el.feed.clientHeight < 90;
        var node = h('div', { 'class': 'ahp-turn', 'aria-busy': 'true' }, [h('div', { 'class': 'ahp-msg b', html: kit.md(text) }), waiting(true)]);
        old.node.replaceWith(node);
        nodes[m.id] = { sig: 'typing', node: node };
        if (stick) {
            bottom();
            el.feed.scrollTop += Math.min(0, node.getBoundingClientRect().top - el.feed.getBoundingClientRect().top - 12);
        }
    }

    function bubble(m) {
        if (m.role === 'user') { return h('div', { 'class': 'ahp-msg u', text: m.content }); }
        if (m.status === 'pending') { return waiting(); }
        if (m.status === 'error') { return h('div', { 'class': 'ahp-err', text: m.error || 'No pude responder.' }); }

        return h('div', { 'class': 'ahp-turn' }, [
            h('div', { 'class': 'ahp-msg b', html: kit.md(m.content) }),
            h('div', { 'class': 'ahp-made' }, m.workflows.filter(function (w) { return w.url; }).map(function (w) {
                return h('a', { 'class': 'ahp-btn', href: kit.safeUrl(w.url), target: '_blank', rel: 'noopener', text: 'Ver flujo: ' + w.name });
            }))
        ].concat(m.agents.map(agentCard), [spend(m)]));
    }

    /* ---------- pintado ---------- */

    function bottom() { el.feed.scrollTop = el.feed.scrollHeight; }

    function notice(text) {
        ui.tail.appendChild(h('div', { 'class': 'ahp-err', role: 'alert', text: text }));
        show('chat');
        bottom();
    }

    function chips(list) {
        return list.length ? h('div', { 'class': 'ahp-chips', role: 'group', 'aria-label': 'Respuestas rápidas' }, list) : null;
    }

    function chip(label, onClick) { return btn(label, 'ahp-chip', onClick || function () { send(label); }); }

    function paintPlan() {
        var p = data.plan, open = ui.plan.querySelector('details');
        open = open ? open.open : false;
        ui.plan.replaceChildren();
        if (!p || !p.steps) { return; }
        var done = p.steps.filter(function (s) { return s.status === 'done'; }).length;
        var names = {}; data.agents.forEach(function (a) { names[a.slug] = a.name; });
        var box = h('details', { 'class': 'ahp-plan' }, [
            h('summary', {}, [h('span', { text: p.title }), h('small', { text: done + ' de ' + p.steps.length })]),
            h('ol', {}, p.steps.map(function (s) {
                return h('li', { 'class': s.status }, [h('span', { text: s.title }), h('small', { text: (s.status === 'done' ? 'Listo' : s.status === 'doing' ? 'En curso' : 'Pendiente') + (names[s.agent] ? ' · ' + names[s.agent] : '') + (s.cost ? ' · ' + s.cost : '') })]);
            })),
            p.total ? h('small', { 'class': 'ahp-total', text: 'Costo estimado: ' + p.total }) : null
        ]);
        box.open = open;
        ui.plan.appendChild(box);
        ui.plan.appendChild(h('div', { 'class': 'ahp-bar' }, [h('i', { style: 'width:' + Math.round(done / p.steps.length * 100) + '%' })]));
    }

    function paintTail() {
        var last = data.messages[data.messages.length - 1];
        ui.tail.replaceChildren();
        if (data.pending) { return; }

        if (!last) {
            var a = data.agent;
            ui.tail.appendChild(h('div', { 'class': 'ahp-hello' }, [
                h('b', { text: 'Hola' + (data.me ? ', ' + data.me : '') + '. Soy ' + a.name + '.' }),
                h('p', { text: a.orchestrator ? 'Pregúntame cómo se hace algo, pídeme que lo haga tu equipo o cuéntame qué quieres lograr y armamos el plan.' : a.role + '. Cuéntame qué necesitas.' })
            ]));
            var start = (data.starters || []).map(function (s) {
                return chip(s.label, s.session ? function () { session = s.session; send('Sigamos con el plan.'); } : null);
            });
            if (prev) { start.push(chip('Retomar: ' + prev.title, function () { session = prev.id; load(true); })); }
            ui.tail.appendChild(chips(start) || h('span'));
        } else if (last.status === 'error') {
            var asked = data.messages.filter(function (m) { return m.role === 'user'; }).pop();
            if (asked) { ui.tail.appendChild(chips([chip('Reintentar', function () { send(asked.content); })])); }
        } else {
            var list = last.options.map(function (o) { return chip(o); });
            if (data.here) { list.push(chip(data.here)); }
            var row = chips(list);
            if (row) { ui.tail.appendChild(row); }
        }
    }

    function paint(jump) {
        var stick = jump || el.feed.scrollHeight - el.feed.scrollTop - el.feed.clientHeight < 90, seen = {}, grew = null;

        ui.face.replaceChildren(face(data.agent));
        ui.name.textContent = data.agent.name;
        ui.role.textContent = data.agent.orchestrator ? 'Te informa, te guía y dirige a tu equipo' : data.agent.role;
        ui.agent.textContent = data.agent.name + ' ▾';
        ui.sessions.textContent = 'Sesiones (' + data.sessions.length + ')';
        ui.sessions.disabled = !data.sessions.length;
        ui.fresh.disabled = data.pending || !data.messages.length;
        ui.balance.replaceChildren();
        ui.balance.hidden = !data.balance;
        if (data.balance) {
            ui.balance.title = 'Tu saldo: ' + data.balance.points + ' ' + data.balance.label;
            ui.balance.setAttribute('aria-label', ui.balance.title);
            ui.balance.appendChild(dot(data.balance.color));
            ui.balance.appendChild(h('b', { text: String(data.balance.points) }));
        }
        el.input.placeholder = 'Pregúntale o pídele algo a ' + data.agent.name;
        el.send.disabled = data.pending;

        data.messages.forEach(function (m) {
            var sig = JSON.stringify(m) + (m.status === 'pending' ? data.step + data.working : '');
            var old = nodes[m.id];
            seen[m.id] = true;
            if (old && old.sig === sig) { return; }
            var node = bubble(m);
            if (old) { old.node.replaceWith(node); } else { ui.thread.appendChild(node); }
            if (m.role === 'assistant' && m.status === 'done') { grew = node; }
            nodes[m.id] = { sig: sig, node: node };
        });
        Object.keys(nodes).forEach(function (id) { if (!seen[id]) { nodes[id].node.remove(); delete nodes[id]; } });

        paintPlan();
        paintTail();
        if (jump || !grew) { if (stick) { bottom(); } }
        // Una respuesta larga se lee desde su comienzo, no desde el final.
        else if (stick) { el.feed.scrollTop += grew.getBoundingClientRect().top - el.feed.getBoundingClientRect().top - 12; }
    }

    /* ---------- vistas: agentes y sesiones ---------- */

    function show(name) {
        view = name;
        ui.chat.hidden = name !== 'chat';
        ui.side.hidden = name === 'chat';
        ui.agent.setAttribute('aria-expanded', String(name === 'team'));
        ui.sessions.setAttribute('aria-expanded', String(name === 'sessions'));
    }

    function side(title, children) {
        ui.side.replaceChildren(h('div', { 'class': 'ahp-side-h' }, [h('strong', { text: title }), btn('Volver al chat', 'ahp-btn', function () { show('chat'); bottom(); })]));
        children.forEach(function (c) { ui.side.appendChild(c); });
    }

    function paintTeam() {
        side('Agentes', team.agents.map(function (a) {
            var open = teamOpen === a.slug;
            var top = h('button', { type: 'button', 'class': 'ahp-agent-t', 'aria-expanded': String(open) }, [
                face(a), h('div', {}, [h('b', { text: a.name }), h('small', { text: a.role })]), a.hired ? h('span', { 'class': 'ahp-tag', text: 'En tu equipo' }) : null
            ]);
            top.addEventListener('click', function () { teamOpen = open ? '' : a.slug; paintTeam(); });
            return h('div', { 'class': 'ahp-agent' + (a.slug === data.agent.slug ? ' on' : '') }, [
                top, priceRow(a),
                open ? h('div', { 'class': 'ahp-bio' }, [a.bio ? h('p', { text: a.bio }) : null].concat(a.skills.map(function (k) { return h('p', {}, [h('b', { text: k.name }), h('span', { text: ' · ' + k.description })]); }))) : null,
                h('div', { 'class': 'ahp-esc-o' }, [
                    a.hired && a.live ? btn('Chatear', 'ahp-btn primary', function () { talk(a); }) : null,
                    !a.hired && !a.training && a.plan_ok ? staffBtn(a, 'Hire') : null,
                    a.url ? h('a', { 'class': 'ahp-btn', href: kit.safeUrl(a.url), text: 'Ver perfil' }) : null,
                    a.hired && !a.orchestrator ? staffBtn(a, 'Dismiss') : null,
                    a.training ? h('small', { text: 'En entrenamiento' }) : null,
                    !a.hired && !a.training && !a.plan_ok ? h('small', { text: 'Disponible en el plan ' + a.plans }) : null
                ])
            ]);
        }));
    }

    function openTeam() {
        if (view === 'team') { show('chat'); return; }
        ask = '';
        side('Agentes', [h('div', { 'class': 'ahp-wait', text: 'Cargando…' })]);
        show('team');
        call('onMiaTeam', {}).then(function (res) { team = res; if (view === 'team') { paintTeam(); } }).catch(function (e) { notice(e.message); });
    }

    function openSessions() {
        if (view === 'sessions') { show('chat'); return; }
        side('Conversaciones con ' + data.agent.name, data.sessions.map(function (s) {
            var when = s.at ? new Date(s.at).toLocaleString('es-BO', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
            var b = h('button', { type: 'button', 'class': 'ahp-res' + (s.id === data.session ? ' on' : '') }, [h('span', { text: s.title }), h('small', { text: when })]);
            b.addEventListener('click', function () { session = s.id; show('chat'); load(true); });
            return b;
        }));
        show('sessions');
    }

    /* ---------- datos ---------- */

    function remember(open) {
        try {
            if (open) { sessionStorage.setItem(STORE, JSON.stringify({ slug: slug, session: session })); } else { sessionStorage.removeItem(STORE); }
        } catch (e) { /* sin almacenamiento: solo no se reabre sola */ }
    }

    function accept(res, jump) {
        data = res;
        session = res.session || 'new';
        if (kit.isOpen()) { remember(true); }
        paint(jump);
        clearTimeout(timer);
        writing = false;
        if (res.pending) { timer = setTimeout(tick, 800); }
    }

    function tick() {
        if (document.hidden || !kit.isOpen()) { timer = setTimeout(tick, 2500); return; }
        var mine = seq;
        // Mientras piensa solo se pregunta si ya terminó; la conversación completa se pide una vez, al final.
        call('onMia', { pulse: 1, agent: slug, session: session }).then(function (p) {
            if (mine !== seq) { return; }
            if (!p.pending) { return load(); }
            if (p.text) { typing(p.text); }
            else if (writing || p.step !== data.step || String(p.working) !== String(data.working)) { data.step = p.step; data.working = p.working; paint(); }
            writing = !!p.text;
            timer = setTimeout(tick, p.text ? 450 : 800);
        }).catch(function () { if (mine === seq || data.pending) { clearTimeout(timer); timer = setTimeout(tick, 5000); } });
    }

    function load(jump) {
        var mine = ++seq;
        return call('onMia', { agent: slug, session: session, url: location.href }).then(function (res) {
            if (mine === seq) { accept(res, jump); }
        });
    }

    function safeLoad(jump) { return load(jump).catch(function (e) { notice(e.message); }); }

    function talk(a) {
        slug = a.orchestrator ? '' : a.slug; session = ''; prev = null;
        show('chat');
        safeLoad(true);
    }

    function fresh() {
        session = 'new'; prev = null;
        show('chat');
        safeLoad(true);
    }

    function send(text) {
        text = String(text || '').trim();
        if (!text || working || !data || data.pending) { return false; }
        working = true;
        show('chat');
        ui.tail.replaceChildren(h('div', { 'class': 'ahp-msg u', text: text }), h('div', { 'class': 'ahp-wait' }, [h('span', { 'class': 'ahp-dots' }, [h('i'), h('i'), h('i')])]));
        bottom();
        var mine = ++seq;
        clearTimeout(timer);
        call('onMiaSend', { agent: slug, session: session, message: text, url: location.href }).then(function (res) {
            prev = null;
            if (mine === seq) { accept(res, true); }
        }).catch(function (e) {
            // No se envió: el texto vuelve al cuadro para no perderlo.
            if (!el.input.value) { el.input.value = text; }
            paint();
            notice(e.message);
        }).then(function () { working = false; });
        return true;
    }

    /* ---------- montaje ---------- */

    function mount() {
        ui.face = h('span', { 'class': 'ahp-face' });
        ui.name = h('strong'); ui.role = h('small');
        el.headInfo.replaceChildren(ui.face, h('div', { 'class': 'ahp-who' }, [ui.name, ui.role]));

        ui.plan = h('div', { 'class': 'ahp-plan-w' });
        ui.thread = h('div', { 'class': 'ahp-thread' });
        ui.tail = h('div', { 'class': 'ahp-tail' });
        ui.chat = h('div', { 'class': 'ahp-chat' }, [ui.thread, ui.tail]);
        ui.side = h('div', { 'class': 'ahp-side', hidden: '' });
        el.feed.replaceChildren(ui.chat, ui.side);
        el.panel.insertBefore(ui.plan, el.feed);

        ui.agent = btn('', 'ahp-pill', openTeam); ui.agent.title = 'Cambiar de agente o contratar';
        ui.fresh = btn('Nueva', 'ahp-pill', fresh); ui.fresh.title = 'Nueva conversación';
        ui.sessions = btn('Sesiones', 'ahp-pill', openSessions);
        ui.balance = h('span', { 'class': 'ahp-bal' });
        el.panel.appendChild(h('div', { 'class': 'ahp-tools' }, [ui.agent, ui.fresh, ui.sessions, ui.balance]));

        el.panel.classList.add('mia');
        el.input.maxLength = 4000;
        document.addEventListener('visibilitychange', function () { if (!document.hidden && data && data.pending) { clearTimeout(timer); tick(); } });
    }

    function saved() {
        try { return JSON.parse(sessionStorage.getItem(STORE) || 'null'); } catch (e) { return null; }
    }

    /** Devuelve false si esta persona no tiene a Mia: el cajón sigue con la ayuda guiada. */
    function start() {
        var back = saved() || {};
        slug = back.slug || ''; session = back.session || '';

        return call('onMia', { first: 1, agent: slug, session: session, url: location.href }).catch(function (e) {
            if (!slug && !session) { throw e; }
            slug = ''; session = '';   // la conversación guardada ya no existe
            return call('onMia', { first: 1, url: location.href });
        }).then(function (res) {
            if (!res.available) { return false; }
            mount();
            var last = res.sessions[0];
            var old = !back.session && last && !res.pending && Date.now() - new Date(last.at).getTime() > FRESH_HOURS * 36e5;
            if (!old) { accept(res, true); return res; }
            // Tras un buen rato se empieza de nuevo, con la anterior a un toque.
            prev = last; session = 'new';
            return load(true).then(function () { return res; });
        });
    }

    return { settle: function () { bottom(); }, start: start, send: send, remember: remember, saved: saved, refresh: function () { if (data) { safeLoad(); } } };
};

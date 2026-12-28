<div class="mg" id="mg">
    <p class="mg-help">
        Arrastra las entradas dentro de un grupo, ordena los grupos o deja entradas sueltas.
        Las que no coloques aparecen al final. Cada negocio solo ve lo que tiene activo;
        las marcadas como <strong>plataforma</strong> nunca las ve.
    </p>

    <div class="mg-bar">
        <button type="button" class="btn btn-primary" data-mg="save">Guardar menú</button>
        <button type="button" class="btn btn-default" data-mg="add">Nuevo grupo</button>
        <button type="button" class="btn btn-default" data-mg="suggest">Proponer grupos</button>
        <button type="button" class="btn btn-default" data-request="onReset" data-request-confirm="¿Volver al menú original y borrar tus grupos?">Restaurar original</button>
        <label class="mg-check"><input type="checkbox" data-mg="platform" <?= $applyToPlatform ? 'checked' : '' ?>> Verlo también en mi menú</label>
    </div>

    <ul class="mg-root" data-mg="root"></ul>
</div>

<template id="mg-item">
    <li class="mg-item" data-type="item"><span class="mg-grip" aria-hidden="true">⋮⋮</span><span class="nav-icon"><i></i></span><span class="mg-label"></span><small class="mg-owner"></small></li>
</template>

<template id="mg-group">
    <li class="mg-group" data-type="group">
        <div class="mg-head">
            <span class="mg-grip" aria-hidden="true">⋮⋮</span>
            <span class="nav-icon"><i></i></span>
            <input type="text" class="form-control mg-name" maxlength="40" aria-label="Nombre del grupo">
            <select class="form-select mg-icon" aria-label="Icono del grupo">
                <?php foreach (\Aero\Sites\Classes\MenuGrouping::ICONS as $icon): ?>
                    <option value="<?= e($icon) ?>"><?= e(str_replace(['icon-', '-'], ['', ' '], $icon)) ?></option>
                <?php endforeach ?>
            </select>
            <button type="button" class="btn btn-default mg-remove" title="Quitar grupo (sus entradas quedan sueltas)">✕</button>
        </div>
        <ul class="mg-list"></ul>
    </li>
</template>

<script type="application/json" id="mg-data"><?= json_encode(
    ['items' => (object) $items, 'layout' => $layout, 'suggestion' => $suggestion],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
) ?></script>

<script type="module">
    import Sortable from '<?= Url::asset('/modules/system/assets/vendor/sortablejs/sortable.esm.js') ?>';

    const box = document.getElementById('mg');
    const root = box.querySelector('[data-mg=root]');
    const data = JSON.parse(document.getElementById('mg-data').textContent);
    const clone = id => document.getElementById(id).content.firstElementChild.cloneNode(true);

    function sortable(list, isRoot) {
        new Sortable(list, {
            // Los grupos solo viven en el primer nivel; las entradas van a cualquiera.
            group: { name: 'menu', put: (to, from, el) => isRoot || el.dataset.type === 'item' },
            animation: 150,
            fallbackOnBody: true,
            swapThreshold: 0.65,
            filter: 'input,select,button',
            preventOnFilter: false,
            ghostClass: 'mg-ghost',
        });
    }

    function item(key) {
        const info = data.items[key];
        const el = clone('mg-item');
        el.dataset.key = key;
        el.querySelector('i').className = info.icon;
        el.querySelector('.mg-label').textContent = info.label;
        el.querySelector('.mg-owner').textContent = info.owner.replace('Aero.', '') + (info.platform ? ' · plataforma' : '');
        return el;
    }

    function group(entry) {
        const el = clone('mg-group');
        const icon = el.querySelector('.mg-head i');
        const select = el.querySelector('.mg-icon');
        el.querySelector('.mg-name').value = entry.name;
        select.value = icon.className = entry.icon;
        select.addEventListener('change', () => icon.className = select.value);
        el.querySelector('.mg-remove').addEventListener('click', () => {
            el.before(...el.querySelector('.mg-list').children);
            el.remove();
        });
        sortable(el.querySelector('.mg-list'), false);
        return el;
    }

    function render(layout) {
        const pending = new Set(Object.keys(data.items));
        const take = key => pending.delete(key) ? item(key) : null;
        root.replaceChildren();

        layout.forEach(entry => {
            if (entry.type === 'item') {
                const el = take(entry.key);
                if (el) root.append(el);
                return;
            }
            const el = group(entry);
            el.querySelector('.mg-list').append(...entry.items.map(take).filter(Boolean));
            root.append(el);
        });
        pending.forEach(key => root.append(item(key)));
    }

    function read() {
        return [...root.children].map(el => el.dataset.type === 'item'
            ? { type: 'item', key: el.dataset.key }
            : {
                type: 'group',
                name: el.querySelector('.mg-name').value,
                icon: el.querySelector('.mg-icon').value,
                items: [...el.querySelector('.mg-list').children].map(li => li.dataset.key),
            });
    }

    sortable(root, true);
    render(data.layout);

    box.querySelector('[data-mg=add]').addEventListener('click', () => {
        const el = group({ name: 'Nuevo grupo', icon: 'icon-folder-open' });
        root.prepend(el);
        el.querySelector('.mg-name').select();
    });
    box.querySelector('[data-mg=suggest]').addEventListener('click', () => render(data.suggestion));
    box.querySelector('[data-mg=save]').addEventListener('click', () => {
        oc.ajax('onSave', {
            data: {
                layout: JSON.stringify(read()),
                apply_to_platform: box.querySelector('[data-mg=platform]').checked ? 1 : 0,
            },
        });
    });
</script>

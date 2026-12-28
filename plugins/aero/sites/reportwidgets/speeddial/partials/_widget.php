<?php
    $title = e($this->property('title'));
    $id = e($widgetId);
?>
<style>
    #<?= $id ?> { color: inherit; }
    #<?= $id ?> .sd-search { width: 100%; margin-bottom: 10px; background: transparent; color: inherit;
        border: 1px solid color-mix(in srgb, currentColor 18%, transparent); border-radius: 6px; padding: 6px 10px; }
    #<?= $id ?> .sd-scroll { max-height: max(420px, calc(100vh - 230px)); overflow-y: auto; padding-right: 4px; scrollbar-width: thin; }
    #<?= $id ?> .sd-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(225px, 1fr));
        gap: 10px; grid-auto-rows: 190px; }
    #<?= $id ?> .sd-section, #<?= $id ?> .sd-scroll > .sd-grid { margin-bottom: 12px; }
    #<?= $id ?> .sd-head { display: flex; align-items: center; gap: 8px; cursor: pointer; padding: 6px 4px;
        font-weight: 600; list-style: none; user-select: none; }
    #<?= $id ?> .sd-head::-webkit-details-marker { display: none; }
    #<?= $id ?> .sd-head small { opacity: .5; font-weight: 400; }
    #<?= $id ?> .sd-head::after { content: ""; width: 6px; height: 6px; margin-left: auto; margin-right: 6px; opacity: .5;
        border: solid currentColor; border-width: 0 1.5px 1.5px 0; transform: rotate(-45deg); }
    #<?= $id ?> .sd-section[open] > .sd-head { margin-bottom: 6px; }
    #<?= $id ?> .sd-section[open] > .sd-head::after { transform: rotate(45deg); }
    #<?= $id ?> .sd-card { border: 1px solid color-mix(in srgb, currentColor 14%, transparent); border-radius: 8px;
        background: color-mix(in srgb, currentColor 4%, transparent); padding: 6px;
        display: flex; flex-direction: column; min-height: 0; overflow: hidden; }
    #<?= $id ?> .sd-card a { color: inherit; text-decoration: none; display: flex; align-items: center; gap: 8px;
        border-radius: 5px; }
    #<?= $id ?> .sd-main { font-weight: 600; font-size: 1.3em; padding: 6px; }
    #<?= $id ?> .sd-main:hover, #<?= $id ?> .sd-sub:hover { background: color-mix(in srgb, currentColor 10%, transparent); }
    #<?= $id ?> .sd-ico { flex: 0 0 18px; width: 18px; height: 18px; font-size: 16px; line-height: 18px;
        text-align: center; display: inline-block; }
    #<?= $id ?> .sd-ico.is-mask { background: currentColor; -webkit-mask: var(--sd-icon) center/contain no-repeat;
        mask: var(--sd-icon) center/contain no-repeat; }
    #<?= $id ?> .sd-subs { flex: 1 1 0; min-height: 0; overflow-y: auto; margin-top: 2px; scrollbar-width: thin; }
    #<?= $id ?> .sd-sub { font-size: 12px; opacity: .75; padding: 4px 6px 4px 12px; }
    #<?= $id ?> .sd-sub .sd-ico { flex-basis: 16px; width: 16px; height: 16px; font-size: 14px; line-height: 16px; }
    #<?= $id ?> .sd-sub:hover { opacity: 1; }
    @media (max-width: 640px) {
        #<?= $id ?> .sd-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; grid-auto-rows: 170px; }
        #<?= $id ?> .sd-main { font-size: 1.05em; padding: 5px; }
        #<?= $id ?> .sd-main span:last-child, #<?= $id ?> .sd-sub span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    }
</style>
<div class="report-widget" id="<?= $id ?>">
    <h3><?= $title ?></h3>

    <?php if (!$groups): ?>
        <p class="text-muted">No hay áreas disponibles para tu usuario.</p>
    <?php else: ?>
        <input
            type="search"
            class="sd-search"
            placeholder="Buscar sección…"
            autocomplete="off"
            oninput="(function(i){var q=i.value.toLowerCase().trim(),r=i.closest('.report-widget');r.querySelectorAll('[data-sd-group]').forEach(function(g){var any=false;g.querySelectorAll('[data-sd-link]').forEach(function(a){var m=!q||a.textContent.toLowerCase().indexOf(q)>-1||g.dataset.sdGroup.indexOf(q)>-1;a.style.display=m?'':'none';if(m)any=true;});g.style.display=any?'':'none';});r.querySelectorAll('details.sd-section').forEach(function(d){if(!('was' in d.dataset))d.dataset.was=d.open?'1':'';var any=Array.prototype.some.call(d.querySelectorAll('[data-sd-group]'),function(g){return g.style.display!=='none';});d.style.display=any?'':'none';d.open=q?true:d.dataset.was==='1';if(!q)delete d.dataset.was;});})(this)"
        >

        <div class="sd-scroll">
            <?php foreach ($sections as $section): ?>
                <?php if ($section['name'] !== null): ?>
                    <details class="sd-section" <?= $section['open'] ? 'open' : '' ?>>
                        <summary class="sd-head"
                            data-name="<?= e($section['name']) ?>"
                            onclick="window.aeroMenuState&&!this.closest('.report-widget').querySelector('.sd-search').value&&window.aeroMenuState.set('sd:'+this.dataset.name,!this.parentNode.open)">
                            <i class="sd-ico <?= e($section['icon']) ?>"></i>
                            <span><?= e($section['name']) ?></span>
                            <small><?= count($section['cards']) ?></small>
                        </summary>
                <?php endif ?>
            <div class="sd-grid">
                    <?php foreach ($section['cards'] as $g): ?>
                        <div class="sd-card" data-sd-group="<?= e(mb_strtolower($g['label'])) ?>">
                            <a class="sd-main" data-sd-link href="<?= e($g['url']) ?>">
                                <?php if ($g['svg']): ?>
                                    <span class="sd-ico is-mask" style="--sd-icon:url('<?= e(Url::asset($g['svg'])) ?>')"></span>
                                <?php else: ?>
                                    <i class="sd-ico <?= e($g['icon']) ?>"></i>
                                <?php endif ?>
                                <span><?= e($g['label']) ?></span>
                            </a>
                            <?php if ($g['subs']): ?>
                                <div class="sd-subs">
                                    <?php foreach ($g['subs'] as $s): ?>
                                        <a class="sd-sub" data-sd-link href="<?= e($s['url']) ?>">
                                            <?php if ($s['svg']): ?>
                                                <span class="sd-ico is-mask" style="--sd-icon:url('<?= e(Url::asset($s['svg'])) ?>')"></span>
                                            <?php elseif ($s['icon']): ?>
                                                <i class="sd-ico <?= e($s['icon']) ?>"></i>
                                            <?php else: ?>
                                                <span class="sd-ico"></span>
                                            <?php endif ?>
                                            <span><?= e($s['label']) ?></span>
                                        </a>
                                    <?php endforeach ?>
                                </div>
                            <?php endif ?>
                        </div>
                    <?php endforeach ?>
                </div>
                <?php if ($section['name'] !== null): ?>
                    </details>
                <?php endif ?>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</div>

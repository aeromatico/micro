<?php Block::put('breadcrumb') ?>
    <ul><li><a href="<?= Backend::url('aero/viral/characters') ?>">Personajes IA</a></li><li><?= e($this->pageTitle) ?></li></ul>
<?php Block::endPut() ?>
<?= Form::open(['class' => 'layout']) ?>
    <div class="layout-row"><?= $this->formRender() ?></div>
    <div class="form-buttons">
        <button type="submit" data-request="onSave" data-request-data="close:1" data-hotkey="ctrl+enter, cmd+enter" class="btn btn-primary">Guardar</button>
        <a href="<?= Backend::url('aero/viral/characters') ?>" class="btn btn-default">Cancelar</a>
        <button type="button" class="btn btn-danger oc-icon-delete pull-right" data-request="onDelete" data-load-indicator="Borrando…" data-request-confirm="¿Borrar este personaje y su video demo? El avatar de HeyGen no se toca.">Borrar</button>
    </div>
<?= Form::close() ?>

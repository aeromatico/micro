<?php Block::put('breadcrumb') ?>
    <ul><li><a href="<?= Backend::url('aero/viral/opportunities') ?>">Oportunidades</a></li><li><?= e($this->pageTitle) ?></li></ul>
<?php Block::endPut() ?>
<?= Form::open(['class' => 'layout']) ?>
    <div class="layout-row"><?= $this->formRender() ?></div>
    <div class="form-buttons">
        <button type="submit" data-request="onSave" data-request-data="close:1" data-hotkey="ctrl+enter, cmd+enter" class="btn btn-primary">Guardar</button>
        <button type="button" class="btn btn-success" data-request="onApprove" data-request-confirm="¿Aprobar y dejarla lista para tomar?">Aprobar</button>
        <button type="button" class="btn btn-danger" data-request="onReject" data-request-confirm="¿Rechazar? Escribe el motivo en las notas.">Rechazar</button>
        <button type="button" class="btn btn-default" data-request="onClose" data-request-confirm="¿Cerrar esta oportunidad?">Cerrar</button>
        <a href="<?= Backend::url('aero/viral/opportunities') ?>" class="btn btn-default pull-right">Volver</a>
    </div>
<?= Form::close() ?>

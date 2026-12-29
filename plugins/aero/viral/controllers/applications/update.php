<?php Block::put('breadcrumb') ?>
    <ul><li><a href="<?= Backend::url('aero/viral/applications') ?>">Postulaciones</a></li><li><?= e($this->pageTitle) ?></li></ul>
<?php Block::endPut() ?>
<?= Form::open(['class' => 'layout']) ?>
    <div class="layout-row"><?= $this->formRender() ?></div>
    <?php if ($formModel->payout_qr_path): ?>
        <div class="layout-row" style="padding:0 20px 20px">
            <p><strong>QR de cobro</strong> (identidad <?= e(mb_strtolower($formModel->kyc_label)) ?>)</p>
            <a href="<?= Backend::url('aero/viral/applications/payoutqr/' . $formModel->id) ?>" target="_blank" rel="noopener"><img src="<?= Backend::url('aero/viral/applications/payoutqr/' . $formModel->id) ?>" alt="QR de cobro" style="max-width:220px"></a>
        </div>
    <?php endif ?>
    <div class="form-buttons">
        <button type="submit" data-request="onSave" data-request-data="close:1" data-hotkey="ctrl+enter, cmd+enter" class="btn btn-primary">Guardar</button>
        <button type="button" class="btn btn-default" data-request="onInReview">En revisión</button>
        <button type="button" class="btn btn-success" data-request="onApprove" data-request-confirm="¿Aprobar esta postulación?">Aprobar</button>
        <button type="button" class="btn btn-warning" data-request="onRequestChanges">Pedir cambios</button>
        <button type="button" class="btn btn-danger" data-request="onReject" data-request-confirm="¿Rechazar esta postulación?">Rechazar</button>
        <a href="<?= Backend::url('aero/viral/applications') ?>" class="btn btn-default pull-right">Volver</a>
    </div>
<?= Form::close() ?>

<?php if (!$tenant): ?>
    <div class="p-4"><p>Elige un sitio para ver su diseño de portada.</p></div>
<?php else: ?>
<div class="p-4" style="max-width:900px">
    <p class="text-muted">Cada diseño queda como una versión. Míralo en vista previa y publica el que te guste; puedes volver atrás cuando quieras. Tus otras páginas (tienda, reservas, contacto) no cambian.</p>

    <?php if ($ai): ?><?= $this->makePartial('ai') ?><?php endif ?>

    <?php if (!$uploadBlocked): ?>
    <div class="card mb-4"><div class="card-body">
        <h5>Sube tu propio diseño</h5>
        <p class="text-muted mb-2">Un <code>.zip</code> con tu <code>index.html</code> (o solo el <code>.html</code>), hasta 15 MB.
        Donde quieras el formulario de contacto escribe <code>&lt;div data-aero="contacto"&gt;&lt;/div&gt;</code>; también existen <code>whatsapp</code> y <code>menu</code>.</p>
        <?= Form::open(['data-request' => 'onUpload', 'data-request-files' => true, 'data-request-flash' => true, 'data-request-validate' => true]) ?>
            <div class="d-flex gap-2 flex-wrap">
                <input type="file" name="sitio" accept=".zip,.html,.htm" class="form-control" style="max-width:380px" required>
                <button type="submit" class="btn btn-primary" data-attach-loading>Subir</button>
            </div>
        <?= Form::close() ?>
    </div></div>
    <?php endif ?>

    <div id="releaseList"><?= $this->makePartial('list') ?></div>
</div>
<?php endif ?>

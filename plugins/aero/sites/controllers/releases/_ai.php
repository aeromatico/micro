<div class="card mb-4"><div class="card-body">
    <h5>Crear con IA</h5>
    <?php $busy = $ai['run'] && in_array($ai['run']->status, ['pending', 'running'], true); ?>
    <?php if ($busy): ?>
        <p class="mb-0">⏳ Estamos creando tu portada. En modo Normal tarda unos 20 minutos y en Turbo unos 5; puedes cerrar esta página y volver luego.</p>
        <span id="aiPoll"></span>
        <script>setTimeout(function poll() { if (!document.getElementById('aiPoll')) return; oc.ajax('onRefresh'); setTimeout(poll, 15000); }, 15000);</script>
    <?php elseif (!$ai['available']): ?>
        <p class="text-muted mb-0">La creación con IA no está disponible en este momento. Vuelve a intentarlo más tarde.</p>
    <?php else: ?>
        <?php if ($ai['run'] && $ai['run']->status === 'failed'): ?>
            <p class="text-danger">El último intento no se completó (no se te cobró). Puedes volver a intentarlo.</p>
        <?php endif ?>
        <p class="text-muted">
            <?= $ai['free'] > 0 ? 'Generaciones gratis que te quedan en modo Normal: ' . (int) $ai['free'] . '.' : 'Cada generación consume créditos.' ?>
            Cuanto más nos cuentes, mejor sale.
        </p>
        <?= Form::open(['data-request' => 'onGenerate', 'data-request-files' => true, 'data-request-flash' => true]) ?>
            <label class="form-label">Modo</label>
            <div class="mb-3">
                <?php foreach ($ai['modes'] as $key => $mode): ?>
                    <?php $price = $mode['free'] && $ai['free'] > 0 ? 'Gratis' : $mode['cost']; $select = $key === 'normal' && $mode['available']; ?>
                    <label class="d-block mb-1">
                        <input type="radio" name="mode" value="<?= e($key) ?>" <?= $select ? 'checked' : '' ?> <?= $mode['available'] ? '' : 'disabled' ?> required>
                        <strong><?= e($mode['label']) ?></strong> · <?= e($price) ?>
                        <span class="text-muted"><?= e($mode['hint']) ?><?= $mode['available'] ? '' : ' (no disponible ahora)' ?></span>
                    </label>
                <?php endforeach ?>
            </div>

            <label class="form-label">¿Qué hace tu negocio y qué lo hace distinto?</label>
            <textarea name="about" class="form-control mb-3" rows="3" required></textarea>

            <label class="form-label">¿Qué quieres que haga quien visita tu página?</label>
            <select name="goal" class="form-control form-select mb-3">
                <?php foreach (\Aero\Sites\Classes\Releases\LandingArea::GOALS as $value => $label): ?>
                    <option value="<?= e($value) ?>"><?= e($label) ?></option>
                <?php endforeach ?>
            </select>

            <label class="form-label">Precios, horario, dirección y contacto</label>
            <textarea name="facts" class="form-control mb-3" rows="4"><?= e($ai['facts']) ?></textarea>

            <label class="form-label">¿Qué estilo te gusta? <span class="text-muted">(opcional)</span></label>
            <input type="text" name="style" class="form-control mb-3" placeholder="Cálido, elegante, divertido, los colores de mi marca…">

            <label class="form-label">Tus fotos y logo <span class="text-muted">(opcional, hasta 6)</span></label>
            <input type="file" name="photos[]" class="form-control mb-3" accept="image/jpeg,image/png,image/webp" multiple>

            <button type="submit" class="btn btn-primary" data-attach-loading>Crear mi portada</button>
        <?= Form::close() ?>
    <?php endif ?>
</div></div>

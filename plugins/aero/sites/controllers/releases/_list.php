<?php if (!count($releases)): ?>
    <p class="text-muted">Todavía no hay versiones: tu sitio muestra la portada del editor.</p>
<?php endif ?>
<?php foreach ($releases as $release): ?>
    <?php $published = $release->status === 'published'; ?>
    <div class="card mb-2"><div class="card-body d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <strong>#<?= $release->id ?> · <?= e(\Aero\Sites\Models\Release::SOURCES[$release->source] ?? $release->source) ?></strong>
            <?php if ($published): ?><span class="badge bg-success">Publicada</span><?php endif ?>
            <div class="text-muted small">
                <?= e($release->label) ?> · <?= e($release->created_at->timezone('America/La_Paz')->format('d/m/Y H:i')) ?> · <?= number_format($release->size_bytes / 1024, 0) ?> KB
            </div>
            <?php foreach ((array) ($release->report['warnings'] ?? []) as $warning): ?>
                <div class="small text-warning">⚠ <?= e($warning) ?></div>
            <?php endforeach ?>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-default btn-sm" href="<?= e($release->previewUrl()) ?>" target="_blank" rel="noopener">Vista previa</a>
            <?php if ($published): ?>
                <button class="btn btn-default btn-sm" data-request="onUnpublish" data-request-data="id: <?= $release->id ?>" data-request-confirm="¿Volver a la portada del editor?">Quitar de mi sitio</button>
            <?php else: ?>
                <button class="btn btn-primary btn-sm" data-request="onPublish" data-request-data="id: <?= $release->id ?>" data-request-confirm="¿Publicar esta versión como portada?">Publicar</button>
                <button class="btn btn-danger btn-sm" data-request="onDelete" data-request-data="id: <?= $release->id ?>" data-request-confirm="¿Borrar esta versión? No se puede deshacer.">Borrar</button>
            <?php endif ?>
        </div>
    </div></div>
<?php endforeach ?>

<?php $image = $formModel->preview_image; ?>
<?php if ($image): ?>
    <img src="<?= e($image) ?>" alt="Foto del avatar elegido" style="display:block;width:220px;max-width:100%;aspect-ratio:4/5;object-fit:cover;border-radius:6px">
<?php else: ?>
    <p class="help-block">Elige un avatar para ver su foto.</p>
<?php endif ?>

<?php $image = $record->photo?->getThumb(72, 72, ['mode' => 'crop']) ?: $record->preview_image; ?>
<?php if ($image): ?><img src="<?= e($image) ?>" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover"><?php endif ?>

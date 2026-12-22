<?php if ($record->photo): ?><img src="<?= e($record->photo->getThumb(36, 36, ['mode' => 'crop'])) ?>" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover"><?php endif ?>

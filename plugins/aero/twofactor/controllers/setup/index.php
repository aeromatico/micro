<?php Block::put('breadcrumb') ?>
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= Backend::url('system/settings/mysettings') ?>">Mi cuenta</a></li>
        <li class="breadcrumb-item active"><?= e($this->pageTitle) ?></li>
    </ol>
<?php Block::endPut() ?>

<div id="twofactor" style="max-width: 560px">
    <?php if ($suplantando): ?>
        <p>Estás dentro de la cuenta de otra persona. Vuelve a la tuya para cambiar esto.</p>
    <?php elseif ($row): ?>
        <?= $this->makePartial('active', ['row' => $row]) ?>
    <?php else: ?>
        <?= $this->makePartial('start') ?>
    <?php endif ?>
</div>

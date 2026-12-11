<?php
use Aero\PayExtensions\Classes\Catalog;

$user = BackendAuth::getUser();
?>
<style>
    .ext-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; align-items: start; }
    .ext-card { border: 1px solid rgba(128,128,128,.3); border-radius: 8px; padding: 18px; }
    .ext-card h4 { margin: 0 0 4px; }
    .ext-card ol { padding-left: 18px; margin: 14px 0 0; }
    .ext-card li { margin-bottom: 6px; }
    .ext-soon { opacity: .6; }
</style>

<div class="padded-container">
    <p>Cobra con QR en tu tienda aunque no esté en Market. Descarga el plugin de tu plataforma e instálalo.</p>

    <div class="ext-grid">
        <?php foreach ($extensions as $key => $item): ?>
            <?php $available = Catalog::isAvailable($item) ?>
            <div class="ext-card <?= $available ? '' : 'ext-soon' ?>">
                <h4><?= e($item['name']) ?></h4>
                <p class="help-block"><?= e($item['platform']) ?><?= $available ? ' · versión ' . e(Catalog::version($item)) : '' ?></p>

                <?php if ($available): ?>
                    <a class="btn btn-primary" href="<?= Backend::url('aero/payextensions/extensions/download/' . $key) ?>">
                        <i class="icon-download"></i> Descargar .zip
                    </a>
                    <ol>
                        <?php foreach ($item['steps'] as $step): ?>
                            <li><?= e($step) ?></li>
                        <?php endforeach ?>
                    </ol>
                    <p style="margin-top:12px">
                        <?php if ($user->hasAccess('aero.pay.manage_accounts')): ?>
                            <a href="<?= Backend::url('aero/pay/apitokens') ?>">API keys</a> ·
                            <a href="<?= Backend::url('aero/pay/bankaccounts') ?>">Cuentas bancarias</a>
                        <?php endif ?>
                    </p>
                <?php else: ?>
                    <span class="btn btn-default disabled">Próximamente</span>
                <?php endif ?>
            </div>
        <?php endforeach ?>
    </div>
</div>

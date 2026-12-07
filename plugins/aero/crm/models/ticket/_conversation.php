<?php
$replies = $formModel->replies()->with(['user', 'frontendUser'])->get();
$me = BackendAuth::getUser();
?>
<div id="ticket-conversation">
<?php if ($replies->isEmpty()): ?>
    <p class="text-muted">Todavía no hay respuestas.</p>
<?php else: foreach ($replies as $r): ?>
    <div style="<?= Aero\Crm\Classes\Md::bubbleStyle($r->is_internal ? 'internal' : ($r->author_type === 'customer' ? 'customer' : 'agent')) ?>">
        <div class="text-muted" style="font-size:12px">
            <strong><?= e($r->author_label) ?></strong>
            <?php if ($r->author_type === 'customer'): ?>· <em>cliente</em><?php endif ?>
            · <?= $r->created_at->format('d/m/Y H:i') ?>
            <?php if ($r->is_internal): ?>· <em>nota interna</em><?php endif ?>
        </div>
        <div><?= $r->body_html ?></div>
        <?php if ($r->author_type === 'agent' && $me && ($me->is_superuser || $r->user_id === $me->id)): ?>
            <div style="margin-top:6px;font-size:12px">
                <a href="javascript:;" data-control="popup" data-handler="onEditReplyForm"
                   data-request-data="ticket_id: <?= $formModel->id ?>, reply_id: <?= $r->id ?>">Editar</a>
                ·
                <a href="javascript:;" class="text-danger" data-request="onDeleteReply"
                   data-request-data="ticket_id: <?= $formModel->id ?>, reply_id: <?= $r->id ?>"
                   data-request-confirm="¿Eliminar esta respuesta? No se puede deshacer."
                   data-request-loading="#ticket-conversation">Eliminar</a>
            </div>
        <?php endif ?>
    </div>
<?php endforeach; endif ?>
</div>

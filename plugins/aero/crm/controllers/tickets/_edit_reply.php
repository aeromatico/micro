<?= Form::open(['id' => 'editReplyForm']) ?>
    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
    <input type="hidden" name="reply_id" value="<?= $reply->id ?>">
    <div class="modal-header">
        <button type="button" class="btn-close" data-dismiss="popup"></button>
        <h4 class="modal-title">Editar respuesta</h4>
    </div>
    <div class="modal-body">
        <?php if (!$reply->is_internal): ?>
            <p class="text-muted" style="font-size:12px">El solicitante ya pudo haber leído el texto original; el cambio se verá al recargar su vista.</p>
        <?php endif ?>
        <textarea name="body" rows="8" class="form-control" style="width:100%"><?= e($reply->body) ?></textarea>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-primary" data-request="onEditReply" data-attach-loading>Guardar</button>
        <button type="button" class="btn btn-default" data-dismiss="popup">Cancelar</button>
    </div>
<?= Form::close() ?>

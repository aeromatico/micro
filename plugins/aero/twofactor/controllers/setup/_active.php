<h3>Verificación activa</h3>
<p>Tu cuenta pide un código de Google Authenticator al entrar. Te quedan <strong><?= count((array) $row->recovery_codes) ?></strong> códigos de recuperación.</p>

<?= Form::open(['data-request-flash' => true]) ?>
    <div class="form-group">
        <label class="form-label" for="tf-password">Tu contraseña actual</label>
        <input type="password" name="password" id="tf-password" class="form-control" autocomplete="current-password">
    </div>
    <div class="form-group">
        <label class="form-label" for="tf-code">Código de la aplicación</label>
        <input type="text" name="code" id="tf-code" class="form-control" autocomplete="one-time-code" maxlength="20">
    </div>
    <button type="button" class="btn btn-secondary" data-request="onRenewCodes" data-request-flash data-request-confirm="Los códigos de recuperación anteriores dejarán de servir. ¿Seguir?">Generar códigos nuevos</button>
    <button type="button" class="btn btn-danger" data-request="onDisable" data-request-flash data-request-confirm="Tu cuenta quedará protegida solo por la contraseña. ¿Desactivar?">Desactivar</button>
<?= Form::close() ?>

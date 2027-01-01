<h3>Escanea este código</h3>
<p>En Google Authenticator toca <strong>+</strong>, elige <strong>Escanear un código QR</strong> y apunta a la imagen.</p>

<div style="background:#fff; display:inline-block; padding:8px; border-radius:8px"><?= $svg ?></div>

<p>¿No puedes escanearlo? Escribe esta clave a mano:<br>
    <code style="word-break:break-all"><?= e(implode(' ', str_split($secret, 4))) ?></code></p>

<?= Form::open(['data-request' => 'onConfirm', 'data-request-flash' => true]) ?>
    <div class="form-group">
        <label class="form-label" for="tf-code">Código de 6 dígitos que aparece en la aplicación</label>
        <input type="text" name="code" id="tf-code" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
    </div>
    <button type="submit" class="btn btn-primary" data-load-indicator="Activando…">Activar</button>
<?= Form::close() ?>

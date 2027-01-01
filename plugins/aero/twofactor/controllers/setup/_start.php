<h3>Protege tu cuenta con Google Authenticator</h3>
<p>Al entrar, además de la contraseña, se pedirá un código que solo muestra tu teléfono. Instala la aplicación antes de seguir.</p>

<?= Form::open(['data-request' => 'onStart', 'data-request-flash' => true]) ?>
    <div class="form-group">
        <label class="form-label" for="tf-password">Tu contraseña actual</label>
        <input type="password" name="password" id="tf-password" class="form-control" autocomplete="current-password" required>
    </div>
    <button type="submit" class="btn btn-primary" data-load-indicator="Comprobando…">Empezar</button>
<?= Form::close() ?>

<h2>Verificación en dos pasos</h2>

<p>Escribe el código de 6 dígitos que muestra Google Authenticator para Market.</p>

<?= Form::open() ?>
    <input type="hidden" name="postback" value="1" />

    <div class="form-elements" role="form">
        <div class="form-group">
            <label class="form-label" for="code-input">Código</label>
            <input
                type="text"
                name="code"
                id="code-input"
                class="form-control"
                autocomplete="one-time-code"
                autocapitalize="off"
                spellcheck="false"
                maxlength="20"
                required
                autofocus />
            <p class="form-text">¿Sin el teléfono? Usa uno de tus códigos de recuperación.</p>
        </div>

        <button type="submit" class="btn btn-primary login-button">Entrar</button>

        <p class="pull-right forgot-password">
            <a href="<?= Backend::url('backend/auth/signout') ?>">Salir</a>
        </p>
    </div>
<?= Form::close() ?>

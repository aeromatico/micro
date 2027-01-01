<h3><?= $nueva ? 'Verificación activada' : 'Códigos nuevos' ?></h3>
<p><strong>Guarda estos códigos fuera del teléfono.</strong> Cada uno sirve una vez para entrar si lo pierdes. No se volverán a mostrar.</p>

<pre style="font-size:16px; line-height:1.8"><?php foreach ($codes as $code): ?><?= e($code) . "\n" ?><?php endforeach ?></pre>

<a class="btn btn-primary" href="<?= Backend::url('aero/twofactor/setup') ?>">Ya los guardé</a>

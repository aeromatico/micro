# Mia en viral

Asistente gratis a la cabeza de cada formulario donde se genera; en las demás páginas, solo flotante. En Videos IA y Ads IA es **orquestadora** (bosquejo, propone el formulario, opina sobre lo que se va llenando, se acopla a la derecha en escritorio); en lo demás, **asistente**.

## Flotante
El botón «bot» sale en todo el sitio y abre el mismo chat de la página; se oculta mientras la columna está acoplada (escritorio). Las páginas sin formulario usan el área `sitio`, que pone `layouts/main.htm`. En créditos, aplicar, contratar y la lista de avatares tampoco hay chat arriba (`only=true`): solo lo llevan las páginas donde se genera, y la ventana de cada avatar. La conversación es por área: no pasa de una página a otra distinta.

## Enseñarle un generador nuevo
1. Crear `plugins/aero/viral/mia/<area>.md`: cabecera (`nombre`, `url`, `modo: orquestador|asistente`, `orden`, `saludo`, `atajos`) y el manual: qué hace, campos, consejos, límites. Si es orquestador, una sección `## Bosquejo` con un ejemplo entre `:::bosquejo` y `:::`.
2. En la página: `[viralMia]` con `area = "<area>"` y, justo antes del formulario, `{% partial 'mia' form='#id-del-form' %}`. Para que se acople, ambos van dentro de `<div class="vl-work">`.
3. Nada más: los campos y opciones los lee de la página, los precios de Créditos → Acciones (`viral.*`) y los estilos de video de `styles/*/GUIDE.md` y `catalog.txt`. `MiaTest` falla si un generador no tiene a Mia o su manual.

Los datos personales, claves y archivos no salen del formulario (ver `PRIVATE` y `SKIP` en `themes/viral/assets/js/mia.js`).

## Piezas
- `classes/mia/`: `Guide` (lo que sabe), `Form` (campos), `Mia` (conversación), `instrucciones.md` (carácter y reglas).
- Ruta `POST viral/mia`: respuesta en vivo. Usa el conector del modo normal (`ViralAi`, DeepSeek).
- `aero_viral_mia_sessions`: un proyecto por fila; sin cuenta pasan a la cuenta al entrar y se borran a los 30 días sin uso.
- Límite por hora: 40 mensajes sin cuenta (por conexión), 120 con cuenta. Las opiniones automáticas también cuentan: una cada 25 s y 15 por visita, como máximo.

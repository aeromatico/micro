# Videos IA por terminal — guía para una sesión de trabajo

El usuario conversa y la sesión ejecuta. Todo lo que se crea aquí aparece en https://viral.com.bo/videos-ia
(entrando como administrador en /backend de ese dominio), así se revisa en pantalla.

## Ciclo
1. `bin/viral-video opciones` — plantillas, voces, música, tipos de escena, límites.
2. Conversar el guion y las indicaciones antes de generar: **crear gasta caracteres de ElevenLabs**.
3. `crear` → `cuadros <id>` (mirar la hoja de contacto con Read) → comentar.
4. Ajustar con `escenas <id>` + editar el JSON + `corregir <id> --escenas=…` (no gasta voz).
5. Cuando guste: `plantilla <id> --nombre="…"`.

## Cuenta y recursos
Lo que crea el CLI (y el administrador en pantalla) queda en la cuenta del tenant **master** y se ve en
`/panel`. Los recursos van en carpetas de la biblioteca:

    bin/viral-video carpetas
    bin/viral-video subir --folder="HOST" --recurso="/ruta/clip.mp4::presentación" --rol=presenter
    bin/viral-video recursos --folder="HOST"
    bin/viral-video crear --folder="HOST" --brand_name=ACME --voice=<id> --guion=/ruta/guion.txt
    bin/viral-video borrar 5

Estilo ilustrado y voces de Fish Audio: `bin/viral-video guia` (docs/guia-relato-ilustrado.md).

## Comandos (desde la raíz del proyecto)
    bin/viral-video lista
    bin/viral-video ver 5
    bin/viral-video crear --preset=bolivia-host --esperar
    bin/viral-video crear --brand_name=ACME --voice=<id> --guion=/ruta/guion.txt \
        --recurso="/ruta/foto.jpg::nuestro local" --logo=/ruta/logo.png --music="motivated-14108.mp3" --esperar
    bin/viral-video escenas 5 > /ruta/escenas.json
    bin/viral-video corregir 5 --escenas=/ruta/escenas.json --esperar
    bin/viral-video corregir 5 --music="" --accent="#ff8800" --esperar
    bin/viral-video cuadros 5

- El cron produce la cola cada minuto, de uno en uno; un video tarda unos 5 minutos. Con `--esperar`
  conviene `timeout` de 10 min o segundo plano.
- `--escenas` permite que la propia sesión escriba el guion gráfico en vez de DeepSeek. Campos por tipo:
  `Storyboard::CATALOG`; dibujo: `engine/engine.py`.
- `corregir` crea un video nuevo y conserva el anterior. Para cambiar el guion hay que usar `crear`.
- Una escena nueva se agrega en `Storyboard` (TYPES + CATALOG) y `engine.py` (`s_<tipo>` + `style.css`).

## Paridad CLI ↔ pantalla ↔ MCP
Las reglas viven en `VideoFactory`; CLI y pantalla solo la llaman. `AiVideoTest` falla si el formulario
tiene un campo que el CLI no. Orden acordado: se resuelve por CLI, luego GUI, luego MCP.

| Capacidad | CLI | Pantalla | MCP |
|---|---|---|---|
| Crear (plantilla o desde cero) | sí | sí | no |
| Ver estado y descargar | sí | sí | no |
| Guardar plantilla | sí | sí (admin) | no |
| Corregir sin pagar voz | sí | sí (panel, admin) | no |
| Carpetas de recursos | sí | sí | no |
| Borrar | sí | sí | no |
| Editar o traer escenas propias | sí | **no** | no |
| Hoja de cuadros | sí | no (se ve el video) | no |

Al añadir algo, actualizar esta tabla.

## Aparte
`bin/video-cli` es otra herramienta (videos explicativos de Market en `videos/`), no usa Videos IA.

## Estilos con carpeta propia
`styles/<estilo>/` = `look.py` (dibujo), `style.css`, `catalog.txt` (instrucciones para la IA) y `GUIDE.md`.
La plantilla está en `presets/<slug>/` y se instala con `VideoPresets::install(slug, nombre)`.
- `bin/viral-video guia --preset=pizarra|collage|monigote`
- `--layout=split` (o `--layout=""` para completa) en cualquier estilo: el contenido arriba y tus fotos abajo. Cada escena puede pedir `"fotos": ["imagen1"]` (1 a 3); si no, se van rotando. Necesita al menos una foto.
- `--sfx=1|0` efectos de sonido (`engine/sfx/`, licencia Pixabay en `CREDITS.md`).
- `--music=gen:calma|alegre|suspenso|energia|8bit` música propia (`engine/music.py`), sin costo; `--music=""` sin música.
- Fuentes manuscritas y de titular: Caveat, Patrick Hand, Anton (OFL) y Special Elite (Apache 2.0), de Google Fonts.

# Estilo «Relato ilustrado»

Láminas fijas con movimiento mínimo, subtítulos sobrios, dos voces y muy poca música.

## Para llegar al resultado
- Una ilustración por momento, horizontal (3:2), mismo estilo, fondo claro y un solo color de acento.
- Carpeta con las imágenes numeradas en orden (01, 02…) y una descripción de cada una.
- Guion: un párrafo por idea. «—» al inicio = lo dice el personaje. «# 2030 | Un año después…» = cartel final (no se lee).
- Voces: `--voice=fish:<id>` (relator) y `--voice2=fish:<id>` (personaje). Los ID salen de fish.audio.
- Música solo en las escenas con `"music": true` (por defecto, la última).
- Parpadeos o boca: sube un video corto de esa lámina y usa `"video"` en su escena.

## Comandos
    bin/viral-video subir --folder="MI HISTORIA" --recurso="/ruta/01.webp::la ciudad" --recurso="/ruta/02.webp::la calle"
    bin/viral-video crear --preset=relato-ilustrado --folder="MI HISTORIA" --guion=/ruta/guion.txt --esperar
    bin/viral-video cuadros <id>
    bin/viral-video escenas <id> > escenas.json
    bin/viral-video corregir <id> --escenas=escenas.json --esperar   # no vuelve a pagar la voz

## Requisito
La llave de Fish Audio se carga en el panel: Viral → Llaves de proveedores → proveedor «Fish Audio (voz)».

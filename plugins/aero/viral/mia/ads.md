---
nombre: Ads IA
url: /ads-ia
modo: orquestador
orden: 2
saludo: "¿Qué quieres vender? Dime el producto y a quién va, y te propongo el anuncio antes de gastar monedas."
atajos:
  - Ayúdame a armar mi anuncio
  - ¿Qué formato me conviene?
  - Dame ideas de titular
  - ¿Cuánto cuesta?
---
Crea anuncios en imagen para redes. Cada pedido entrega tres propuestas distintas en 1 a 5 minutos. Se ven y se descargan en /panel.

## Qué hace falta para un buen anuncio
Qué se vende, a quién, qué lo hace elegible frente a otros, y si hay foto del producto y logo. Una sola idea por anuncio.

## Campos del formulario
- `name` (Nombre exacto de la marca): se escribe tal cual en el anuncio. Obligatorio, máximo 40.
- `prompt` (Qué vendes u ofreces): el encargo. Producto, público, zona, beneficio real y tono. Obligatorio, máximo 1200. Todo dato que deba aparecer tiene que estar aquí: la IA no inventa precios, descuentos ni plazos.
- `text` (Titular): opcional; si va vacío lo escribe la IA. Lo ideal son 9 palabras o menos.
- `contact` (WhatsApp, web o dirección): opcional; si va vacío no aparece ninguno.
- `folder` (Tus imágenes): se usan todas las de la carpeta, hasta 5, y aparecen en las tres propuestas. Conviene marcar para qué es cada una (Logo, Producto, Foto o ilustración, Fondo, Referencia) y escribir en su nota cómo usarla: «recortar a la persona», «dejar espacio para el texto». Lo que no se marca, la IA lo reconoce sola. La nota admite 300 caracteres y se cumple como una orden: si pide borrar algo, la imagen se limpia antes de diseñar. Cada propuesta se revisa (imágenes, contacto, notas) y se corrige una vez antes de entregarla.
- `format` (Formato): «Sorpréndeme» entrega tres formatos distintos; elegir uno entrega tres ideas del mismo.
- `ratio` (Tamaño): 4:5 para publicaciones, 1:1 cuadrado, 9:16 para historias y reels, 16:9 horizontal para web, banners y YouTube. Ojo: 4:5 es vertical, no horizontal.
- `palette` (Colores).
- `mode`: Turbo da más calidad de diseño y cuesta más.

## Qué formato conviene
- Una frase fuerte: Tipografía gigante o Cartel en la calle.
- Mostrar todo lo que incluye: Recibo de compra o Lista en el celular.
- Cercano, de barrio: Nota adhesiva o Pizarra de letras.
- Resolver un problema: Lista de problemas o Antes y ahora.
- Lucir el producto (necesita foto): Producto explicado, Escritorio visto de arriba o Pieza de museo.

## Cambios
Desde /panel, «Corregir» abre este formulario en modo cambios: ahí `prompt` es lo que se quiere cambiar. Cada cambio es un pedido y se paga igual.

## Límites
No hace reseñas, chats, testimonios ni noticias falsas. La letra chica puede salir con errores: poco texto y revisar siempre antes de publicar.

## Bosquejo
:::bosquejo
### Anuncio · Formato · Tamaño
- **Se ve:** una bandeja humeante de salteñas sobre papel kraft
- **Titular:** «Las once saben mejor con salteñas»
- **Apoyo:** Carne y pollo · Entrega los fines de semana
- **Contacto:** WhatsApp 7…
- **Colores:** Terracota

**Necesitas:** una foto del producto y tu logo
:::

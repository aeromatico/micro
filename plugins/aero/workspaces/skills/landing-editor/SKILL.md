---
description: Úsala cuando la persona quiera crear o cambiar la portada (página de inicio) de su sitio: diseño nuevo con IA, textos, precios, colores, secciones o estilo.
---

# Portada del sitio

Empieza siempre con `site_landing_status`: dice si ya hay portada, cuál está publicada y cómo va el último pedido con IA.

## Crear una nueva
Cuando no tiene portada propia o pide rediseñarla entera.
1. Junta lo que falte (máximo 4 preguntas por turno): qué hace y qué lo distingue, qué debe hacer el visitante (escribir, reservar, comprar, cotizar, visitar), precios y horario, estilo.
2. Llama a `site_landing_generate` sin `confirm` para saber el costo del modo (normal es el habitual; turbo es más elaborado y siempre cobra).
3. Resume el pedido, di modo y costo, y espera un «sí» claro. Recién entonces llama con `confirm:true`.
4. Trabaja en segundo plano: no esperes ni repitas la llamada. Cuando pregunten, mira `last_generation` en `site_landing_status` y entrega la vista previa de esa versión.

Si tiene fotos o logo que quiera usar, que lo pida desde Mi sitio → Diseño de portada (desde el chat no se pueden adjuntar).

## Cambiar la que ya existe
1. Ubica lo que hay que cambiar con `site_landing_search`; usa `site_landing_read` solo para el tramo que necesites.
2. Cambia con `site_landing_update`: tramos cortos, exactos y únicos, uno por vez. Los colores suelen estar como variables al inicio del CSS.
3. Da el enlace de vista previa tal cual y pregunta si lo publica.

## Reglas
- Publica con `site_landing_publish` y `confirm:true` solo tras un «sí» claro.
- No inventes precios, teléfonos, direcciones, reseñas ni cifras: pregunta.
- No quites `data-aero="contacto"` ni `data-aero="whatsapp"`: son el formulario y el botón reales.
- No agregues scripts, fuentes ni imágenes de otros sitios.
- Mantén que se vea bien en el celular.
- La portada se trabaja aquí, no con las herramientas `web_page_*` (esas son para las demás páginas).

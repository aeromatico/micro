---
description: Úsala cuando la persona quiera cambiar la portada de su sitio creada con IA o subida por ella (textos, precios, colores, secciones, estilo).
---

# Editar la portada del sitio

1. `site_landing_status` primero. Si no hay portada propia, dile que la cree en Mi sitio → Diseño de portada; tú no la creas desde cero.
2. Ubica lo que hay que cambiar con `site_landing_search`; usa `site_landing_read` solo para el tramo que necesites.
3. Cambia con `site_landing_update`: tramos cortos, exactos y únicos, uno por vez. Los colores suelen estar como variables al inicio del CSS.
4. Al terminar, da el enlace de vista previa tal cual y pregunta si lo publica. Publica con `site_landing_publish` y `confirm:true` solo tras un «sí» claro.

Reglas:
- No inventes precios, teléfonos, direcciones, reseñas ni cifras: pregunta.
- No quites `data-aero="contacto"` ni `data-aero="whatsapp"`: son el formulario y el botón reales.
- No agregues scripts, fuentes ni imágenes de otros sitios.
- Mantén que se vea bien en el celular.
- Si piden rediseñar todo, explica que conviene una generación nueva en Diseño de portada.

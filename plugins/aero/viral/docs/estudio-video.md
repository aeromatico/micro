# Estudio de video en Aero.Viral — diseño (2026-12-28, sin implementar)

## Objetivo
Elegir un estilo, escribir un prompt y recibir un video vertical con la calidad del video de
referencia ("How People Make These Animated Videos With Claude": 48 s, 9:16). Cobra créditos.
Pruebas con una sesión de Claude; después por API con DeepSeek V4 Flash.

## Qué hacía Aero.Producer (lo que se conserva o se pierde)
| Pieza | Cómo funcionaba | Destino |
|---|---|---|
| Llaves (`aero_producer_credentials`, 2) | ElevenLabs y HeyGen cifradas, solo plataforma | Migrar a viral ANTES de borrar |
| `HeyGen` / `ElevenLabs` | Clientes mínimos; Viral ya los usa (`VideoStudio`) | Mover a `viral/classes/providers/` |
| Estilos (2) | presenter/explainer, costo, `credit_type`, `motion_prompt`, máx. segundos | Reemplazar por el catálogo nuevo |
| Voces (0) | Catálogo curado | Recrear en viral |
| Pedidos (0) | borrador → cola → producción → listo/fallido | Reemplazar |
| Producción | ElevenLabs → asset HeyGen → video → consulta cada 30 s → Medios | Reutilizar el patrón |
| Cobro | `Credits::chargeRaw` idempotente, reembolso único si falla | Reutilizar |
| Proyectos (2) + Importer | Traía `videos/*` de video-cli con título, descripción, etiquetas | Decidir |
| YoutubeBridge | Borrador privado en Aero.Youtube | Decidir |

Referencias externas a retirar: `viral/classes/VideoStudio.php`, `viral/tests/VideoStudioTest.php`,
`mcp/resources/_excluded.php`, `sites/updates/grant_producer_to_tenant_admin.php`.
Borrado: nunca `plugin:refresh`/`rollback`. Primero migrar, luego `plugin:disable`, y al final quitar la
carpeta; las tablas se eliminan con una migración explícita de viral cuando todo esté probado.

## Arquitectura
Un solo contrato: el **guion gráfico (JSON)**. El modelo no escribe código de animación.

    estilo + prompt
      → LLM: storyboard.json   (Claude en pruebas, DeepSeek V4 Flash por API)
      → validador PHP          (esquema; si falla, se le devuelve el error, máx. 2 veces)
      → voz ElevenLabs         (/with-timestamps: audio + tiempo de cada carácter)
      → [opcional] HeyGen      (presentador con ese mismo audio)
      → render determinista    (plantilla del estilo + keyframes)
      → ffmpeg                 (mezcla, música con ducking, normalizado)
      → Medios/S3 + créditos

Así DeepSeek y Claude producen lo mismo y el resultado no depende de que el modelo programe bien.

Cada estilo es una carpeta ("skill"):

    viral/styles/<estilo>/
      SKILL.md        # cómo escribir el guion; es también el system prompt de DeepSeek
      schema.json     # escenas y componentes permitidos
      template/       # composición y componentes animados
      assets/         # personaje (bocas, ojos, poses), fondos, SFX, fuentes, música

Componentes mínimos para la referencia: subtítulo de 2 palabras con resaltado, ventana de app
simulada, tarjetas, pasos 1-2-3, teléfono, metáfora (batería), comentario/CTA, transición de papel.

## Subtítulos (sugerencia)
Tiempos de `ElevenLabs /with-timestamps` agrupados por palabra. Exactos, sin Whisper ni GPU.
La voz siempre sale de ElevenLabs, también cuando HeyGen anima al presentador.

## Estilos iniciales
1. **Papel recortado** (la referencia): personaje por capas; bocas sincronizadas con los tiempos de voz.
   Sin HeyGen. Las ilustraciones se generan una vez por estilo (conector de imagen existente), no por video.
2. **Presentador latino**: looks de HeyGen curados a mano (la API no trae etnia ni etiquetas) + los 12
   personajes IA actuales. HeyGen solo en gancho y cierre; el resto son gráficos (baja el costo).

## Motor de render: decisión pendiente
- **HyperFrames (recomendado)**: Apache-2.0, ya instalado y usado en `videos/` y `market-video`.
- **Remotion**: gratis hasta 3 personas en la empresa; si son más, licencia (automatización:
  US$0,01 por render, mínimo US$100/mes). Confirmar en remotion.dev/docs/license.

## Costo estimado por video de 45–50 s (cifras de terceros, verificar)
| | Papel recortado | Presentador (todo en pantalla) |
|---|---|---|
| LLM (DeepSeek Flash) | < US$0,01 | < US$0,01 |
| Voz ElevenLabs (~700 car.) | ~US$0,10–0,20 | igual |
| HeyGen | 0 | ~US$0,80 a 3,90 según motor |
| Render | CPU propia | CPU propia |

Saldo API de HeyGen hoy: **US$3,86** (1 o 2 videos de presentador completos).

## Cuentas, créditos e interfaz (decidido el 2026-12-28)
Un plugin, una API, una interfaz y una billetera; solo cambia cómo se identifica la persona.

    Panel (usuario backend) ─┐
                             ├─► cuenta = tenant ─► API Viral ─► créditos y videos
    viral.com.bo (RainLab) ──┘

- El cliente del panel usa su tenant. El usuario web recibe en su primer uso un tenant ligero
  (sin sitio, dominio ni plan), marcado como "viral", enlazado en una tabla propia `aero_viral_accounts`.
- NO usar `aero_sites_tenant_users`: `addUser`, `isAccessibleBy` y `accessibleFor` guardan ahí ids de
  usuario backend, y la relación `Tenant::users` y la pestaña de RainLab guardan ids de usuario web
  (riesgo de cruce de accesos; corregir aparte).
- Los tenants ligeros deben excluirse de listas, renovaciones y avisos de sitios. Revisar antes de crearlos.
- La interfaz vive en el plugin: el tema viral la monta en viral.com.bo y el panel la muestra en un
  iframe servido desde su mismo dominio (usa la sesión ya abierta).
- La API resuelve el tenant desde la sesión; el cliente nunca envía `tenant_id`.
- Cobro con `Aero\Credits` (reserva al pedir, reembolso si falla). Precio por estilo y duración.

## Servidor
6 núcleos, 11 GB RAM, ~11 GB de disco libres (90 % usado), es producción: un render a la vez, `nice`,
cola propia, borrar temporales y guardar finales en S3 (`ViralStorage`).

## Fases
1. Prueba en sesión: estilo "Papel recortado", un video de 45 s con guion en español. Sin tocar Producer.
2. Comparar con la referencia y ajustar el estilo.
3. Estilo "Presentador latino" (un video corto, por el saldo).
4. Viral: llaves, proveedores, catálogo, pedidos, cola, créditos, pantalla.
5. Conectar DeepSeek V4 Flash y probar el mismo contrato.
6. Retirar Aero.Producer.

## Implementado (2026-12-28): Videos IA

- Página `/videos-ia` del tema viral (solo permiso `aero.viral.superadmin`, sin créditos todavía).
  `/videos` no sirve: es una carpeta del proyecto.
- Flujo: pedido → `aero_viral_ai_videos` → `viral:render-videos` (cron cada minuto, de uno en uno)
  → voz ElevenLabs con tiempos → guion gráfico JSON (DeepSeek V4 Flash) → `engine/engine.py` → HyperFrames.
- Plantillas en `aero_viral_video_presets`; las de fábrica en `presets/{slug}/`. Una plantilla guarda
  marca, voz, música, indicaciones, guion y el guion gráfico aprobado (se reutiliza si no cambia el texto).
- Pendiente: créditos y cuentas, acceso de usuarios, API, administrar/borrar plantillas,
  sacar la llave de ElevenLabs de Aero.Producer antes de eliminarlo.
- Decidido 2026-12-28: sin videos gratis (solo créditos) y panel propio simplificado.
- Recursos: imágenes y videos (escenas `photo` y `clip`), logo y audio propio. Límite 45 MB por envío
  (PHP y nginx admiten 50). Música por API: Jamendo solo es gratis para uso no comercial.
- Créditos (hecho): acción `viral.video` (provisional 10 monedas de plata, editable en Créditos → Acciones).
  Billetera por cuenta: `tenant_id = 1.000.000.000 + id de usuario`, sin crear tenants en Sites.
  Se cobra al aceptar el pedido y se devuelve si falla. Recarga por QR en `/panel` (1, 5 o 10 videos).

## Retiro de Aero.Producer (2026-12-29)
- Las llaves (`aero_viral_provider_keys`, panel Viral → Llaves de proveedores) y los clientes de HeyGen y ElevenLabs
  (`classes/providers/`) ya son de viral. El plugin quedó desactivado.
- Falta, tras la prueba con voz real: borrar `plugins/aero/producer` y sus tablas `aero_producer_*`.

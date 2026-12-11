=== Aero Pay para WooCommerce ===
Contributors: aero
Tags: woocommerce, pagos, qr, bolivia, bnb
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 8.0
WC requires at least: 7.0
WC tested up to: 9.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Cobra con QR bancario boliviano directo en el checkout de WooCommerce, usando tu cuenta de Aero Pay.

== Description ==

Este plugin agrega una pasarela de pago a WooCommerce que genera un QR bancario dinámico (BNB, Banco Económico, etc.) por cada pedido, usando la API de Aero Pay (`api/v1/pay`).

* El cliente escanea el QR en la página de "Pedido recibido" y paga desde su app bancaria.
* El pedido pasa a "Procesando" automáticamente al instante, por webhook.
* Si el webhook no está configurado o tarda, un chequeo periódico en el navegador del cliente confirma el pago igual.
* El QR vale los días que configures y el pedido se cancela si nadie paga.
* Funciona en el checkout clásico y en el checkout por bloques.
* Cada pago queda registrado en Aero con la tienda de la que vino.

Solo soporta pagos en bolivianos (BOB): es lo único que puede confirmarse desde afuera del backend de Aero sin intervención manual.

== Instalación ==

1. Sube la carpeta `aero-pay-woocommerce` a `/wp-content/plugins/` y activa el plugin (o instala el .zip desde Plugins → Añadir nuevo).
2. En Aero: Pagos → API Tokens (o API Keys), crea una key con los permisos `qrbo.qr.create`, `qrbo.qr.read` y `qrbo.qr.cancel`.
3. En Aero: Pagos → Cuentas bancarias → tu cuenta → pestaña Webhooks → "Generar secreto".
4. En WooCommerce → Ajustes → Pagos → "Aero Pay (QR bancario)", completa:
   * Nombre de esta tienda: así identificarás sus pagos en Aero.
   * URL de la API: `https://market.com.bo`, sin `/api` al final.
   * API key: la del paso 2.
   * Secreto del webhook: el del paso 3.
5. Activa la pasarela y listo. No hay que pegar ninguna URL en Aero.

== Varias tiendas ==

Puedes instalar el plugin en varias tiendas con la misma cuenta bancaria y el mismo secreto. Cada cobro guarda el nombre y la dirección de la tienda, el aviso de pago llega a la tienda que lo generó y en Aero puedes filtrar las transacciones por tienda.

== Preguntas frecuentes ==

= ¿Funciona con otras monedas? =

No. La API pública de Aero Pay solo permite BOB desde afuera del backend. Si tu tienda no factura en bolivianos, este método de pago no estará disponible.

= ¿Qué pasa si no configuro el webhook? =

El plugin sigue funcionando: el navegador del cliente pregunta el estado cada pocos segundos mientras espera en la página de pago. El webhook solo hace la confirmación más rápida y no depende de que el cliente deje la pestaña abierta.

== Changelog ==

= 1.1.0 =
* Corrige el vencimiento: el pedido ya no se cancela antes de que el cliente pueda pagar.
* Compatible con el checkout por bloques.
* Cada cobro registra la tienda de origen; varias tiendas pueden compartir una cuenta.
* Soporta cuentas que cobran redirigiendo al proveedor.
* Ya no se suma impuesto sobre el total del pedido.

= 1.0.0 =
* Primera versión: pasarela de QR bancario, confirmación por webhook y por sondeo, cancelación automática por vencimiento.

# Función: Conectar cuenta

**Ruta:** `Hello → Conectar cuenta`
**Controlador:** `Aero\Hello\Controllers\Connect`
**Modelo:** `Aero\Hello\Models\Account`
**Permiso:** `aero.hello.manage_accounts`

Vincula un número de WhatsApp a tu negocio. La pantalla tiene **dos pestañas**,
una por cada forma de conectar.

> [!TIP]
> ¿No sabes cuál te conviene? Ver la [comparación completa](hello-comparativa).

## Pestaña WhatsApp Web (por QR)

Conexión **self-service** e inmediata:

1. Ponle un **nombre** a la conexión (el número o el negocio).
2. Elige el método: **QR** o **código de emparejamiento** (con teléfono).
3. Escanea el QR (o ingresa el código) desde WhatsApp → *Dispositivos
   vinculados*.
4. Al conectar, la cuenta queda disponible para redactar, bandeja y bots.

Cada vinculación en curso solo la puede completar o cancelar el negocio que la
inició. Si la vinculación caducó, cancela y vuelve a empezar. Un número ya
registrado por otro no se puede vincular.

> [!NOTE]
> WhatsApp Web puede no estar disponible en tu instalación; en ese caso la
> pantalla te indica que uses la pestaña de Cloud API.

## Pestaña WhatsApp Cloud API (tu propia cuenta de Zernio)

Conectas la API oficial de WhatsApp Business con **tu propia cuenta de Zernio**:

1. En [zernio.com](https://zernio.com), conecta tu número de WhatsApp en un perfil.
2. En tu cuenta de Zernio, crea una **API key** con permiso de lectura y
   escritura, incluidos los webhooks.
3. Pégala en el campo **API key de Zernio** y pulsa **Buscar mis perfiles**.
4. Elige el **perfil a conectar** y pulsa **Conectar**.

Al conectar se configura en tu cuenta de Zernio una dirección privada para
recibir los avisos de tus mensajes y se traen tus números. Tu API key se guarda
cifrada y solo se usa para tus números.

| Acción | Para qué sirve |
|--------|----------------|
| **Sincronizar números** | Trae los números nuevos del perfil y actualiza los que ya tenías. |
| **Volver a registrar el webhook** | Repara la recepción de mensajes si dejaron de llegar. |
| **Cambiar API key** | Reemplaza la llave guardada, sobre el mismo perfil. |
| **Desconectar** | Borra la llave. Tus números de Cloud API dejan de enviar y recibir; el historial se conserva. |

> [!IMPORTANT]
> - Solo puedes tener **un perfil** conectado. Para usar otro, desconecta primero.
> - No se puede usar un perfil que ya esté registrado en la plataforma.

### ¿Prefieres que lo gestionemos nosotros?

Agrega `social@market.com.bo` como administrador de tu portafolio comercial de
Meta, con permiso para gestionar tu cuenta de WhatsApp, y escríbenos para
completar el alta. Esta opción aparece mientras no tengas tu cuenta conectada.

> [!IMPORTANT]
> Cloud API exige una **plantilla aprobada por Meta** para escribir fuera de la
> ventana de 24 h. La cuenta de WhatsApp Web envía el texto tal cual.

## Listado de números

En la pestaña WhatsApp Web ves tus números conectados, con canal, estado y fecha
de conexión. El interruptor **Activa** apaga un número sin borrarlo (deja de
recibir y enviar) y el botón de papelera elimina la conexión por completo.

La pestaña Cloud API muestra además sus cuentas, con la red y si la gestiona tu
cuenta o la plataforma.

> [!TIP]
> Usa un **nombre claro** por número (el negocio o la sucursal): si manejas
> varias cuentas, te ayudará a elegir la correcta al redactar o responder.

**Versión documentada:** 1.37.0

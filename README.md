# Tienda de Ternos

Tienda de compra y alquiler de ternos con Drupal Commerce. El catálogo incluye tallas y disponibilidad de alquiler. n8n responde consultas del catálogo y prepara avisos de pedidos, recojos, devoluciones y reseñas.

## Arrancar en Windows

Instala Git y Docker Desktop con contenedores Linux. Abre PowerShell y ejecuta el bloque para una instalación nueva.

```powershell
git clone --branch develop https://github.com/devismrqz-hub/tienda-virtual.git
cd tienda-virtual
.\configurar-local.ps1
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml up -d --build --wait
.\instalar-local.ps1
.\iniciar-local.ps1
```

`configurar-local.ps1` genera credenciales individuales en `.env` y `.env.local`. Los archivos de ejemplo documentan los nombres de las variables. `instalar-local.ps1` inicializa una base vacía. `iniciar-local.ps1` aplica actualizaciones de Drupal, carga el catálogo de demostración e importa los flujos de n8n que falten.

| Servicio | Dirección local |
|---|---|
| Tienda y catálogo | [localhost:8088](http://localhost:8088/) · [Catálogo](http://localhost:8088/catalogo) |
| Administración de Drupal | [localhost:8088/user/login](http://localhost:8088/user/login) |
| Editor de n8n | [localhost:5679](http://localhost:5679/) |

Drupal utiliza el usuario `admin` y la contraseña de `.env.local`. En la primera visita al editor de n8n, completa la configuración de su cuenta propietaria.

Consulta [las pruebas locales](LOCAL.md), [la actualización de una instalación](ACTUALIZACION.md) o [el despliegue en EC2](docs/DESPLIEGUE-EC2.md).

## Tutorial para AWS EC2

El tutorial parte de una instancia Ubuntu nueva. Incluye la creación de EC2, la instalación de Docker y los comandos para desplegar Drupal, publicar los flujos de n8n y configurar HTTPS.

- [Ruta A: clonar `develop` directamente desde EC2](docs/DESPLIEGUE-EC2.md#a-clonar-la-rama-develop-desde-ubuntu).
- [Ruta B: subir un ZIP o un paquete de archivos por SCP, sin usar Git en EC2](docs/DESPLIEGUE-EC2.md#b-copiar-el-proyecto-con-scp-sin-usar-git-en-ec2).
- [Comprobar la tienda y guardar el historial](docs/DESPLIEGUE-EC2.md#9-comprobar-la-tienda-y-guardar-evidencia).

## Avisos de WhatsApp

Con `TIENDA_AVISOS_MODO=demo`, el flujo prepara el mensaje y devuelve el estado `Simulado`. El envío real se habilita por instalación una vez configurados Meta y n8n.

### Qué datos vas a editar

| Dato | Dónde se configura |
|---|---|
| WhatsApp que recibe los avisos al dueño | `TIENDA_DUENO_WHATSAPP` en tu archivo `.env`. Usa el número propio con indicativo de país y solo dígitos. Si lo dejas vacío, se omite ese aviso. |
| Token de acceso y **WhatsApp Business Account ID** (WABA ID) | Crea una credencial **WhatsApp Business Cloud** en n8n. |
| **Phone Number ID** del remitente | Selecciona el número emisor en **Enviar plantilla por WhatsApp**, dentro de **Avisos de compra y alquiler**. Con el número emisor seleccionado, n8n guarda su ID en la instancia. |
| Plantilla aprobada e idioma | Selecciona la plantilla en el mismo nodo. El flujo incluye el nombre de ejemplo `aviso_tienda_recojo`, en español (`es`). |
| Dirección, horario, Yape, cuenta y enlace de reseñas | Drupal → **Commerce → Ajustes de recojo, pagos y avisos**. |

### Obtener el token y los identificadores en Meta

1. En [Meta for Developers](https://developers.facebook.com/apps/) crea una aplicación y selecciona el caso de uso para conectar con clientes por WhatsApp. Asóciala a tu portafolio comercial. Abre **Conectar con WhatsApp → Configuración de la API**.
2. En **API Setup**, conecta o crea la cuenta de WhatsApp Business. Ahí puedes generar un token de prueba, encontrar el **WhatsApp Business Account ID** y ver el **Phone Number ID** del número emisor. Para probar con el emisor de Meta, agrega y verifica tu teléfono como destinatario de prueba.
3. Para operación continua, genera un token de usuario del sistema desde la configuración del negocio de Meta. Asigna al usuario los activos correspondientes de la aplicación y de WhatsApp Business. Selecciona los permisos `whatsapp_business_messaging` para enviar y `whatsapp_business_management` para gestionar recursos como las plantillas, según tu configuración. Guarda el token en las credenciales de n8n.
4. En [WhatsApp Manager](https://business.facebook.com/latest/whatsapp_manager/message_templates), crea y envía a revisión la plantilla `aviso_tienda_recojo`. El flujo espera cuatro parámetros en este orden: título, referencia, detalle de los productos e indicaciones. Un texto inicial es `Hola, te escribe Tienda de Ternos. {{1}} ({{2}}). Detalle: {{3}}. {{4}} Gracias por elegirnos.` Elige el idioma y la categoría según el uso que vayas a dar a la plantilla. Si Meta aprueba otra variante, selecciona esa versión en n8n y conserva la correspondencia de los parámetros.
5. En n8n, abre **Avisos de compra y alquiler**. Asocia la credencial de WhatsApp, selecciona el remitente y la plantilla, habilita el nodo de envío y publica el flujo. El campo del destinatario ya se obtiene del aviso generado en Drupal.
6. Cambia `TIENDA_AVISOS_MODO=real` en `.env` cuando hayas configurado el envío. En Windows, aplica el cambio con `docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml up -d --no-deps drupal`. Prueba primero con un pedido ficticio y un número autorizado. La tienda solicita permiso al cliente para sus avisos por WhatsApp.

[Configuración inicial en Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started/) · [Plantillas de mensajes](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview/) · [Credenciales de WhatsApp en n8n](https://docs.n8n.io/integrations/builtin/credentials/whatsapp/)

## Archivos principales

| Ruta | Contenido |
|---|---|
| `compose.yaml` y `compose.local.yaml` | Drupal, MariaDB, n8n, sus redes y volúmenes. El segundo archivo configura el entorno de Windows. |
| `web/modules/custom/tienda_alquiler/` | Catálogo, reservas, checkout y cola de avisos. |
| `web/themes/custom/tienda_ternos/` | Estilos, fotos, fuentes e interfaz de la tienda. |
| `flujo-n8n.json` y `flujo-avisos-n8n.json` | Flujos del asistente y de los avisos. |
| `scripts/demo-local.php` | Datos del catálogo de demostración. |

Los archivos `.env`, `.env.local` y los respaldos pertenecen a cada instalación. Conserva de forma privada la clave `N8N_ENCRYPTION_KEY` junto con tus respaldos de n8n.

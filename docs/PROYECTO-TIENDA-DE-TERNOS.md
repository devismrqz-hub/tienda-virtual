# Tienda de Ternos — Documento del proyecto

Documento de referencia: qué se construyó, con qué tecnologías, cómo funciona cada parte y qué responder si te preguntan.

---

## 1. Resumen en 1 minuto

**Tienda de Ternos** es una tienda web para **vender y alquilar** ternos, smokings, camisas y accesorios. El cliente elige un modelo, lo compra o lo alquila por fechas, y lo **recoge y paga en el local** (efectivo, Yape o transferencia).

Tiene tres piezas que corren en **Docker**:

| Pieza | Tecnología | Para qué sirve |
|---|---|---|
| **Web / tienda** | Drupal 11 + Drupal Commerce 3 (PHP 8.4, Apache) | Catálogo, ficha, carrito, checkout, panel del dueño |
| **Base de datos** | MariaDB 11.4 | Productos, pedidos, reservas de alquiler, cola de avisos |
| **Automatización** | n8n | Chat de la web y avisos automáticos por WhatsApp |

Lo que hace especial al proyecto:
- **Alquiler con control de disponibilidad**: cada traje físico es un "ejemplar" y el sistema impide alquilar el mismo ejemplar en fechas que se cruzan.
- **Chat que consulta el stock real** del catálogo.
- **Avisos de WhatsApp automáticos** (pedido apartado, recordatorios, aviso al dueño, pedido de reseña) usando la API oficial de Meta.
- **Diseño propio** (no plantilla genérica), responsivo para celular y escritorio, con animaciones suaves.

---

## 2. Arquitectura

```
                 Navegador (celular / PC)
                          │
                          ▼
        ┌──────────────────────────────────┐
        │  Contenedor "drupal" (Apache)     │
        │  Drupal 11 + Commerce             │
        │  · tema tienda_ternos (diseño)    │
        │  · módulo tienda_alquiler (lógica)│
        │  · /chat-api ──proxy──┐           │
        └──────────┬────────────┼───────────┘
                   │ SQL        │ HTTP interno
                   ▼            ▼
        ┌──────────────┐  ┌──────────────────────────┐
        │  "mariadb"   │  │  "n8n"                    │
        │  MariaDB 11.4│  │  · Flujo "Asistente"      │──► consulta /api/tienda/stock (Drupal)
        └──────────────┘  │  · Flujo "Avisos"         │──► API de WhatsApp (Meta)
                          └──────────────────────────┘
```

- Los tres contenedores se definen en `compose.yaml` (producción/AWS) y `compose.local.yaml` (pruebas en la PC).
- Hay **dos redes Docker**: `catalogo` (Drupal ↔ MariaDB) y `asistente` (Drupal ↔ n8n). n8n **no** puede tocar la base de datos directamente.
- El navegador **nunca habla con n8n directamente**: Apache reenvía `/chat-api` a n8n (`proxy-chat.conf`), solo acepta `POST` y como máximo 4 KB.

---

## 3. Tecnologías usadas (y por qué)

### Infraestructura
| Tecnología | Versión | Por qué |
|---|---|---|
| Docker + Docker Compose | — | Mismo entorno en la PC y en AWS; se levanta todo con un comando |
| Imagen `drupal:11-php8.4-apache` | Drupal 11, PHP 8.4 | Imagen oficial, Apache incluido |
| MariaDB | 11.4 | Base de datos compatible con MySQL, estable (LTS) |
| n8n | `stable` | Automatizaciones visuales sin montar otro servidor de código |
| Drush | 13 | Consola de Drupal: limpiar caché (`drush cr`), actualizar (`drush updb`), cron |

### Web (Drupal)
| Tecnología | Uso |
|---|---|
| **Drupal 11** | CMS base: usuarios, permisos, rutas, caché, formularios |
| **Drupal Commerce 3** | Productos, variaciones (tallas), precios, carrito, pedidos, checkout |
| **Módulo propio `tienda_alquiler`** (PHP) | Catálogo, alquileres, recojo en tienda, avisos, API de stock, ajustes |
| **Tema propio `tienda_ternos`** | Plantillas Twig, CSS y JavaScript de la parte pública |
| **Twig** | Plantillas HTML (escapa el texto automáticamente → protege de XSS) |
| **GD + WebP** | Drupal genera versiones WebP de las fotos en varios tamaños |

### Diseño (front-end)
| Tecnología | Uso |
|---|---|
| CSS moderno sin compilador | Variables CSS, `clamp()`, `grid`, `:has()`, `100dvh` |
| JavaScript "vanilla" | Sin frameworks; usa `Drupal.behaviors` y `once()` (patrón oficial de Drupal) |
| **Embla Carousel** | Carrusel de la portada y galería de la ficha (librería ligera) |
| **IntersectionObserver** | Animaciones de aparición al hacer scroll |
| Fuentes **Fraunces** + **Figtree** | Alojadas en el propio servidor (licencia OFL), no dependen de Google |

### Automatización
| Tecnología | Uso |
|---|---|
| **n8n** (Webhook, Code, HTTP Request, IF, WhatsApp) | Chat y avisos |
| **WhatsApp Business Cloud API (Meta)** | Envío de mensajes con **plantilla aprobada** |

---

## 4. La parte web (diseño)

### Qué se cambió
Se rediseñó el aspecto para que **no se vea genérico ni "hecho por IA"**, siguiendo reglas de diseño (inspiradas en la guía *claude-webkit*):
- **Prohibido**: fuentes genéricas (Arial, Inter, system-ui), blanco/negro puros, degradados morados, todo centrado, tarjetas idénticas repetidas, animaciones largas o con rebote.
- **Estilo elegido**: *moderno, cercano, para todo público*, **claro y cálido** (crema + latón + verde botella) con toques "de cine" inspirados en la web de Unreal Engine 5 (foto grande, apariciones al bajar).

### Sistema de diseño (variables en `css/tienda.css`)
| Variable | Valor | Uso |
|---|---|---|
| `--fondo` | `#f6f1e7` | Fondo crema |
| `--tinta` | `#1d231f` | Texto y botón principal |
| `--acento` | `#b07d32` | Latón: subrayados, foco, números |
| `--verde` | `#2f4a3b` | Pie, chat, estados |
| `--radio-s/m/l` | .55 / .95 / 1.5 rem | Bordes redondeados |
| `--curva` | `cubic-bezier(0.23,1,0.32,1)` | Curva de todas las animaciones |

### Páginas
- **Portada**: hero con zoom lento de la foto, título con cursiva, 2 botones; bloques "Comprar / Alquilar"; "Cómo funciona" en 4 pasos; carrusel del catálogo.
- **Catálogo**: buscador, filtros por talla/color, orden por precio, contador de resultados; tarjetas con zoom y segunda foto al pasar el ratón.
- **Ficha**: galería deslizable; bloque de compra fijo al lado (escritorio); Comprar/Alquilar como control segmentado.
- **Carrito / checkout**: en celular la tabla se convierte en tarjetas; total destacado.
- **Chat**: botón flotante (círculo en celular), panel a pantalla completa en celular.
- **Cabecera**: fija, con **contador de productos del carrito**.

### Animaciones (`js/animaciones.js`)
- Cualquier elemento con `data-aparecer` aparece suavemente al entrar en pantalla; `data-aparecer-grupo` lo hace escalonado.
- Solo se animan `transform` y `opacity` (no hacen "saltar" la página y son fluidas).
- **Accesibilidad**: si el usuario activó "reducir movimiento" en su sistema, o no hay JavaScript, **todo se ve sin animación**.

### Responsivo
Probado en **375 px (celular)** y **escritorio**: sin scroll horizontal, botones táctiles de al menos 44 px, el chat no tapa contenido importante.

---

## 5. La parte Drupal (lógica del negocio)

Todo está en el módulo `web/modules/custom/tienda_alquiler`.

### Conceptos clave
| Concepto | Qué es |
|---|---|
| **Producto** | Un modelo (ej. "Smoking negro de gala") |
| **Variación** | Cada talla del modelo, con su SKU y precio (Commerce) |
| **Ejemplar** | Una prenda física concreta que se alquila (tabla `tienda_ejemplar`) |
| **Reserva** | Un alquiler de un ejemplar entre fecha de recojo y devolución (tabla `tienda_reserva`) |
| **Aviso** | Un mensaje de WhatsApp en cola (tabla `tienda_aviso`) |

### Estados de un alquiler
```
pendiente ──confirmar──► confirmada ──entregar──► entregada ──devolver──► devuelta
    └──cancelar──► cancelada      └──cancelar──► cancelada
```
- Al **confirmar**, el sistema busca un ejemplar libre de esa talla; si las fechas se cruzan con otra reserva, **no deja confirmar**.
- Usa **transacciones y bloqueos de base de datos** (`SELECT … FOR UPDATE`) para que dos personas no reserven el mismo traje a la vez.
- Un traje entregado y **no devuelto a tiempo** bloquea nuevas reservas de ese ejemplar.

### Funciones añadidas
| Función | Dónde | Detalle |
|---|---|---|
| Buscador y filtros | `TiendaController::portada()` + `tienda-portada.html.twig` | `?q=`, `?talla=`, `?color=`, `?orden=precio_asc/precio_desc` |
| Contador del carrito | `tienda_ternos.theme` (`preprocess_page`) | Caché por carrito (contexto `cart`) para no mostrar el número de otro cliente |
| Fotos WebP | Estilos `tienda_tarjeta` (720 px), `tienda_ficha` (1100 px), `tienda_miniatura` | Una foto del catálogo pasa a ~16 KB |
| API de stock | `GET /api/tienda/stock?q=…` | Devuelve modelos, precios, tallas de venta y de alquiler (solo datos públicos) |
| Ajustes del negocio | `/admin/commerce/recojos/ajustes` | Dirección, horario, Yape, cuenta bancaria, enlace de reseñas |
| Avisos | `src/Avisos.php` | Cola de mensajes de WhatsApp (ver sección 6) |

### Páginas de administración
- **Commerce → Alquileres de ternos**: confirmar, entregar, registrar devolución, cancelar; botón "Escribir por WhatsApp".
- **Commerce → Pedidos para recojo**: pedidos, registrar pago recibido, ver avisos enviados.
- **Commerce → Ajustes de recojo, pagos y avisos**.

---

## 6. La parte n8n (automatización)

### Flujo 1: "Asistente de la tienda de ternos" (chat)
```
Webhook "Consulta web" ──► HTTP "Consultar catálogo" ──► Code "Responder consulta" ──► respuesta
  (POST /webhook/tienda-ternos)   (GET drupal/api/tienda/stock)
```
- Si la pregunta nombra un modelo (ej. *"¿tienen camisa blanca talla M?"*), responde con **datos reales**: modelos, precios, tallas y enlaces a la ficha.
- Si la talla no existe, lo dice y muestra las tallas que sí hay.
- Para preguntas generales (pagos, recojo, alquiler, tallas) usa respuestas predefinidas por palabras clave.
- Si Drupal no responde, el chat **sigue funcionando** con las respuestas generales (`continueRegularOutput`).

### Flujo 2: "Avisos de compra y alquiler" (WhatsApp)
```
Webhook "Aviso de Drupal" ──► Code "Preparar mensaje" ──► IF "¿Envío real?"
                                                         ├─ no (demo) ──► responde "simulado"
                                                         └─ sí ──► WhatsApp "Enviar plantilla" ──► responde "enviado"
```

| Aviso | Para | Cuándo |
|---|---|---|
| Pedido apartado | Cliente | Al registrar una compra |
| Alquiler confirmado | Cliente | Cuando el dueño confirma el alquiler |
| Recordatorio de recojo | Cliente | El día anterior (cron diario) |
| Recordatorio de devolución | Cliente | El día anterior (cron diario) |
| Nuevo pedido | **Dueño** | Al registrar cualquier pedido |
| Pedido de reseña | Cliente | 1 día después de devolver / 2 días después de pagar |

### Cómo viaja un aviso
1. Drupal guarda el aviso en la tabla `tienda_aviso` con estado **pendiente** (una sola vez por evento, aunque se repita el formulario).
2. Drupal lo envía a n8n (al terminar el pedido y en cada **cron**).
3. n8n arma el texto y lo manda a WhatsApp con la plantilla `aviso_tienda_recojo`.
4. Drupal marca el aviso como **simulado / enviado / en_revision / omitido / error**.

### La plantilla de WhatsApp
- Nombre `aviso_tienda_recojo`, categoría **Utilidad**, idioma **Español (es)**.
- Texto: `Hola, te escribe Tienda de Ternos. {{1}} ({{2}}). Detalle: {{3}}. {{4}} Gracias por elegirnos.`
  - {{1}} título (ej. "Tu pedido ya está apartado"), {{2}} referencia (PED-6), {{3}} productos, {{4}} indicaciones (recojo, pago, fechas).
- **¿Por qué plantilla?** WhatsApp **no permite** que una empresa escriba primero a un cliente con texto libre; solo con plantillas aprobadas por Meta.

### Variables de entorno
| Variable | Valores | Para qué |
|---|---|---|
| `TIENDA_AVISOS_MODO` | `deshabilitado` / `demo` / `real` | Apaga, simula o envía los avisos |
| `TIENDA_DUENO_WHATSAPP` | `51XXXXXXXXX` | Número del dueño para el aviso de nuevo pedido |
| `TIENDA_YAPE_DEMO` | `0` / `1` | Muestra el QR de Yape de demostración |

Los datos sensibles (números, tokens) van en `.env`, que **no** se sube a git.

---

## 7. Mapa de archivos

```
tienda-ternos-v2/
├─ compose.yaml / compose.local.yaml   Contenedores (AWS / PC)
├─ Dockerfile                          Imagen de Drupal + Commerce + Drush
├─ proxy-chat.conf                     Apache reenvía /chat-api → n8n
├─ flujo-n8n.json                      Flujo del chat
├─ flujo-avisos-n8n.json               Flujo de avisos de WhatsApp
├─ docs/                               Este documento, diseño y plan
└─ web/
   ├─ modules/custom/tienda_alquiler/  LÓGICA
   │  ├─ src/Controller/               Portada, catálogo, API de stock, paneles
   │  ├─ src/Form/                     Alquiler, acciones, pago, ajustes
   │  ├─ src/Avisos.php                Cola de WhatsApp
   │  ├─ src/Reservas.php              Disponibilidad de ejemplares
   │  ├─ src/Pedidos.php               Datos de pedidos y recojo
   │  ├─ templates/                    Portada/catálogo, checkout
   │  └─ config/                       Estilos WebP, ajustes por defecto
   └─ themes/custom/tienda_ternos/     DISEÑO
      ├─ css/   fuentes, tienda, controles, catalogo, ficha, checkout
      ├─ js/    animaciones, catalogo, chat, controles, ficha
      ├─ fonts/ Fraunces y Figtree (woff2)
      └─ templates/ página, ficha, carrito
```

---

## 8. Cómo se usa

```powershell
# Levantar en la PC
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml up -d
# Limpiar caché tras cambiar CSS/Twig
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml exec -T -u www-data drupal vendor/bin/drush cr
# Aplicar actualizaciones de base de datos (estilos WebP, ajustes nuevos)
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml exec -T -u www-data drupal vendor/bin/drush updb -y
# Ejecutar el cron (recordatorios y envío de avisos)
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml exec -T -u www-data drupal vendor/bin/drush cron
```

| Dirección local | Qué es |
|---|---|
| `localhost:8088/tienda` | Portada |
| `localhost:8088/catalogo` | Catálogo |
| `localhost:8088/user/login` | Administración |
| `localhost:5679` | Editor de n8n |

**Subir a AWS**: subir el código, reconstruir la imagen (`docker compose up -d --build`), `drush updb -y && drush cr`, importar y publicar los dos flujos en n8n, configurar `.env` y un **cron** diario.

---

## 9. Seguridad y privacidad (lo que se cuidó)

- **Disponibilidad sin choques**: bloqueos de base de datos al confirmar alquileres.
- **XSS**: Twig escapa todo; el chat inserta texto con `textContent` y solo acepta enlaces internos (`/…`).
- **n8n no expuesto**: el navegador solo llega a `/chat-api` (POST, 4 KB máx.).
- **API de stock** solo muestra datos públicos del catálogo (nombre, precio, tallas).
- **Avisos sin duplicados**: un aviso por evento; en modo real, si la red falla, queda "en revisión" en vez de reenviarse solo.
- **Consentimiento**: el cliente marca "Acepto recibir avisos por WhatsApp"; sin eso no se le escribe.
- **Secretos fuera del código**: tokens y números en `.env` / credenciales de n8n.
- **Caché correcta**: el contador del carrito varía por carrito, nunca muestra datos de otro cliente.

---

## 10. Preguntas que te pueden hacer (y respuestas cortas)

**¿Por qué Drupal y no WordPress/Shopify?**
Drupal + Commerce permite modelar reglas propias (alquiler por fechas, ejemplares físicos, recojo en tienda) con permisos y caché robustos, y es software libre que controlamos nosotros (sin cuotas mensuales).

**¿Por qué n8n?**
Para automatizar (chat, WhatsApp) de forma visual y separada de la tienda. Si n8n falla, la tienda sigue vendiendo.

**¿Cómo evitan que dos clientes alquilen el mismo traje?**
Cada prenda física es un "ejemplar". Al confirmar, el sistema bloquea las filas en la base de datos y comprueba que las fechas no se crucen con otra reserva confirmada o entregada.

**¿El chat es inteligencia artificial?**
No es un modelo de lenguaje: es un asistente por reglas en n8n que además **consulta el stock real** de Drupal. Es predecible, rápido y gratis. Se podría conectar a un modelo de IA más adelante.

**¿Cómo funciona WhatsApp?**
Con la API oficial **WhatsApp Business Cloud** de Meta. Los mensajes que inicia la empresa deben usar una **plantilla aprobada**. En pruebas, Meta da un número de prueba y solo permite enviar a números registrados (hasta 5).

**¿Qué pasa si WhatsApp o n8n no responden?**
El aviso se queda en la cola de Drupal. En modo demo se reintenta; en modo real queda "en revisión" para no enviar duplicados.

**¿Cómo pagan los clientes?**
Al recoger en el local: efectivo, Yape o transferencia. No hay pagos con tarjeta en línea (decisión del negocio y para simplificar).

**¿Por qué WebP?**
Pesa mucho menos que JPG con la misma calidad (una foto de catálogo ~16 KB) → la web carga rápido en celular.

**¿Es responsiva / accesible?**
Sí: probada en celular y escritorio, botones de 44 px, foco visible con teclado, textos alternativos, respeta "reducir movimiento".

**¿Por qué las fuentes están en el servidor?**
Para no depender de Google Fonts (privacidad y velocidad) y porque su licencia OFL lo permite.

**¿Qué es el cron?**
Una tarea que Drupal ejecuta periódicamente: genera los recordatorios del día siguiente y envía los avisos pendientes.

**¿Cómo se despliega?**
Con Docker Compose en una instancia de AWS: los mismos contenedores que en local, con variables de entorno de producción.

---

## 11. Pendiente / siguientes pasos

- **WhatsApp real**: que Meta apruebe la plantilla `aviso_tienda_recojo`; luego crear un **token permanente** (usuario del sistema) para producción.
- Probar en un **iPhone real** el chat con el teclado abierto.
- En AWS: dominio + **HTTPS**, cron diario, editor de n8n privado y copias de seguridad.
- Rellenar en Ajustes el **Yape, la cuenta y el enlace de reseñas** reales.
- Ideas futuras: calendario de días ocupados en la ficha, guía de tallas, página de preguntas frecuentes, SEO.

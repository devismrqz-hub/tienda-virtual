# Pruebas locales

La [instalación en Windows](README.md#arrancar-en-windows) crea los contenedores `tienda-ternos-local` en Docker Desktop. MariaDB, Drupal y n8n guardan sus datos en volúmenes distintos de los de EC2.

1. Abre el [catálogo](http://localhost:8088/catalogo) y prueba los filtros de talla y color. En una ficha, añade un producto en la modalidad de compra y otro en alquiler.
2. En el [carrito](http://localhost:8088/cart), selecciona las fechas del alquiler. Finaliza el pedido con datos ficticios y marca la autorización de avisos por WhatsApp si quieres probar la cola.
3. Entra a la [administración](http://localhost:8088/user/login) con la contraseña de `.env.local`. Desde **Commerce → Alquileres de ternos** puedes confirmar una reserva. En **Commerce → Pedidos para recojo** puedes revisar sus avisos. En modo demo, los avisos procesados muestran el estado **Simulado**.
4. Abre el chat y pregunta por un modelo y talla del catálogo. En el [editor de n8n](http://localhost:5679/) puedes revisar los dos flujos.

El QR de Yape del entorno local es de demostración. Consulta la [configuración de WhatsApp](README.md#avisos-de-whatsapp) para preparar un envío real.

## Comandos habituales

```powershell
# Arrancar un proyecto ya instalado.
.\iniciar-local.ps1

# Procesar avisos pendientes y recordatorios.
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml exec -T -u www-data drupal vendor/bin/drush cron

# Detener sin eliminar los volúmenes.
docker compose -p tienda-ternos-local -f compose.yaml -f compose.local.yaml stop
```

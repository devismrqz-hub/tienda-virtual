# Actualizar una instalación existente

En una instalación obtenida con Git, descarga los cambios con `git pull --ff-only`. Mantén los archivos locales `.env` y `.env.local` con sus credenciales y conserva los volúmenes. En Windows, ejecuta `.\iniciar-local.ps1` para construir la imagen y aplicar las actualizaciones de Drupal.

El script local importa los flujos que faltan. Cuando cambie un flujo que ya esté en n8n, exporta primero su versión actual y actualiza la definición existente en el editor. Comprueba que haya un solo flujo publicado por webhook, `tienda-ternos` para el chat y `tienda-avisos` para los avisos. Si se usa WhatsApp real, vuelve a seleccionar la credencial, el emisor y la plantilla de esa instalación antes de publicar.

En un servidor Ubuntu, aplica los cambios de Drupal desde la carpeta del proyecto.

```bash
git pull --ff-only
sudo docker compose config --quiet
sudo docker compose up -d --build --no-deps drupal
sudo docker compose exec -T -u www-data drupal vendor/bin/drush updb -y
sudo docker compose exec -T -u www-data drupal vendor/bin/drush cr
sudo docker compose ps
```

Si usas la configuración pública del [despliegue en EC2](docs/DESPLIEGUE-EC2.md), añade `-f compose.yaml -f compose.publico.yaml` después de `docker compose` para administrar los servicios desde esa misma configuración. Antes de una actualización de producción, conserva una copia de la base, los archivos de Drupal y los flujos de n8n.

`actualizar.sh` se conserva para instalaciones que reciben un paquete de archivos. Este script copia el tema, el módulo y el proxy de Apache. Los cambios de Compose y los flujos se aplican con el procedimiento anterior.

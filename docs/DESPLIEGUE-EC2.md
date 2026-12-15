# Despliegue en Ubuntu o Amazon EC2

Prepara una instancia Ubuntu con Docker Engine y el complemento Compose. Permite SSH desde tu IP de administración. Para publicar por HTTPS con Caddy, abre también TCP 80 y 443. MariaDB y el editor de n8n usan conexiones internas o por el túnel de administración. [Instalar Docker Engine en Ubuntu](https://docs.docker.com/engine/install/ubuntu/) · [Conectarse a EC2 por SSH](https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/connect-linux-inst-ssh.html)

## Arrancar el proyecto

Clona el proyecto en Ubuntu con una cuenta autorizada a leer el repositorio.

```bash
git clone --branch develop https://github.com/devismrqz-hub/tienda-virtual.git
cd tienda-virtual
bash configurar.sh
sudo docker compose config --quiet
sudo docker compose up -d --build --wait
sudo docker compose ps
```

Desde tu PC, abre los túneles para llegar a Drupal y al editor de n8n. Reemplaza la IP y la ruta de tu clave privada.

```bash
ssh -N -o ExitOnForwardFailure=yes -i /ruta/clave.pem \
  -L 18080:127.0.0.1:8080 -L 5678:127.0.0.1:5678 ubuntu@IP_PUBLICA_EC2
```

Mantén la sesión abierta. Para una instalación nueva, abre [Drupal](http://localhost:18080/) y elige el perfil **Estándar**. Usa la base `ternos`, el usuario `ternos`, el host `mariadb` y el puerto `3306`. La contraseña de la base es el valor de `MARIADB_PASSWORD` que se generó en el `.env` del servidor. Crea tu cuenta de administración en el instalador.

Cuando termine, ejecuta estos comandos en Ubuntu desde la carpeta del proyecto.

```bash
drush() { sudo docker compose exec -T drupal vendor/bin/drush "$@"; }

drush pm:install tienda_alquiler -y
drush theme:install tienda_ternos -y
drush config:set system.theme default tienda_ternos -y
drush config:set system.site page.front /tienda -y
drush config:set system.site name "Tienda de Ternos" -y
drush config:set system.date timezone.default America/Lima -y
drush role:perm:add anonymous 'view commerce_product'
drush php:eval '\Drupal::service("config.installer")->installOptionalConfig(); \Drupal::moduleHandler()->loadInclude("tienda_alquiler", "install"); tienda_alquiler_configurar_recojo();'
drush updb -y
drush cr
```

Para una demostración en EC2, puedes cargar el catálogo ficticio con el siguiente bloque. Ejecútalo sobre una instalación destinada a pruebas.

```bash
sudo docker compose cp scripts/demo-local.php drupal:/tmp/ternos-demo.php
sudo docker compose exec -T -e TIENDA_SEMBRAR_DEMO_EC2=1 \
  -u www-data drupal vendor/bin/drush php:script /tmp/ternos-demo.php
```

Abre [n8n](http://localhost:5678/) por el túnel y crea tu cuenta propietaria. En **Workflows**, importa `flujo-n8n.json` y `flujo-avisos-n8n.json`. Publica ambos flujos. Configura `TIENDA_AVISOS_MODO=demo` en `.env` para simular avisos y recrea Drupal con `sudo docker compose up -d --no-deps drupal`. Para habilitar envíos reales, sigue la [guía de Meta y n8n](../README.md#avisos-de-whatsapp).

## Publicar con HTTPS

Apunta un dominio de tu propiedad a la IPv4 pública de la instancia. En el `settings.php` del volumen de Drupal configura `trusted_host_patterns` para ese dominio, el acceso por loopback y el host interno `drupal` que usa n8n para consultar el catálogo. En una instalación existente, conserva las entradas válidas de tu entorno. [Hosts permitidos de Drupal](https://www.drupal.org/docs/getting-started/installing-drupal/trusted-host-settings)

Crea `compose.publico.yaml` en la carpeta del proyecto.

```yaml
services:
  web:
    image: caddy:2
    network_mode: host
    restart: unless-stopped
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - caddy-data:/data
      - caddy-config:/config
volumes:
  caddy-data:
  caddy-config:
```

Crea `Caddyfile` y sustituye `tienda.example.com` por tu dominio.

```caddyfile
tienda.example.com {
    @administracion path /admin /admin/* /user/login /user/register /user/password /update.php /core/install.php /core/authorize.php
    respond @administracion 404
    reverse_proxy 127.0.0.1:8080
}
```

Ejecuta el proxy.

```bash
sudo docker compose -f compose.yaml -f compose.publico.yaml up -d web
sudo docker compose -f compose.yaml -f compose.publico.yaml logs --tail 30 web
```

Verifica la tienda y el catálogo por HTTPS. Usa el túnel para iniciar sesión en Drupal o administrar n8n. Configura también el cron de Drupal para ejecutar `vendor/bin/drush cron` dentro del contenedor si necesitas los recordatorios y las reseñas automáticas. [HTTPS automático de Caddy](https://caddyserver.com/docs/automatic-https)

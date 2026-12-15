# Tutorial de despliegue en Ubuntu y Amazon EC2

Puedes llevar la aplicación a EC2 con `git clone` o subir los archivos comprimidos con `scp`. Ambos caminos usan la misma instalación de Docker, Drupal, MariaDB, n8n y Caddy. Los comandos de instalación se ejecutan en la terminal de Ubuntu de EC2.

| Dónde ejecutas el comando | Para qué se usa |
|---|---|
| Windows, en PowerShell | Entrar por SSH, copiar un archivo con SCP y abrir el túnel de administración. |
| Ubuntu, dentro de EC2 | Instalar Docker, recibir o clonar el proyecto, configurar la tienda y revisar los registros. |
| Consola web de AWS | Crear la instancia, elegir su red y consultar la IP pública. También permite abrir una terminal mediante EC2 Instance Connect si tu cuenta tiene permiso. |

## 1. Crear la instancia de AWS

1. Abre **EC2 → Instancias → Lanzar una instancia**. Escribe un nombre y elige **Ubuntu Server 24.04 LTS**. Usa un tamaño y disco que el laboratorio permita. Como referencia, la demostración original usó 2 vCPU, 4 GiB de RAM y un disco EBS de 25 GiB.
2. Crea o selecciona un par de claves. Para SSH desde tu PC, guarda el `.pem` en una carpeta privada de Windows.
3. Elige una subred pública con salida a Internet y habilita la asignación de **IPv4 pública**. En el grupo de seguridad permite **TCP 22 desde tu IPv4 pública con `/32`**. Para la tienda pública habilita **TCP 80 y 443** desde Internet. Drupal y n8n se vinculan a la interfaz local de EC2 en los puertos 8080 y 5678.
4. Lanza la instancia, espera a que esté **En ejecución** y copia su IPv4 pública. Si tu cuenta permite EC2 Instance Connect, puedes abrir la terminal desde **Conectar → EC2 Instance Connect**. Para conectarte desde Windows, escribe lo siguiente en PowerShell.

```powershell
$ip = '203.0.113.10'
$clave = "$env:USERPROFILE\.ssh\mi-ec2.pem"
ssh -i "$clave" -o ConnectTimeout=10 "ubuntu@$ip"
```

Usa la IP pública real que muestra AWS y la ruta de tu clave. Cuando veas un prompt como `ubuntu@ip-…:~$`, estás en la terminal de EC2. [Crear una instancia EC2](https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/EC2_GetStarted.html) · [EC2 Instance Connect](https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/ec2-instance-connect-methods.html)

## 2. Instalar Docker Engine y Compose en Ubuntu

En la terminal de Ubuntu, ejecuta este bloque en una instalación nueva. Añade el repositorio oficial de Docker para la versión y arquitectura de Ubuntu de tu instancia.

```bash
sudo cloud-init status --wait
sudo apt-get update
sudo apt-get install -y ca-certificates curl openssl unzip
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg \
  -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc

. /etc/os-release
sudo tee /etc/apt/sources.list.d/docker.sources >/dev/null <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: ${UBUNTU_CODENAME:-$VERSION_CODENAME}
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF

sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io \
  docker-buildx-plugin docker-compose-plugin
sudo systemctl enable --now docker
sudo docker compose version
sudo docker run --rm hello-world
```

`hello-world` comprueba que Docker pueda descargar una imagen y ejecutar un contenedor. [Instalación oficial de Docker Engine en Ubuntu](https://docs.docker.com/engine/install/ubuntu/)

## 3. Llevar el proyecto a EC2

Elige **A** o **B** para tener el proyecto en `~/tienda-virtual`. Cada ruta parte de una carpeta de destino nueva.

### A. Clonar la rama develop desde Ubuntu

```bash
sudo apt-get install -y git
git clone --branch develop --single-branch \
  https://github.com/devismrqz-hub/tienda-virtual.git "$HOME/tienda-virtual" &&
  cd "$HOME/tienda-virtual"
git log -1 --oneline
ls -l Dockerfile compose.yaml flujo-n8n.json flujo-avisos-n8n.json
```

Si el repositorio requiere acceso, autentícate con una cuenta de GitHub autorizada. Mantén sus credenciales fuera de la URL y de los comandos que compartirás. Con esta opción puedes usar `git pull --ff-only` para traer cambios más adelante.

### B. Copiar el proyecto con SCP sin usar Git en EC2

**Con el ZIP de GitHub.** En el navegador de Windows, abre la rama **develop** del repositorio y selecciona **Code → Download ZIP**. En PowerShell, envía el ZIP. Ajusta el nombre local si el navegador guardó el archivo con otro nombre. [Descargar un ZIP en GitHub](https://docs.github.com/en/repositories/working-with-files/using-files/downloading-source-code-archives)

```powershell
$ip = '203.0.113.10'
$clave = "$env:USERPROFILE\.ssh\mi-ec2.pem"
$paquete = "$env:USERPROFILE\Downloads\tienda-virtual-develop.zip"
scp -i "$clave" "$paquete" "ubuntu@${ip}:~/tienda-virtual-develop.zip"
ssh -i "$clave" "ubuntu@$ip"
```

Luego, en Ubuntu, revisa y extrae el ZIP. El archivo descargado de GitHub para la rama `develop` contiene una carpeta superior `tienda-virtual-develop`.

```bash
ls -lh "$HOME/tienda-virtual-develop.zip"
unzip -tq "$HOME/tienda-virtual-develop.zip"
carpeta_zip="$(mktemp -d "$HOME/tienda-zip.XXXXXXXX")"
unzip -q "$HOME/tienda-virtual-develop.zip" -d "$carpeta_zip" &&
  test ! -e "$HOME/tienda-virtual" &&
  mv -T "$carpeta_zip/tienda-virtual-develop" "$HOME/tienda-virtual" &&
  rmdir "$carpeta_zip" &&
  cd "$HOME/tienda-virtual"
ls -l Dockerfile compose.yaml flujo-n8n.json flujo-avisos-n8n.json
```

**Con los archivos que ya tienes en Windows.** Abre PowerShell en la carpeta que contiene `Dockerfile` y `compose.yaml`. Empaqueta las rutas del código. Usa una copia que hayas revisado y conserva las credenciales de la instalación en AWS.

```powershell
$ip = '203.0.113.10'
$clave = "$env:USERPROFILE\.ssh\mi-ec2.pem"
$paquete = Join-Path (Get-Location) 'tienda-virtual.tar.gz'
$archivos = @(
    '.dockerignore', 'Dockerfile', 'compose.yaml', 'configurar.sh',
    'proxy-chat.conf', 'flujo-n8n.json', 'flujo-avisos-n8n.json',
    'scripts', 'web'
)

tar.exe -czf "$paquete" --exclude='.env' --exclude='.env.*' --exclude='*.pem' --exclude='*.ppk' --exclude='*.sql' --exclude='*.sql.gz' @archivos
tar.exe -tzf "$paquete"
Get-FileHash -LiteralPath "$paquete" -Algorithm SHA256
scp -i "$clave" "$paquete" "ubuntu@${ip}:~/"
ssh -i "$clave" "ubuntu@$ip"
```

Compara el SHA-256 que muestra Ubuntu con el que mostró PowerShell. Después extrae el paquete en una carpeta nueva.

```bash
sha256sum "$HOME/tienda-virtual.tar.gz"
mkdir "$HOME/tienda-virtual" &&
  tar -xzf "$HOME/tienda-virtual.tar.gz" -C "$HOME/tienda-virtual" &&
  cd "$HOME/tienda-virtual"
ls -l Dockerfile compose.yaml flujo-n8n.json flujo-avisos-n8n.json
```

## 4. Crear la configuración y levantar los contenedores

Continúa en `~/tienda-virtual` cualquiera que haya sido el método de transferencia.

```bash
cd "$HOME/tienda-virtual"
bash configurar.sh
grep -q '^TIENDA_AVISOS_MODO=' .env || printf '\nTIENDA_AVISOS_MODO=demo\n' >> .env
sudo docker compose config --quiet
sudo docker compose up -d --build --wait --wait-timeout 180
sudo docker compose ps
```

`configurar.sh` genera las claves privadas para MariaDB y n8n en `.env`. El modo `demo` prepara los avisos de WhatsApp sin enviar mensajes. `docker compose ps` debe mostrar los tres servicios base.

## 5. Inicializar Drupal y poblar el catálogo

Aplica el bloque siguiente en una **base nueva**. La contraseña inicial de `admin` se guarda en un archivo privado de Ubuntu. Conserva ese archivo para el primer ingreso.

```bash
umask 077
archivo_admin="$HOME/.ternos-drupal-admin"
test -s "$archivo_admin" || openssl rand -hex 24 > "$archivo_admin"
clave_db="$(sed -n 's/^MARIADB_PASSWORD=//p' .env)"
clave_admin="$(cat "$archivo_admin")"

sudo docker compose exec -T \
  -e "CLAVE_DB=$clave_db" -e "CLAVE_ADMIN=$clave_admin" \
  drupal sh -eu -c '
    vendor/bin/drush site:install standard \
      --db-url="mysql://ternos:$CLAVE_DB@mariadb/ternos" \
      --account-name=admin --account-pass="$CLAVE_ADMIN" \
      --account-mail=admin@example.test --site-mail=tienda@example.test \
      --site-name="Tienda de Ternos" --locale=es -y
  '
unset clave_db clave_admin
```

Desde la misma carpeta, activa el módulo y el tema de la tienda. Aplica después las actualizaciones de configuración y reconstruye la caché.

```bash
drush() {
  sudo docker compose exec -T drupal vendor/bin/drush "$@"
}

drush pm:install tienda_alquiler -y
drush theme:install tienda_ternos -y
drush config:set system.theme default tienda_ternos -y
drush config:set system.site page.front /tienda -y
drush config:set system.date timezone.default America/Lima -y
drush config:set user.settings register admin_only -y
drush role:perm:add anonymous 'view commerce_product'
drush role:perm:add authenticated 'view commerce_product'
drush php:eval '
  \Drupal::service("config.installer")->installOptionalConfig();
  \Drupal::moduleHandler()->loadInclude("tienda_alquiler", "install");
  tienda_alquiler_configurar_recojo();
'
drush updb -y
sudo docker compose exec -T drupal \
  chown -R www-data:www-data /opt/drupal/web/sites/default/files
drush cr
```

Para la demostración, carga el catálogo ficticio desde el script incluido. [Instalación de Drupal con Drush](https://www.drush.org/13.x/commands/site_install/)

```bash
sudo docker compose cp scripts/demo-local.php drupal:/tmp/ternos-demo.php
sudo docker compose exec -T -u www-data -e TIENDA_SEMBRAR_DEMO_EC2=1 \
  drupal vendor/bin/drush php:script /tmp/ternos-demo.php
curl -fsS -o /dev/null -w 'Catálogo HTTP %{http_code}\n' http://127.0.0.1:8080/catalogo
```

## 6. Preparar n8n y publicar los dos flujos

Abre una segunda ventana de **PowerShell en Windows** y deja el túnel abierto.

```powershell
$ip = '203.0.113.10'
$clave = "$env:USERPROFILE\.ssh\mi-ec2.pem"
$reenvios = @('-L','18080:127.0.0.1:8080','-L','5678:127.0.0.1:5678')
ssh -N -o ExitOnForwardFailure=yes -i "$clave" @reenvios "ubuntu@$ip"
```

Entra a [n8n](http://localhost:5678/) y crea la cuenta propietaria. Para administrar Drupal, usa [el inicio de sesión por túnel](http://localhost:18080/user/login) y la contraseña del archivo `.ternos-drupal-admin` de tu instancia.

En la **primera terminal de Ubuntu**, importa las dos definiciones y busca sus IDs.

```bash
sudo docker compose cp flujo-n8n.json n8n:/tmp/asistente.json
sudo docker compose cp flujo-avisos-n8n.json n8n:/tmp/avisos.json
sudo docker compose exec -T -u node n8n n8n import:workflow --input=/tmp/asistente.json
sudo docker compose exec -T -u node n8n n8n import:workflow --input=/tmp/avisos.json
sudo docker compose exec -T -u node n8n n8n list:workflow
```

Sustituye los IDs de ejemplo por los que devuelve el comando anterior. `id_chat` corresponde a **Asistente de la tienda de ternos** e `id_avisos` a **Avisos de compra y alquiler**.

```bash
id_chat='ID_ASISTENTE'
id_avisos='ID_AVISOS'
sudo docker compose exec -T -u node n8n n8n publish:workflow --id="$id_chat"
sudo docker compose exec -T -u node n8n n8n publish:workflow --id="$id_avisos"
sudo docker compose restart n8n
```

También puedes publicar los flujos desde el editor de n8n. Para habilitar WhatsApp real, sigue los pasos de [Meta y n8n en el README](../README.md#avisos-de-whatsapp). Los recordatorios se procesan al ejecutar el cron de Drupal.

```bash
sudo docker compose exec -T -u www-data drupal vendor/bin/drush cron
```

[Comandos de administración de n8n](https://docs.n8n.io/deploy/host-n8n/configure-n8n/use-the-command-line)

## 7. Configurar Drupal para el acceso público

Puedes usar un dominio que apunte a la instancia o su IPv4 pública. Define `sitio` con el valor elegido, sin `https://`. Esta configuración también permite que n8n consulte el catálogo en el host interno `drupal`.

```bash
sitio='tienda.example.com'
contenedor_drupal="$(sudo docker compose ps -q drupal)"
puertas_docker="$(sudo docker inspect \
  --format '{{range .NetworkSettings.Networks}}{{println .Gateway}}{{end}}' \
  "$contenedor_drupal" | xargs)"
```

En una **instalación nueva**, aplica este bloque una vez. Drupal usa las direcciones de las puertas de enlace de sus redes Docker para reconocer las cabeceras enviadas por el proxy. En una instancia que ya esté en uso, edita las entradas existentes en `settings.php` y añade `^drupal$` a `trusted_host_patterns`.

```bash
if [[ "$sitio" =~ ^[A-Za-z0-9.-]+$ && -n "$puertas_docker" ]]; then
  sudo docker compose exec -T -u root drupal sh -eu -c \
    'cat >> /opt/drupal/web/sites/default/settings.php' <<PHP

\$settings['trusted_host_patterns'] = [
  '^' . preg_quote('$sitio', '/') . '\$',
  '^localhost\$',
  '^127[.]0[.]0[.]1\$',
  '^drupal\$',
];
\$settings['reverse_proxy'] = TRUE;
\$settings['reverse_proxy_addresses'] = preg_split('/ +/', '$puertas_docker');
\$settings['reverse_proxy_trusted_headers'] =
  \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_FOR |
  \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PROTO;
PHP
  sudo docker compose exec -T drupal \
    php -l /opt/drupal/web/sites/default/settings.php
else
  printf '%s\n' 'Revisa el nombre del sitio y las puertas de enlace de Docker.'
fi
```

Comprueba la llamada que realiza n8n usando el mismo host interno. [Configuración de hosts permitidos en Drupal](https://www.drupal.org/docs/getting-started/installing-drupal/trusted-host-settings)

```bash
sudo docker compose exec -T n8n node -e \
  'fetch("http://drupal/api/tienda/stock?q=camisa").then(async r => { if (!r.ok) throw new Error("HTTP " + r.status); console.log(await r.json()); }).catch(e => { console.error(e.message); process.exitCode = 1; });'
```

## 8. Publicar la tienda por HTTPS con Caddy

En `~/tienda-virtual`, crea el archivo que agrega Caddy a Compose.

```bash
cat > compose.publico.yaml <<'YAML'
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
YAML
```

**Si usas un dominio**, apunta su registro DNS A a tu IPv4 pública y conserva en `sitio` el dominio correspondiente. El siguiente bloque crea `Caddyfile`.

```bash
cat > Caddyfile <<EOF
$sitio {
    @administracion path /admin /admin/* /user/login /user/register /user/password /update.php /core/install.php /core/authorize.php
    respond @administracion 404
    reverse_proxy 127.0.0.1:8080
}
EOF
```

**Si usas la IPv4 pública directamente**, define en `sitio` la IP real que también configuraste en Drupal. Usa este bloque en lugar del anterior. Let's Encrypt valida que el puerto 80 de esa IP sea accesible y emite un certificado para la IP con el perfil `shortlived`. El puerto 443 sirve la tienda.

```bash
cat > Caddyfile <<EOF
{
    admin off
    default_sni $sitio
    servers {
        protocols h1 h2
    }
}

https://$sitio {
    tls {
        issuer acme https://acme-v02.api.letsencrypt.org/directory {
            profile shortlived
            disable_tlsalpn_challenge
        }
    }
    @administracion path /admin /admin/* /user/login /user/register /user/password /update.php /core/install.php /core/authorize.php
    respond @administracion 404
    reverse_proxy 127.0.0.1:8080
}
EOF
```

Levanta Caddy y revisa los registros. Si AWS asigna otra IP en el siguiente encendido, actualiza la IP pública en `Caddyfile` y en los hosts de Drupal antes de volver a comprobar el certificado. [HTTPS automático de Caddy](https://caddyserver.com/docs/automatic-https) · [Certificados para direcciones IP](https://letsencrypt.org/2026/01/15/6day-and-ip-general-availability)

```bash
sudo docker compose -f compose.yaml -f compose.publico.yaml config --quiet
sudo docker compose -f compose.yaml -f compose.publico.yaml up -d web
sudo docker compose -f compose.yaml -f compose.publico.yaml ps
sudo docker compose -f compose.yaml -f compose.publico.yaml logs --tail 40 web
```

## 9. Comprobar la tienda y guardar evidencia

En tu navegador, abre `https://TU_DOMINIO/` o `https://TU_IP_PUBLICA/` y prueba el catálogo. Desde PowerShell puedes comprobar la web y el chat a través de la dirección pública.

```powershell
$sitio = 'tienda.example.com'
curl.exe -fSs -o NUL -w "Catalogo HTTP %{http_code}\n" "https://$sitio/catalogo"
'{"message":"Tienen camisa blanca talla M?"}' |
    curl.exe -fSs -H "Content-Type: application/json" --data-binary "@-" "https://$sitio/chat-api"
```

En Ubuntu, escribe `history -a` para guardar los comandos interactivos nuevos y `history` para revisarlos. Los comandos de PowerShell quedan en la terminal de Windows. Los pasos internos de `configurar.sh` se muestran consultando ese archivo.

```bash
history -a
history
sudo docker compose -f compose.yaml -f compose.publico.yaml ps
sudo docker compose -f compose.yaml -f compose.publico.yaml logs --tail 20 web
```

Si subiste un archivo, su tamaño y su SHA-256 sirven como evidencia de la transferencia. Si clonaste con Git, `git log -1 --oneline` identifica el commit instalado.

## Si la tienda ya está instalada en EC2

Conserva la carpeta activa, `.env`, los volúmenes, `settings.php` y la configuración pública. Descarga la versión nueva en una carpeta aparte cuando la instalación anterior se haya creado con un paquete comprimido. Puedes clonar allí `develop` o subir un archivo nuevo por SCP. Aplica las migraciones de Drupal y actualiza la definición de los flujos de n8n que ya estén publicados. Consulta [cómo actualizar la instalación](../ACTUALIZACION.md).

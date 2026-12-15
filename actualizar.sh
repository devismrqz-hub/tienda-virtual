#!/usr/bin/env bash
set -euo pipefail

release_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
project_dir="$(realpath -- "${1:-$HOME/tienda-ternos-aws}")"

if [[ "$release_dir" == "$project_dir" ]]; then
  printf '%s\n' 'Extrae el ZIP en una carpeta separada del proyecto activo.' >&2
  exit 1
fi
if [[ ! -f "$project_dir/compose.yaml" || ! -f "$project_dir/.env" ]]; then
  printf 'No se encontró el proyecto activo en %s.\n' "$project_dir" >&2
  exit 1
fi

cd -- "$project_dir"
sudo docker compose config --quiet
mkdir -p web/modules/custom web/themes/custom
cp -a "$release_dir/web/modules/custom/tienda_alquiler" web/modules/custom/
cp -a "$release_dir/web/themes/custom/tienda_ternos" web/themes/custom/
cp -- "$release_dir/Dockerfile" Dockerfile
cp -- "$release_dir/proxy-chat.conf" proxy-chat.conf
sudo docker compose up -d --build --no-deps drupal

drush() {
  sudo docker compose exec -T drupal /opt/drupal/vendor/bin/drush --root=/opt/drupal/web --uri=http://localhost:8080 "$@"
}

drush pm:install tienda_alquiler -y
drush theme:install tienda_ternos -y
drush config:set system.theme default tienda_ternos -y
drush config:set system.site page.front /tienda -y
drush cache:rebuild

curl --fail --silent --show-error --retry 3 --retry-connrefused --max-time 20 http://127.0.0.1:8080/tienda > /dev/null
curl --fail --silent --show-error --max-time 20 http://127.0.0.1:8080/alquiler > /dev/null
printf '\nPortada y formulario disponibles. Abre http://localhost:8080 con el túnel SSH activo.\n'

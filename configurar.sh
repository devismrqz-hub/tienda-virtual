#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")"
if [[ -e .env ]]; then
  printf '%s\n' 'Ya existe .env. Se conservarán las claves actuales.'
  exit 0
fi

umask 077
archivo_temporal="$(mktemp .env.XXXXXXXX)"
trap 'rm -f -- "$archivo_temporal"' EXIT
{
  printf 'MARIADB_PASSWORD=%s\n' "$(openssl rand -hex 24)"
  printf 'MARIADB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)"
  printf 'N8N_ENCRYPTION_KEY=%s\n' "$(openssl rand -hex 32)"
} > "$archivo_temporal"
ln -- "$archivo_temporal" .env
printf '%s\n' 'Claves creadas en .env.'

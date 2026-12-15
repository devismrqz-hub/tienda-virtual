# Inicializa solamente una base local nueva. No reinstala un Drupal existente.
$ErrorActionPreference = 'Stop'
Push-Location $PSScriptRoot
try {
    $compose = @('compose', '-p', 'tienda-ternos-local', '-f', 'compose.yaml', '-f', 'compose.local.yaml')
    $bootstrap = & docker @compose exec -T drupal vendor/bin/drush status --field=bootstrap 2>$null
    if ($bootstrap -match 'Successful') { throw 'Drupal ya está instalado. No se modificó la base.' }
    $secrets = @{}
    foreach ($file in @('.env', '.env.local')) {
        foreach ($line in Get-Content -LiteralPath $file) {
            if ($line -match '^([^#=]+)=(.*)$') { $secrets[$matches[1]] = $matches[2] }
        }
    }
    if (!$secrets['MARIADB_PASSWORD'] -or !$secrets['DRUPAL_ADMIN_PASSWORD']) { throw 'Faltan credenciales locales.' }
    $install = 'vendor/bin/drush site:install standard --db-url="mysql://ternos:${LOCAL_DB_PASSWORD}@mariadb/ternos" --account-name=admin --account-pass="$LOCAL_ADMIN_PASSWORD" --account-mail=admin@example.test --site-mail=tienda@example.test --site-name="Tienda de Ternos - Local" --locale=es -y'
    & docker @compose exec -T -e "LOCAL_DB_PASSWORD=$($secrets['MARIADB_PASSWORD'])" -e "LOCAL_ADMIN_PASSWORD=$($secrets['DRUPAL_ADMIN_PASSWORD'])" drupal sh -c $install
    if ($LASTEXITCODE -ne 0) { throw 'Falló la instalación de Drupal.' }
    $commands = @(
        @('pm:install', 'tienda_alquiler', '-y'),
        @('theme:install', 'tienda_ternos', '-y'),
        @('config:set', 'system.theme', 'default', 'tienda_ternos', '-y'),
        @('config:set', 'system.site', 'page.front', '/tienda', '-y'),
        @('config:set', 'system.date', 'timezone.default', 'America/Lima', '-y'),
        @('role:perm:add', 'anonymous', 'view commerce_product'),
        @('role:perm:add', 'authenticated', 'view commerce_product')
    )
    foreach ($arguments in $commands) {
        & docker @compose exec -T drupal vendor/bin/drush @arguments
        if ($LASTEXITCODE -ne 0) { throw 'Falló la configuración de Drupal.' }
    }
    & docker @compose exec -T drupal chown -R www-data:www-data /opt/drupal/web/sites/default/files
    if ($LASTEXITCODE -ne 0) { throw 'Falló la configuración de permisos de archivos.' }
    $configure = '\Drupal::service("config.installer")->installOptionalConfig(); \Drupal::moduleHandler()->loadInclude("tienda_alquiler", "install"); tienda_alquiler_configurar_recojo();'
    & docker @compose exec -T -u www-data drupal vendor/bin/drush php:eval $configure
    if ($LASTEXITCODE -ne 0) { throw 'Falló la configuración del checkout.' }
    & docker @compose exec -T -u www-data drupal vendor/bin/drush cr
    if ($LASTEXITCODE -ne 0) { throw 'Falló la limpieza de caché.' }
    Write-Host 'Drupal instalado: http://localhost:8088. Ejecuta iniciar-local.ps1 para cargar el catálogo y n8n.'
} finally {
    Pop-Location
}

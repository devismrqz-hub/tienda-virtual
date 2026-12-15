$ErrorActionPreference = 'Stop'
Push-Location $PSScriptRoot
try {
    $compose = @('compose', '-p', 'tienda-ternos-local', '-f', 'compose.yaml', '-f', 'compose.local.yaml')
    & docker @compose up -d --build --wait
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo iniciar Docker Compose.' }

    $bootstrap = & docker @compose exec -T drupal vendor/bin/drush status --field=bootstrap
    if ($LASTEXITCODE -ne 0 -or !($bootstrap -match 'Successful')) {
        throw 'Drupal todavía no está instalado. Ejecuta instalar-local.ps1 con los contenedores locales iniciados.'
    }

    & docker @compose exec -T -u www-data drupal vendor/bin/drush updatedb -y
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo actualizar la base de Drupal.' }
    $siteName = & docker @compose exec -T drupal vendor/bin/drush config:get system.site name --format=string
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo leer el nombre del sitio.' }
    if (($siteName -join '').Trim() -eq 'Tienda de Ternos - Local') {
        Get-Content -Raw -Encoding utf8 scripts/demo-local.php |
            & docker @compose exec -T -u www-data drupal sh -c 'tmp=$(mktemp); cat > "$tmp"; vendor/bin/drush php:script "$tmp"; status=$?; rm -f "$tmp"; exit "$status"'
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo actualizar el catálogo local.' }
    }
    & docker @compose exec -T -u www-data drupal vendor/bin/drush cr
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo limpiar la cache de Drupal.' }

    $workflows = & docker @compose exec -T n8n n8n list:workflow
    if ($LASTEXITCODE -ne 0) { throw 'No se pudieron listar los flujos de n8n.' }
    $reloadN8n = $false
    $definitions = @{
        'Asistente de la tienda de ternos' = '/local/flujo-n8n.json'
        'Avisos de compra y alquiler' = '/local/flujo-avisos-n8n.json'
    }
    foreach ($name in $definitions.Keys) {
        $workflowPattern = '^[^|]+\|' + [regex]::Escape($name) + '$'
        if ($workflows -match $workflowPattern) { continue }
        & docker @compose exec -T n8n n8n import:workflow "--input=$($definitions[$name])"
        if ($LASTEXITCODE -ne 0) { throw "No se pudo importar el flujo $name." }
        $workflows = & docker @compose exec -T n8n n8n list:workflow
        $record = $workflows -match $workflowPattern | Select-Object -First 1
        if ($LASTEXITCODE -ne 0 -or !$record) { throw "No se encontró el flujo $name." }
        $workflowId = ($record -split '\|', 2)[0]
        & docker @compose exec -T n8n n8n publish:workflow "--id=$workflowId"
        if ($LASTEXITCODE -ne 0) { throw "No se pudo publicar el flujo $name." }
        $reloadN8n = $true
    }
    if ($reloadN8n) {
        & docker @compose restart n8n
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo reiniciar n8n.' }
    }

    Write-Host 'Tienda: http://localhost:8088'
    Write-Host 'Catalogo actualizado: http://localhost:8088/catalogo'
    Write-Host 'n8n: http://localhost:5679'
} finally {
    Pop-Location
}

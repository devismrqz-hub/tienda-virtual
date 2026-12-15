$ErrorActionPreference = 'Stop'
Push-Location $PSScriptRoot
try {
    function New-CredentialValue([int] $byteCount) {
        $buffer = New-Object byte[] $byteCount
        $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
        try {
            $generator.GetBytes($buffer)
        } finally {
            $generator.Dispose()
        }
        return [BitConverter]::ToString($buffer).Replace('-', '').ToLowerInvariant()
    }

    if (!(Test-Path -LiteralPath '.env')) {
        $settings = @(
            "MARIADB_PASSWORD=$(New-CredentialValue 24)"
            "MARIADB_ROOT_PASSWORD=$(New-CredentialValue 24)"
            "N8N_ENCRYPTION_KEY=$(New-CredentialValue 32)"
            'TIENDA_AVISOS_MODO=demo'
            'TIENDA_DUENO_WHATSAPP='
        )
        New-Item -Path '.env' -ItemType File -Value (($settings -join [Environment]::NewLine) + [Environment]::NewLine) | Out-Null
        Write-Host 'Configuración de servicios creada en .env.'
    }

    if (!(Test-Path -LiteralPath '.env.local')) {
        $password = New-CredentialValue 24
        New-Item -Path '.env.local' -ItemType File -Value ("DRUPAL_ADMIN_PASSWORD=$password" + [Environment]::NewLine) | Out-Null
        Write-Host 'Contraseña de Drupal generada en .env.local.'
    }
} finally {
    Pop-Location
}

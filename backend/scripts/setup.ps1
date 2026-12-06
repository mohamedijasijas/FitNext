param()
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

function Invoke-Docker {
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Docker command failed. See the error above." }
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw 'Install Docker Desktop, enable Linux containers, then run this script again.'
}
Invoke-Docker info
Invoke-Docker compose version
if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }
Invoke-Docker compose config --quiet
Invoke-Docker compose build api
Invoke-Docker compose up -d --wait mysql mailpit
Invoke-Docker compose run --rm --no-deps api composer install --no-interaction --prefer-dist
if (-not (Select-String -Path '.env' -Pattern '^APP_KEY=.+$' -Quiet)) {
    Invoke-Docker compose run --rm --no-deps api php artisan key:generate --ansi
}
Invoke-Docker compose run --rm --no-deps api php artisan optimize:clear
Invoke-Docker compose run --rm --no-deps api php artisan migrate --force
Invoke-Docker compose up -d --wait api
Invoke-Docker compose exec -T api php artisan test
Write-Host 'FitNext backend setup completed.'
Write-Host 'Default API: http://localhost:8000/api/v1/health'
Write-Host 'Default Mailpit: http://localhost:8025'

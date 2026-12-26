# Inicia os serviços de desenvolvimento no Windows (PowerShell 7+). Uso: .\scripts\dev-start.ps1 [-Apps marceneiro-web,motorista-web]
# Requisitos: PHP 8.4, Composer, Node 22, PostgreSQL 16+ e Redis (Memurai ou WSL). Nada de segredo aqui: tudo vem de backend\.env.
param([string[]]$Apps = @())
$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
$Run = Join-Path $Root '.run'
New-Item -ItemType Directory -Force -Path $Run | Out-Null

foreach ($cmd in 'php', 'node', 'npm') { if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) { throw "Falta: $cmd" } }
if (-not (Test-Path (Join-Path $Root 'backend\vendor'))) { throw "Rode 'composer install' em backend\ antes." }
if (-not (Test-Path (Join-Path $Root 'backend\.env'))) { throw "Copie backend\.env.example para backend\.env e preencha (DB_*, APP_KEY com 'php artisan key:generate')." }

function Start-Svc([string]$Name, [string]$Dir, [string]$Exe, [string[]]$ArgList) {
  $pidFile = Join-Path $Run "$Name.pid"
  if (Test-Path $pidFile) {
    $old = Get-Content $pidFile -ErrorAction SilentlyContinue
    if ($old -and (Get-Process -Id $old -ErrorAction SilentlyContinue)) { Write-Host "• $Name já está rodando"; return }
  }
  $log = Join-Path $Run "$Name.log"
  $p = Start-Process -FilePath $Exe -ArgumentList $ArgList -WorkingDirectory $Dir -RedirectStandardOutput $log -RedirectStandardError "$log.err" -WindowStyle Hidden -PassThru
  Set-Content -Path $pidFile -Value $p.Id
  Write-Host "✓ $Name iniciado (log: .run\$Name.log)"
}

$backend = Join-Path $Root 'backend'
Start-Svc 'api' $backend 'php' @('artisan', 'serve', '--host=127.0.0.1', '--port=8000')
Start-Svc 'reverb' $backend 'php' @('artisan', 'reverb:start', '--port=8080')
Start-Svc 'queue' $backend 'php' @('artisan', 'queue:work', '--tries=3')
Start-Svc 'schedule' $backend 'php' @('artisan', 'schedule:work')

$npm = (Get-Command npm.cmd -ErrorAction SilentlyContinue).Source
if (-not $npm) { $npm = 'npm' }
$sites = [ordered]@{ 'frontend' = 5173; 'radio-web' = 5174; 'news-web' = 5175; 'imoveis-web' = 5176; 'gambiras-web' = 5177; 'carangos-web' = 5178; 'cultura-web' = 5179
  'profissionais-web' = 5180; 'cursos-web' = 5181; 'eventos-web' = 5182; 'politica-web' = 5183; 'motorista-web' = 5184; 'marceneiro-web' = 5185; 'botecos-web' = 5192; 'mecanicos-web' = 5193; 'tv-web' = 5194; 'delivery-web' = 5195 }
foreach ($app in $sites.Keys) {
  if ($Apps.Count -gt 0 -and $app -ne 'frontend' -and -not ($Apps -contains $app)) { continue }
  $dir = Join-Path $Root $app
  if (-not (Test-Path (Join-Path $dir 'node_modules'))) { Write-Host "○ $app sem node_modules (rode npm install)"; continue }
  $name = if ($app -eq 'frontend') { 'web' } else { $app -replace '-web$', '' }
  Start-Svc $name $dir $npm @('run', 'dev', '--', '--host', '127.0.0.1', '--port', "$($sites[$app])")
}
Write-Host "API: http://127.0.0.1:8000/api/v1/health  |  Ônibus: http://127.0.0.1:5173  |  Marceneiros: http://127.0.0.1:5185"

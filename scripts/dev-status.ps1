# Mostra o estado dos serviços de desenvolvimento no Windows.
$Run = Join-Path (Split-Path -Parent $PSScriptRoot) '.run'
if (Test-Path $Run) {
  Get-ChildItem $Run -Filter *.pid | ForEach-Object {
    $id = Get-Content $_.FullName -ErrorAction SilentlyContinue
    if ($id -and (Get-Process -Id $id -ErrorAction SilentlyContinue)) { Write-Host "● $($_.BaseName)  rodando (pid $id)" } else { Write-Host "○ $($_.BaseName)  parado" }
  }
}
try { Invoke-WebRequest -UseBasicParsing -TimeoutSec 5 http://127.0.0.1:8000/api/v1/health | Out-Null; Write-Host '● health ok' } catch { Write-Host '○ health indisponível' }

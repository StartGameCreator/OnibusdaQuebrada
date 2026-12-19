# Para os serviços iniciados por dev-start.ps1 (só os processos que ele mesmo iniciou, pelos arquivos .pid).
$Run = Join-Path (Split-Path -Parent $PSScriptRoot) '.run'
if (-not (Test-Path $Run)) { Write-Host 'Nada rodando.'; return }
Get-ChildItem $Run -Filter *.pid | ForEach-Object {
  $id = Get-Content $_.FullName -ErrorAction SilentlyContinue
  if ($id -and (Get-Process -Id $id -ErrorAction SilentlyContinue)) { Stop-Process -Id $id -Force; Write-Host "■ $($_.BaseName) parado" }
  Remove-Item $_.FullName -Force
}

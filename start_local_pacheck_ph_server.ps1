$ErrorActionPreference = 'Stop'
$project_root = Split-Path -Parent $MyInvocation.MyCommand.Path
$env:PCPH_APP_ENV = 'local'
php "$project_root\database\initialize_micro_recon_sqlite_database.php"
$lan_ip = (Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
  Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } |
  Select-Object -First 1 -ExpandProperty IPAddress)
Write-Host "Starting PaCheck PH (PCPH) [local mode]" -ForegroundColor Green
Write-Host "  PC browser:    http://127.0.0.1:8080" -ForegroundColor Cyan
if ($lan_ip) {
  Write-Host "  Phone (Wi-Fi): http://${lan_ip}:8080" -ForegroundColor Cyan
}
php -S 0.0.0.0:8080 -t "$project_root\public"

$ErrorActionPreference = 'Stop'
$project_root = Split-Path -Parent $MyInvocation.MyCommand.Path
$env:PCPH_APP_ENV = 'local'
php "$project_root\database\initialize_micro_recon_sqlite_database.php"
Write-Host "Starting PaCheck PH (PCPH) [local mode] at http://127.0.0.1:8080" -ForegroundColor Green
php -S 127.0.0.1:8080 -t "$project_root\public"

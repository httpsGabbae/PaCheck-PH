$ErrorActionPreference = 'Stop'
$project_root = Split-Path -Parent $MyInvocation.MyCommand.Path
php "$project_root\database\initialize_micro_recon_sqlite_database.php"
Write-Host "Starting PaCheck PH (PCPH) at http://127.0.0.1:8080" -ForegroundColor DarkYellow
php -S 127.0.0.1:8080 -t "$project_root\public"

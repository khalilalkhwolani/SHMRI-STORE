$ErrorActionPreference = 'Continue'
Write-Host '=== SHMRI local environment check ===' -ForegroundColor Cyan
foreach ($cmd in @('php','composer','node','npm','psql')) {
    $found = Get-Command $cmd -ErrorAction SilentlyContinue
    if ($found) { Write-Host ("{0}: {1}" -f $cmd, $found.Source) -ForegroundColor Green }
    else { Write-Host ("{0}: not found in PATH" -f $cmd) -ForegroundColor Yellow }
}
if (Get-Command php -ErrorAction SilentlyContinue) {
    php -v
    Write-Host 'PHP ini:'
    php --ini
    Write-Host 'Required extensions:'
    php -m | Select-String -Pattern 'bcmath|ctype|curl|dom|fileinfo|gd|intl|mbstring|openssl|PDO|pdo_pgsql|tokenizer|xml|zip'
}
if (Get-Command composer -ErrorAction SilentlyContinue) { composer -V }
if (Get-Command node -ErrorAction SilentlyContinue) { node -v; npm -v }
$service = Get-Service -Name 'postgresql-x64-18' -ErrorAction SilentlyContinue
if ($service) { $service | Select-Object Name, Status, DisplayName | Format-Table -AutoSize }
if (Get-Command Test-NetConnection -ErrorAction SilentlyContinue) {
    Test-NetConnection 127.0.0.1 -Port 5432 -InformationLevel Quiet
}

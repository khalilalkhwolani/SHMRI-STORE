$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $Root

function Require-Command([string]$Name) {
    if (-not (Get-Command $Name -ErrorAction SilentlyContinue)) {
        throw "Required command '$Name' was not found in PATH. Check Laragon / Windows PATH, then open a new PowerShell window."
    }
}

Require-Command 'php'
Require-Command 'composer'
Require-Command 'node'
Require-Command 'npm'

$PhpVersionText = (& php -r "echo PHP_VERSION;").Trim()
$PhpVersion = [version]$PhpVersionText
if ($PhpVersion -lt [version]'8.3.0') {
    throw "PHP 8.3 or later is required by Laravel 13. Detected PHP $PhpVersionText."
}

$NodeVersionText = (& node -p "process.versions.node").Trim()
$NodeVersion = [version]$NodeVersionText
if ($NodeVersion -lt [version]'22.12.0') {
    throw "Node.js 22.12 or later is required by this Vite toolchain. Detected Node $NodeVersionText."
}

$LoadedExtensions = @((& php -r "echo implode(PHP_EOL, get_loaded_extensions());") -split "`r?`n" | ForEach-Object { $_.Trim().ToLowerInvariant() })
$RequiredExtensions = @('bcmath','ctype','curl','dom','fileinfo','gd','intl','mbstring','openssl','pdo','pdo_pgsql','tokenizer','xml','zip')
$MissingExtensions = @($RequiredExtensions | Where-Object { $_ -notin $LoadedExtensions })
if ($MissingExtensions.Count -gt 0) {
    throw "Missing PHP extensions: $($MissingExtensions -join ', '). Enable them in the php.ini used by this CLI (run 'php --ini'), then reopen PowerShell."
}

$PgService = Get-Service -Name 'postgresql-x64-18' -ErrorAction SilentlyContinue
if ($null -eq $PgService) {
    Write-Warning 'The PostgreSQL 18 Windows service was not found by this name. Confirm your PostgreSQL service is installed and running.'
} elseif ($PgService.Status -ne 'Running') {
    throw "PostgreSQL service is not running. Start '$($PgService.Name)' from Windows Services, then retry."
}

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
    Write-Host ''
    Write-Host 'Created .env. Before running setup again:' -ForegroundColor Yellow
    Write-Host '1. Create the shmri_store and shmri_test databases and the shmri_app role in PostgreSQL.'
    Write-Host '2. Edit .env: set DB_USERNAME and DB_PASSWORD to match that role.'
    Write-Host '3. Keep DB_HOST=127.0.0.1 and DB_PORT=5432 for a default local PostgreSQL installation.'
    Write-Host '4. Run .\scripts\setup.ps1 again.'
    exit 0
}

$EnvContent = Get-Content '.env' -Raw
if ($EnvContent -match '(?m)^DB_HOST=db\s*$') {
    throw "Your .env still uses DB_HOST=db (Docker). Change it to DB_HOST=127.0.0.1 for native PostgreSQL."
}
if ($EnvContent -match 'REPLACE_WITH_YOUR_LOCAL_PASSWORD') {
    throw "Set DB_PASSWORD in .env to the password you assigned to PostgreSQL role shmri_app."
}

Write-Host 'Installing PHP dependencies...' -ForegroundColor Green
composer install --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'composer install failed.' }

$EnvContent = Get-Content '.env' -Raw
if ($EnvContent -match '(?m)^APP_KEY=\s*$') {
    php artisan key:generate
    if ($LASTEXITCODE -ne 0) { throw 'Laravel application key generation failed.' }
}

Write-Host 'Running database migrations...' -ForegroundColor Green
php artisan migrate --force
if ($LASTEXITCODE -ne 0) { throw 'Database migrations failed. Verify the database, role, password, and pdo_pgsql extension.' }

php artisan filament:assets
if ($LASTEXITCODE -ne 0) { throw 'Could not publish Filament assets.' }

php artisan storage:link
if ($LASTEXITCODE -ne 0) { throw 'Could not create the public storage link.' }

Write-Host 'Installing frontend dependencies...' -ForegroundColor Green
npm install
if ($LASTEXITCODE -ne 0) { throw 'npm install failed.' }

Write-Host 'Building frontend assets...' -ForegroundColor Green
npm run build
if ($LASTEXITCODE -ne 0) { throw 'npm run build failed.' }

Write-Host ''
Write-Host 'Setup completed. Create the first owner account:' -ForegroundColor Green
php artisan shmri:create-admin
if ($LASTEXITCODE -ne 0) { throw 'Owner account creation failed.' }
Write-Host ''
Write-Host 'Start the app using two PowerShell windows:' -ForegroundColor Green
Write-Host 'Window 1: php artisan serve'
Write-Host 'Window 2: npm run dev'
Write-Host 'Storefront: http://127.0.0.1:8000'
Write-Host 'Admin:      http://127.0.0.1:8000/admin'

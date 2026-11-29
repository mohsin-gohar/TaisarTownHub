<#
.SYNOPSIS
Builds Hostinger Premium (shared/PHP) upload packages for TaisarTownHub.

Safe by design:
  - Runs locally only; never touches a production server.
  - Contains no credentials/secrets and never writes a real .env.
  - Rebuilds frontend/node_modules via npm ci and backend/vendor via composer install --no-dev.
  - Output: deployment/hostinger/frontend-upload.zip, backend-app.zip, backend-public.zip
#>
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
$frontendDist = Join-Path $root 'frontend\dist'
$frontendDir  = Join-Path $here 'frontend'
$backendSrc   = Join-Path $root 'backend'
$backendDir   = Join-Path $here 'backend-app'
$publicDir    = Join-Path $here 'backend-public'

function Invoke-Native([string]$file, [string[]]$cmdArgs) {
    # PowerShell 5.1 treats any stderr output from a native command as a
    # terminating error when ErrorActionPreference is Stop; npm/composer write
    # harmless warnings to stderr, so downgrade for the call and check exit code.
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $file @cmdArgs 2>&1 | ForEach-Object { Write-Host $_ } }
    finally { $ErrorActionPreference = $old }
    if ($LASTEXITCODE -ne 0) { throw "$file failed with exit code $LASTEXITCODE" }
}

function Write-Utf8NoBom([string]$path, [string]$text) {
    $utf8 = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($path, $text, $utf8)
}

function Reset-Dir([string]$path) {
    if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path -Recurse -Force }
    New-Item -ItemType Directory -Path $path -Force | Out-Null
}

function New-ZipFromDir([string]$sourceDir, [string]$zipPath) {
    if (Test-Path -LiteralPath $zipPath) { Remove-Item -LiteralPath $zipPath -Force }
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [System.IO.Compression.ZipFile]::Open($zipPath, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        $full = [System.IO.Path]::GetFullPath($sourceDir).TrimEnd('\')
        foreach ($f in Get-ChildItem -LiteralPath $full -Recurse -Force -File) {
            $rel = $f.FullName.Substring($full.Length + 1).Replace('\', '/')
            $entry = $zip.CreateEntry($rel, [System.IO.Compression.CompressionLevel]::Optimal)
            $stream = $entry.Open()
            $bytes = [System.IO.File]::ReadAllBytes($f.FullName)
            $stream.Write($bytes, 0, $bytes.Length)
            $stream.Dispose()
        }
    } finally { $zip.Dispose() }
    Write-Host ("  ZIP: {0} ({1:N1} MB)" -f $zipPath, ((Get-Item $zipPath).Length / 1MB))
}

Write-Host '== 1/5 Frontend production build (npm ci + vite build + prerender) =='
Push-Location $root
Invoke-Native 'npm' @('run','build')
Pop-Location
if (-not (Test-Path -LiteralPath (Join-Path $frontendDist 'index.html'))) { throw 'dist/index.html missing.' }

Write-Host '== 2/5 Stage frontend (contents of dist at package root) =='
Reset-Dir $frontendDir
Copy-Item -Path (Join-Path $frontendDist '*') -Destination $frontendDir -Recurse -Force
$htaccess = @'
# Hostinger Premium (Apache) — React/Vite SPA in public_html
Options -Indexes
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /

    # The API subdomain uses /api inside public_html. Let its own Laravel
    # .htaccess handle those requests; never SPA-rewrite them.
    RewriteRule ^api(/.*)?$ - [L]

    # Real files (hashed assets, prerendered *.html, images) and directories.
    RewriteCond %{REQUEST_FILENAME} -f [OR]
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteRule ^ - [L]

    # Direct refresh of a prerendered route: /properties -> properties.html
    RewriteCond %{REQUEST_FILENAME}.html -f
    RewriteRule ^(.+?)/?$ /$1.html [L]

    # Client-side routes -> SPA shell.
    RewriteRule ^ /index.html [L]
</IfModule>
<IfModule mod_headers.c>
    <FilesMatch "\.(js|css)$">
        Header set Cache-Control "public, max-age=31536000, immutable"
    </FilesMatch>
</IfModule>
<FilesMatch "^\.(env|git|htaccess|htpasswd)">
    Require all denied
</FilesMatch>
'@
Write-Utf8NoBom (Join-Path $frontendDir '.htaccess') $htaccess

Write-Host '== 3/5 Stage Laravel backend (private app, production vendor only) =='
Reset-Dir $backendDir
foreach ($d in @('app','bootstrap','config','database','public','resources','routes')) {
    Copy-Item -Path (Join-Path $backendSrc $d) -Destination $backendDir -Recurse -Force
}
foreach ($f in @('artisan','composer.json','composer.lock')) {
    Copy-Item -Path (Join-Path $backendSrc $f) -Destination $backendDir -Force
}
# No compiled caches, no .env, no tests, no dev tooling.
$cacheDir = Join-Path $backendDir 'bootstrap\cache'
if (Test-Path -LiteralPath $cacheDir) {
    Get-ChildItem -LiteralPath $cacheDir -File | Where-Object { $_.Name -ne '.gitignore' } | Remove-Item -Force
}
# Storage skeleton only — no logs, no quarantine files, no sqlite backups.
$storage = Join-Path $backendDir 'storage'
Reset-Dir $storage
foreach ($d in @('app\backups','app\private\documents','app\private\quarantine','app\public\maps','framework\cache\data','framework\sessions','framework\testing','framework\views','logs')) {
    $p = Join-Path $storage $d
    New-Item -ItemType Directory -Path $p -Force | Out-Null
    Write-Utf8NoBom (Join-Path $p '.gitignore') "*`n!.gitignore`n"
}
Write-Utf8NoBom (Join-Path $storage 'app\.gitignore') "*`n!.gitignore`n"
Write-Utf8NoBom (Join-Path $storage 'app\private\.gitignore') "*`n!.gitignore`n"
Write-Utf8NoBom (Join-Path $storage 'framework\.gitignore') "*`n!.gitignore`n"
# Keep real public map assets used by the marketplace (if present).
$mapSrc = Join-Path $backendSrc 'storage\app\public\maps'
if (Test-Path -LiteralPath $mapSrc) {
    Copy-Item -Path (Join-Path $mapSrc '*') -Destination (Join-Path $storage 'app\public\maps') -Recurse -Force
}
Write-Host '  composer install --no-dev --prefer-dist --optimize-autoloader'
Push-Location $backendDir
Invoke-Native 'composer' @('install','--no-dev','--prefer-dist','--optimize-autoloader','--no-interaction')
Pop-Location

Write-Host '== 4/5 Stage public document root (ONLY backend/public) =='
Reset-Dir $publicDir
Copy-Item -Path (Join-Path $backendSrc 'public\*') -Destination $publicDir -Force
$indexTemplate = @'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
 * HOSTINGER PREMIUM SHARED HOSTING — PUBLIC FRONT CONTROLLER
 * ---------------------------------------------------------
 * This is the ONLY Laravel file exposed via api.taisartownhub.com.
 * Extract backend-app.zip to a private directory OUTSIDE public_html,
 * then replace the placeholder below with that directory's ABSOLUTE path
 * (get it from hPanel File Manager path bar / SFTP account details).
 */
$appBase = '/REPLACE_WITH_PRIVATE_BACKEND_APP_ABSOLUTE_PATH';

if (file_exists($maintenance = $appBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $appBase.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appBase.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
'@
Write-Utf8NoBom (Join-Path $publicDir 'index.php') $indexTemplate

Write-Host '== 5/5 Create reproducible ZIPs (contents at archive root) =='
New-ZipFromDir $frontendDir (Join-Path $here 'frontend-upload.zip')
New-ZipFromDir $backendDir (Join-Path $here 'backend-app.zip')
New-ZipFromDir $publicDir (Join-Path $here 'backend-public.zip')

Write-Host 'Done. Verify the archives with: Expand-Archive or 7-Zip; no nested dist/dist or backend-app/ folder.'

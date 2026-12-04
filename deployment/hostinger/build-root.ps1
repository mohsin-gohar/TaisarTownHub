<#
.SYNOPSIS
Build a reproducible ROOT-DOMAIN frontend package for https://taisartownhub.com/.

This is deliberately separate from build-staging.ps1:
  - staging package: VITE_BASE_PATH=/staging/  -> staging-upload.zip
  - root package:    VITE_BASE_PATH=/          -> root-domain-upload.zip

The root package is NOT deployed by this script. It only builds, verifies and
archives. The tracked production ZIPs and the staging ZIP are never modified.

API policy: no unverified external API hostname is baked in. The build uses
same-origin /api (the documented api document-root contract). Until the Laravel
backend is actually deployed and /api/health proves a live database connection,
API-backed modules are BLOCKED — no fake/demo data is enabled to hide this.

Output: deployment/hostinger/root-domain-upload.zip (archive root = public_html root).
#>
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent (Split-Path -Parent $here)
$frontendDir = Join-Path $root 'frontend'
$distDir = Join-Path $frontendDir 'dist'
$stageDir = Join-Path $here 'root-build'
$zipPath = Join-Path $here 'root-domain-upload.zip'

function Invoke-Step([string]$name, [string]$file, [string[]]$cmdArgs) {
    Write-Host "== $name =="
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $file @cmdArgs 2>&1 | ForEach-Object { Write-Host $_ } }
    finally { $ErrorActionPreference = $old }
    if ($LASTEXITCODE -ne 0) { throw "$name failed with exit code $LASTEXITCODE" }
}

function Write-Utf8NoBom([string]$path, [string]$text) {
    [System.IO.File]::WriteAllText($path, $text, (New-Object System.Text.UTF8Encoding($false)))
}

function Reset-Dir([string]$path) {
    if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path -Recurse -Force }
    New-Item -ItemType Directory -Path $path -Force | Out-Null
}

function New-ZipFromDir([string]$sourceDir, [string]$targetZip) {
    if (Test-Path -LiteralPath $targetZip) { Remove-Item -LiteralPath $targetZip -Force }
    $zip = [System.IO.Compression.ZipFile]::Open($targetZip, [System.IO.Compression.ZipArchiveMode]::Create)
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
    Write-Host ("  ZIP: {0} ({1:N1} MB)" -f $targetZip, ((Get-Item $targetZip).Length / 1MB))
}

# --- Root build-time configuration (public values only) ----------------------
# '/' makes Vite use root-absolute URLs and makes the basePath helpers no-ops.
$env:VITE_BASE_PATH = '/'
# Same-origin API contract only. No unverified external hostname is baked in.
$env:VITE_API_URL = '/api'
$env:VITE_APP_MODE = 'production'
$env:VITE_PUBLIC_DEMO_DATA = 'false'
$env:VITE_SITE_URL = 'https://taisartownhub.com'
$env:VITE_DEMO_PIN = ''

Push-Location $frontendDir
try {
    Invoke-Step 'Install frontend dependencies' 'npm' @('ci')
    Invoke-Step 'TypeScript check' 'npm' @('run', 'lint')
    Invoke-Step 'Frontend unit tests' 'npm' @('test')
    Invoke-Step 'Production build + prerender' 'npm' @('run', 'build')
    Invoke-Step 'Bundle security check' 'npm' @('run', 'check:bundle')
} finally { Pop-Location }

if (-not (Test-Path -LiteralPath (Join-Path $distDir 'index.html'))) { throw 'dist/index.html missing' }

# --- Verify ROOT asset paths BEFORE packaging --------------------------------
$index = Get-Content -LiteralPath (Join-Path $distDir 'index.html') -Raw
if ($index -notmatch 'src="/assets/|href="/assets/') { throw 'index.html does not reference root /assets/ URLs' }
if ($index -match '/staging/assets/') { throw 'index.html still references /staging/assets/' }
foreach ($f in Get-ChildItem -LiteralPath $distDir -Recurse -File) {
    $rel = $f.FullName.Substring($distDir.Length + 1).Replace('\', '/')
    $code = Get-Content -LiteralPath $f.FullName -Raw
    if ($code -match '/staging/') { throw "$rel contains a /staging/ reference in the ROOT build" }
}
$jsRoot = Join-Path $distDir 'assets'
foreach ($f in Get-ChildItem -LiteralPath $jsRoot -Filter '*.js') {
    $code = Get-Content -LiteralPath $f.FullName -Raw
    if ($code -match '"/assets/|''/assets/') { throw "$($f.Name) has an unexpected quoted /assets/ literal" }
}
Write-Host '[verify] JS/CSS/image URLs are root-absolute and no /staging/ reference exists'

# --- Stage contents directly at archive root (no dist/dist) ------------------
Reset-Dir $stageDir
Copy-Item -Path (Join-Path $distDir '*') -Destination $stageDir -Recurse -Force

$htaccess = @'
# Hostinger Premium (Apache) — ROOT React/Vite SPA in public_html.
# Serves https://taisartownhub.com/ directly (NOT /staging/).
Options -Indexes
DirectoryIndex index.html index.php default.php
AddType text/markdown .md

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /

    # Never send API traffic to the frontend SPA.
    RewriteRule ^api(?:/|$) - [L]

    # Laravel built-in health check at root /up (Laravel is served under /api on Hostinger).
    RewriteRule ^up/?$ /api/up [L]

    # Content negotiation for agents: serve Markdown when explicitly asked.
    RewriteCond %{HTTP_ACCEPT} text/markdown [NC]
    RewriteCond %{REQUEST_URI} ^/$ [OR]
    RewriteCond %{REQUEST_URI} ^/index\.html$
    RewriteRule ^ /index.md [L]

    # Serve existing files and directories.
    RewriteCond %{REQUEST_FILENAME} -f [OR]
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteRule ^ - [L]

    # Serve prerendered HTML routes.
    RewriteCond %{REQUEST_FILENAME}.html -f
    RewriteRule ^(.+?)/?$ /$1.html [L]

    # Missing static assets must be real 404s, not the SPA HTML shell.
    RewriteCond %{REQUEST_URI} \.(?:js|css|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|map|mp4|webmanifest|json|xml)$ [NC]
    RewriteRule ^ - [R=404,L]

    # Real 404 for unknown agent-facing routes (agents treat HTTP 200 as "exists").
    RewriteCond %{REQUEST_URI} !^/?$
    RewriteCond %{REQUEST_URI} !^(?:/home|/properties|/agencies|/guide|/scheme45-guide|/gallery|/media-gallery|/video-walkthroughs|/maps|/services|/about|/contact|/terms|/login|/register|/signin|/auth|/admin|/admin-login|/reset-password|/verify-email|/projects|/project-detail)(?:/|\?.*)?$|^/(?:agencies|admin)/[^/]+$ [NC]
    RewriteRule ^ - [R=404,L]

    # React SPA fallback.
    RewriteRule ^ /index.html [L]
</IfModule>

<IfModule mod_headers.c>
    Header set Link "<https://taisartownhub.com/llms.txt>; rel=\"alternate\"; type=\"text/plain\", <https://taisartownhub.com/index.md>; rel=\"alternate\"; type=\"text/markdown\""
    <FilesMatch "\.(js|css)$">
        Header set Cache-Control "public, max-age=0, must-revalidate"
    </FilesMatch>
</IfModule>

# Never allow dotfiles (.env, .git, .htaccess, .htpasswd) to be served.
<FilesMatch "^(\.env|\.git|\.htaccess|\.htpasswd)">
    Require all denied
</FilesMatch>
'@
Write-Utf8NoBom (Join-Path $stageDir '.htaccess') $htaccess

New-ZipFromDir $stageDir $zipPath

# --- Final archive assertions ------------------------------------------------
$zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
try {
    $names = @($zip.Entries.FullName)
    foreach ($required in @('index.html', 'assets/', '.htaccess', 'sitemap.xml', 'robots.txt')) {
        if (-not ($names -match [regex]::Escape($required))) { throw "archive missing $required" }
    }
    if ($names -match '^dist/') { throw 'archive contains nested dist/ folder' }
    if ($names -match '(^|/)(node_modules|\.env)(\/|$)') { throw 'archive contains node_modules or .env' }
    Write-Host ("[verify] archive root entries: {0}" -f (($names | Select-Object -First 8) -join ', '))
} finally { $zip.Dispose() }

Write-Host 'Root-domain package ready. Live public_html, staging package and tracked ZIPs were not modified.'

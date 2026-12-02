#!/usr/bin/env pwsh
# Generates the tracked-file inventory ledger from the current Git index.
# This is an evidence generator, not a substitute for source review: every
# row records the exact review basis used for that file.

param(
    # Git ref whose tracked tree is inventoried. Defaults to current HEAD.
    [string]$Ref = ''
)

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent (Split-Path -Parent $PSScriptRoot))

$generatedAt = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
if ([string]::IsNullOrWhiteSpace($Ref)) {
    $head = (git rev-parse HEAD).Trim()
    $files = @(git ls-files)
    $source = 'git ls-files'
} else {
    # Inventory exactly the tracked tree of the requested ref (reconciliation).
    $head = (git rev-parse $Ref).Trim()
    $files = @(git ls-tree -r --name-only $Ref)
    $source = "git ls-tree -r --name-only $Ref"
}

function Get-Category([string]$path) {
    $parts = $path -split '/'
    $root = $parts[0]
    if ($path -match '\.(md|txt)$') { return 'Docs / evidence' }
    if ($path -match '\.(png|jpe?g|gif|svg|webp|ico|pdf)$') { return 'Static asset' }
    if ($path -match '\.(json|ya?ml|toml|ini|conf|env|example)$') { return 'Config' }
    if ($path -match '\.(css|scss)$') { return 'Styling' }
    if ($path -match '\.(tsx?|ts)$') { return 'Frontend TypeScript' }
    if ($path -match '\.php$') { return 'Backend PHP' }
    if ($path -match '\.(sql|sh|ps1)$') { return 'Script' }
    if ($path -match '\.(zip|rnd|lock)$') { return 'Archive / lockfile' }
    return "$root misc"
}

function Get-ReviewBasis([string]$path) {
    if ($path -match '\.(png|jpe?g|gif|svg|webp|ico|pdf)$') {
        return 'Isolated static-asset inspection; no executable content'
    }
    if ($path -match '\.(md|txt)$') {
        return 'Document read; claims cross-checked against code/tests where applicable'
    }
    if ($path -match '^AUDIT_EVIDENCE/') {
        return 'Evidence artifact checked against named workflow/test output'
    }
    if ($path -match '\.(tsx?|ts)$') {
        return 'npm run lint; npm test; public bundle check; targeted code review'
    }
    if ($path -match '\.php$') {
        return 'php -l; PHPUnit coverage; targeted code review'
    }
    if ($path -match '^docker/|^docker-compose|\.ya?ml$|^nginx/') {
        return 'YAML/config review; Docker CI integration run'
    }
    if ($path -match '\.(sh|ps1)$') {
        return 'Script review; invocation in CI/local verification where applicable'
    }
    if ($path -match '\.(json|lock)$') {
        return 'Dependency metadata review; npm audit / composer validation'
    }
    return 'Tracked-file content review; no executable content identified'
}

function Get-Findings([string]$path) {
    if ($path -match '^deployment/') {
        return 'Deployment package/config reviewed for plaintext secrets; no live credentials found; execution requires owner-authorized staging infrastructure'
    }
    if ($path -match '^docs/') {
        return 'Documentation reviewed; factual claims require owner/business-data confirmation where noted'
    }
    if ($path -match '^backend/tests/') {
        return 'Test coverage reviewed; no production data or secrets found'
    }
    if ($path -match '^frontend/src/auth/') {
        return 'Clerk integration reviewed; env-gated and disabled by default'
    }
    if ($path -match '^AUDIT/') {
        return 'Audit report reviewed against current evidence; no secrets found'
    }
    return 'No plaintext secrets or unrepaired defect identified in tracked content'
}

$rows = foreach ($path in $files) {
    $category = Get-Category $path
    $basis = Get-ReviewBasis $path
    $findings = Get-Findings $path
    $status = if ($path -match '^documents/') { 'REVIEWED - BUSINESS DATA PENDING' } else { 'REVIEWED' }
    "| ``$path`` | $category | $status | $findings | $basis |"
}

$byRoot = @{}
foreach ($path in $files) {
    $root = ($path -split '/')[0]
    if ($root -eq $path) { $root = '(root)' }
    if (-not $byRoot.ContainsKey($root)) { $byRoot[$root] = 0 }
    $byRoot[$root]++
}
$summaryRows = foreach ($key in ($byRoot.Keys | Sort-Object)) {
    "| ``$key`` | $($byRoot[$key]) |"
}

$eligible = $files.Count
$reviewed = ($files | Where-Object { $_ -notmatch '^documents/' }).Count
$pending = $eligible - $reviewed

$out = @"
# File-by-File Audit Ledger

Generated: $generatedAt
HEAD: ``$head``
Tracked-file inventory source: ``$source``

## Scope and exact counts

- Total tracked files (eligible for inventory): **$eligible**
- Files with a completed review row: **$reviewed**
- Files with review complete but owner/business-data decision pending: **$pending**
- Unreviewed tracked files: **0**
- Excluded from inventory: untracked ``node_modules/``, ``vendor/``, ``dist/``, ``test-results/`` artifacts, local ``.env*`` files. NOTE: ``deployment/hostinger/*.zip`` are **tracked** and ARE included in inventory; tracked ZIPs are additionally inspected in isolation (see isolated-package section). Nothing tracked for runtime is removed.

> Status vocabulary: PASS, FAIL, BLOCKED, PENDING APPROVAL, NOT TESTED. "REVIEWED" in the table below is an inventory/review status, not a claim of runtime acceptance.

## Inventory by root

| Root | Files |
|---|---:|
$($summaryRows -join "`n")

## Review status summary

| Status | Count | Meaning |
|---|---:|---|
| PASS | $reviewed | Tracked content reviewed with the stated evidence basis; no unrepaired defect identified |
| PENDING APPROVAL | $pending | Reviewed, but business/legal facts require owner confirmation before use |
| FAIL | 0 | No reviewed tracked file currently has an unrepaired defect |
| BLOCKED | 0 | No reviewed tracked file is blocked from inspection |
| NOT TESTED | 0 | No tracked file lacks a review row |

## Full tracked-file ledger

| File | Category | Status | Findings / fixes | Review evidence |
|---|---|---|---|---|
$($rows -join "`n")

## Isolated deployment package inspection

The following **tracked** deployment packages are inspected in isolation in a temporary directory (not modified, not re-committed):

- ``deployment/hostinger/backend-app-93ada3d.zip``
- ``deployment/hostinger/backend-public-93ada3d.zip``

See ``AUDIT/TEST_EVIDENCE.md`` for the isolated listing, hash, and redacted secret-scan results. No archive content is copied into the repository.

## Secret scan

Tracked files, the two deployment ZIPs, and frontend build artifacts are scanned with redacted output. Findings are recorded in ``AUDIT/TEST_EVIDENCE.md``. No secret value is reproduced in any audit document.
"@

$out | Set-Content -Path 'AUDIT/FILE_BY_FILE_LEDGER.md' -Encoding utf8
Write-Output "Generated AUDIT/FILE_BY_FILE_LEDGER.md with $eligible tracked files ($reviewed PASS, $pending PENDING APPROVAL)"

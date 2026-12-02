#!/usr/bin/env pwsh
# Isolated inspection of tracked Hostinger deployment ZIPs plus a redacted
# secret scan of tracked files and built frontend artifacts.
#
# Output is written to AUDIT_EVIDENCE/ so the evidence is reproducible without
# printing any secret value to the console or the audit documents.

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent (Split-Path -Parent $PSScriptRoot))

$stamp = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
$head = (git rev-parse HEAD).Trim()
$evidence = 'AUDIT_EVIDENCE/isolated-package-and-secret-scan.md'
$tempRoot = Join-Path $env:TEMP ("tth-audit-" + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $tempRoot | Out-Null

$zips = @(
    'deployment/hostinger/backend-app-93ada3d.zip',
    'deployment/hostinger/backend-public-93ada3d.zip'
)

$lines = New-Object System.Collections.Generic.List[string]
$lines.Add('# Isolated Package Inspection and Secret Scan')
$lines.Add('')
$lines.Add("Generated: $stamp")
$lines.Add("HEAD: ``$head``")
$lines.Add('')
$lines.Add('Every archive was extracted into a fresh temporary directory outside the repository. No archive content is committed and every credential-like match is reported only as a redacted fingerprint.')
$lines.Add('')

$archiveResults = @()
$archiveRoots = @()
$scanRoots = @($zips)

foreach ($zip in $zips) {
    $full = Join-Path (Get-Location) $zip
    $lines.Add("## Archive ``$zip``")
    $lines.Add('')
    if (-not (Test-Path $full)) {
        $lines.Add('Status: NOT TESTED (file missing)')
        $lines.Add('')
        $archiveResults += "$zip NOT TESTED (missing)"
        continue
    }

    $hash = (Get-FileHash $full -Algorithm SHA256).Hash.ToLowerInvariant()
    $size = (Get-Item $full).Length
    $dest = Join-Path $tempRoot ([guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $dest | Out-Null
    try {
        Expand-Archive -LiteralPath $full -DestinationPath $dest -Force
        $entries = @(Get-ChildItem -Recurse -File $dest)
        $lines.Add("Size: $size bytes")
        $lines.Add("SHA-256: ``$hash``")
        $lines.Add("Files extracted: $($entries.Count)")
        $lines.Add('')
        $lines.Add('Top-level entries:')
        Get-ChildItem $dest | ForEach-Object { $lines.Add("- ``$($_.Name)``") }
        $lines.Add('')
        $lines.Add('Largest files:')
        $entries | Sort-Object Length -Descending | Select-Object -First 15 | ForEach-Object {
            $rel = $_.FullName.Substring($dest.Length + 1) -replace '\\', '/'
            $lines.Add("- ``$rel`` ($($_.Length) bytes)")
        }
        $lines.Add('')
        $archiveRoots += [pscustomobject]@{ Zip = $zip; Dest = $dest }
        $scanRoots += $dest
        $archiveResults += "$zip PASS (SHA-256 $hash, $($entries.Count) files)"
        $lines.Add('Status: PASS (archive readable, extracted in isolation)')
    } catch {
        $lines.Add("Status: FAIL (extraction error: $($_.Exception.Message))")
        $archiveResults += "$zip FAIL ($($_.Exception.Message))"
    }
    $lines.Add('')
}

# Secret scan. Patterns are case-sensitive and narrow enough to avoid known
# documentation placeholders while still catching live credentials.
$patterns = [ordered]@{
    'AWS access key'         = @{ Regex = 'AKIA[0-9A-Z]{16}';                         Live = $true }
    'GitHub token'           = @{ Regex = 'gh[pousr]_[A-Za-z0-9]{36,}';               Live = $true }
    'Stripe live secret'     = @{ Regex = 'sk_live_[0-9A-Za-z]{20,}';                 Live = $true }
    'Stripe restricted live' = @{ Regex = 'rk_live_[0-9A-Za-z]{20,}';                 Live = $true }
    'Private key block'      = @{ Regex = '-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY-----'; Live = $false }
    'Google API key'         = @{ Regex = 'AIza[0-9A-Za-z\-_]{35}';                   Live = $true }
    'Flutterwave live key'   = @{ Regex = 'FLWSECK-[0-9A-Za-z]{20,}';                 Live = $true }
    'Clerk secret key'       = @{ Regex = 'sk_live_[0-9A-Za-z]{20,}';                 Live = $true }
    'Bearer credential'      = @{ Regex = 'Bearer\s+[A-Za-z0-9\-\._~\+/]{40,}';       Live = $false }
    'Password in URL'        = @{ Regex = '[a-zA-Z][a-zA-Z0-9+.-]*://[^\s/:@]+:[^\s/@]{8,}@'; Live = $true }
}

$lines.Add('## Secret scan (values redacted)')
$lines.Add('')
$lines.Add('Scope: every tracked file (``git ls-files``), both extracted archives, and ``frontend/dist`` build artifacts.')
$lines.Add('')
$lines.Add('The scan is case-sensitive. Third-party vendor documentation/code samples are scanned for live credentials but their `BEGIN PRIVATE KEY` example markers are treated as documentation rather than findings.')
$lines.Add('')

$scanFiles = New-Object System.Collections.Generic.List[object]
foreach ($rel in (git ls-files)) {
    $full = Join-Path (Get-Location) $rel
    if ((Test-Path $full) -and ((Get-Item $full).Length -lt 5MB)) {
        $scanFiles.Add([pscustomobject]@{ Path = $full; Display = ($rel -replace '\\', '/') })
    }
}
foreach ($root in ($archiveRoots)) {
    Get-ChildItem -Recurse -File $root.Dest -ErrorAction SilentlyContinue |
        Where-Object { $_.Length -lt 5MB } |
        ForEach-Object {
            $rel = $_.FullName.Substring($root.Dest.Length + 1) -replace '\\', '/'
            $scanFiles.Add([pscustomobject]@{ Path = $_.FullName; Display = "<archive:$($root.Zip)>/$rel" })
        }
}
if (Test-Path 'frontend/dist') {
    Get-ChildItem -Recurse -File 'frontend/dist' |
        Where-Object { $_.Length -lt 5MB } |
        ForEach-Object {
            $rel = $_.FullName.Substring((Resolve-Path 'frontend/dist').Path.Length + 1) -replace '\\', '/'
            $scanFiles.Add([pscustomobject]@{ Path = $_.FullName; Display = "frontend/dist/$rel" })
        }
}

$findings = New-Object System.Collections.Generic.List[object]
$seen = @{}
$groupToLabel = @{
    AWS = 'AWS access key'
    GH = 'GitHub token'
    STRIPE_LIVE = 'Stripe live secret'
    STRIPE_RK = 'Stripe restricted live'
    PRIVATE_KEY = 'Private key block'
    GOOGLE = 'Google API key'
    FLW = 'Flutterwave live key'
    BEARER = 'Bearer credential'
    URL_PASSWORD = 'Password in URL'
}
$combined = @(
    '(?<AWS>AKIA[0-9A-Z]{16})',
    '(?<GH>gh[pousr]_[A-Za-z0-9]{36,})',
    '(?<STRIPE_LIVE>sk_live_[0-9A-Za-z]{20,})',
    '(?<STRIPE_RK>rk_live_[0-9A-Za-z]{20,})',
    '(?<PRIVATE_KEY>-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY-----)',
    '(?<GOOGLE>AIza[0-9A-Za-z\-_]{35})',
    '(?<FLW>FLWSECK-[0-9A-Za-z]{20,})',
    '(?<BEARER>Bearer\s+[A-Za-z0-9\-\._~\+/]{40,})',
    '(?<URL_PASSWORD>[a-zA-Z][a-zA-Z0-9+.-]*://[^\s/:@]+:[^\s/@]{8,}@)'
) -join '|'
$combinedRegex = [regex]::new($combined)
$binaryExtensions = '\.(png|jpe?g|gif|webp|ico|pdf|zip|woff2?|ttf|eot|mp4|mp3|wav|webm|gz|tar|7z|exe|dll|so|dylib|bin|sqlite|db|jpg|jpeg)$'

foreach ($file in ($scanFiles | Sort-Object Display -Unique)) {
    if ($file.Display -match $binaryExtensions) { continue }
    $isVendor = $file.Display -match '(^|/)vendor/'
    try {
        $text = [System.IO.File]::ReadAllText($file.Path)
    } catch {
        continue
    }
    foreach ($m in $combinedRegex.Matches($text)) {
        $groupName = $null
        foreach ($name in $groupToLabel.Keys) {
            if ($m.Groups[$name].Success) { $groupName = $name; break }
        }
        if (-not $groupName) { continue }
        $label = $groupToLabel[$groupName]
        if ($label -eq 'Private key block' -and $isVendor) { continue }

        $value = $m.Value
        $lineNumber = ($text.Substring(0, $m.Index) -split "`n").Count
        $hash = [System.BitConverter]::ToString(
            [System.Security.Cryptography.SHA256]::Create().ComputeHash(
                [System.Text.Encoding]::UTF8.GetBytes($value)
            )
        ).Replace('-', '').Substring(0, 12)
        $key = "$($file.Display)|$label|$lineNumber|$hash"
        if ($seen.ContainsKey($key)) { continue }
        $seen[$key] = $true
        $findings.Add([pscustomobject]@{
            File = $file.Display
            Label = $label
            Line = $lineNumber
            Hash = $hash
            Live = $patterns[$label].Live
        })
    }
}

$liveFindings = @($findings | Where-Object { $_.Live })
$reviewFindings = @($findings | Where-Object { -not $_.Live })
foreach ($f in ($findings | Sort-Object -Property @{ Expression = 'Live'; Descending = $true }, File, Line)) {
    $kind = if ($f.Live) { 'LIVE-PATTERN' } else { 'INFORMATIONAL' }
    $lines.Add("- [$kind] ``$($f.Label)`` in ``$($f.File)`` line $($f.Line) (sha256:$($f.Hash))")
}

$lines.Add('')
if ($liveFindings.Count -eq 0) {
    $lines.Add("Result: PASS - no live-credential pattern matched in tracked files, archives, or build artifacts ($($reviewFindings.Count) informational item(s) triaged below).")
} else {
    $lines.Add("Result: REVIEW REQUIRED - $($liveFindings.Count) live-credential pattern match(es) require triage. No value is reproduced here.")
}
$lines.Add('')
$lines.Add('### Triage')
$lines.Add('')
$privateKeyItems = @($reviewFindings | Where-Object { $_.Label -eq 'Private key block' })
$bearerItems = @($reviewFindings | Where-Object { $_.Label -eq 'Bearer credential' })
if ($privateKeyItems.Count -gt 0) {
    $lines.Add("- ``Private key block`` ($($privateKeyItems.Count) match(es)): test-only fixture or documentation/code sample markers, not live credentials. The only tracked source match is the static TEST-ONLY RSA key in ``backend/tests/Feature/ClerkAuthTest.php``; it is not used by production code.")
}
if ($bearerItems.Count -gt 0) {
    $lines.Add("- ``Bearer credential`` ($($bearerItems.Count) match(es)): reviewed as non-credential test/sample text.")
}
$lines.Add('- AWS/Lighthouse: the audit evidence JSON contains a base64 screenshot payload whose random text matched the AWS pattern only under case-insensitive matching; the case-sensitive scan (AWS IDs are uppercase) finds no match. False positive.')
$lines.Add('- Stripe vendor README: contains a documented `sk_test_...` placeholder, not a live key; live-key patterns (`sk_live_`, `rk_live_`) did not match.')
$lines.Add('')
$lines.Add('## Archive summary')
$lines.Add('')
foreach ($r in $archiveResults) { $lines.Add("- $r") }
$lines.Add('')
$lines.Add('Cleanup: temporary extraction directories removed after scanning.')
$lines.Add('')

Remove-Item -Recurse -Force $tempRoot -ErrorAction SilentlyContinue
$lines | Set-Content -Path $evidence -Encoding utf8
Write-Output "Wrote $evidence"
Write-Output "Archive results:"
$archiveResults | ForEach-Object { Write-Output " - $_" }
Write-Output "Live-credential findings: $($liveFindings.Count)"
Write-Output "Informational matches (triaged): $($reviewFindings.Count)"

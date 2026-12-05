<#
.SYNOPSIS
    Builds a ready-to-upload release (ZIP) for shared hosting / FTP: production dependencies,
    published assets, no tests, no secrets, no local database.

.DESCRIPTION
    Nothing is deployed by this script. It never touches your working copy: it copies the
    project to a temporary folder, installs `--no-dev` there and zips the result.

    Upload the ZIP's content next to the existing install (keep the server's .env and
    storage/), then on the server run, in this order:
        php artisan migrate --force
        php artisan optimize
        php artisan xiahdeh:modules       # must print only "loaded"

    The ZIP is also SIGNED with your private key (made once by `php bin\release-keys.php`, kept outside the
    project): the installed sites verify it with the public key (config/release-public-key.pem) and install
    nothing that does not verify. Without the key the ZIP is still built (for a manual upload) but it is unsigned.

    Besides the ZIP, dist\ receives xiahdeh-<id>.zip.sig (the signature). Copy both files into storage/app/updates/incoming
    on the server by FTP, then use Administration > System (Check now, Install).

    With -Publish the signed ZIP and its signature are also published as a GitHub Release of the repository (see
    bin\github-release.ps1): the installed sites find it by themselves (Administration > System > "Check for an update") and
    install it with one click. Nothing else is needed on the server: no FTP.

.PARAMETER Publish
    After building and signing, publish the release on GitHub (asks for a confirmation first). The current commit must be pushed.

.PARAMETER Repo
    "owner/name" of the GitHub repository (default: XIAHDEH_UPDATE_REPO, else the origin remote).

.PARAMETER Yes
    With -Publish: do not ask for the confirmation.

.PARAMETER DryRun
    With -Publish: do everything except the upload, and say what would be published.

.PARAMETER Out
    Folder that receives the ZIP (default: .\dist).

.PARAMETER Type
    What the release is: patch (security and bug fixes: may be installed automatically at night), minor, or major.

.EXAMPLE
    .\bin\release.ps1
    .\bin\release.ps1 -Type patch
    $env:XIAHDEH_PHP = "C:\path\to\php.exe"; $env:XIAHDEH_COMPOSER = "C:\path\to\composer.phar"; .\bin\release.ps1
#>
[CmdletBinding()]
param(
    [string] $Out = (Join-Path (Split-Path $PSScriptRoot -Parent) 'dist'),
    [ValidateSet('patch', 'minor', 'major')] [string] $Type = 'minor',
    [switch] $Publish,
    [string] $Repo = '',
    [switch] $Yes,
    [switch] $DryRun
)

$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$php = if ($env:XIAHDEH_PHP) { $env:XIAHDEH_PHP } else { 'php' }
$composer = if ($env:XIAHDEH_COMPOSER) { $env:XIAHDEH_COMPOSER } else { 'composer' }
$now = Get-Date
$stamp = $now.ToString('yyyyMMdd-HHmm')   # only names the temporary folder
# The release id IS the version of the application: the one in site\VERSION, the same as api\package.json (change it for both
# with bin\version.ps1 at the root of the repository). It reads like a date (2026.11.23, then 2026.11.23.2) and only ever grows.
$id = ([IO.File]::ReadAllText((Join-Path $root 'VERSION'))).Trim()
if ($id -notmatch '^\d{4}\.\d{2}\.\d{2}(\.\d+)?$') { throw "site\VERSION does not hold a version like 2026.11.23 (found: ${id})." }
$enginePackage = Join-Path (Split-Path $root -Parent) 'api\package.json'
if (Test-Path $enginePackage) {
    $engineVersion = (Get-Content $enginePackage -Raw | ConvertFrom-Json).version
    if ($engineVersion -ne $id) { throw "The engine is at $engineVersion and the site at ${id}: set both with bin\version.ps1 before building a release." }
}
$token = $null
if ($Publish) {
    . (Join-Path $PSScriptRoot 'github-release.ps1')
    $Repo = Get-ReleaseRepo -Repo $Repo
    $token = Get-GitHubToken
    if ((Get-PublishedReleaseIds -Token $token -Repo $Repo) -contains $id) { throw "Release ${id} is already published: raise the version (bin\version.ps1) and build again." }
}
$stage = Join-Path ([IO.Path]::GetTempPath()) "xiahdeh-release-$stamp"
if (-not (Test-Path (Join-Path $root 'config\release-public-key.pem'))) {
    Write-Warning 'config\release-public-key.pem is missing: installed sites could not verify any package. Run: php bin\release-keys.php'
}

function Invoke-Composer {
    param([string[]] $Arguments)
    # Composer talks on stderr; Windows PowerShell 5.1 would take every line for an error under 'Stop'. Only the exit code counts.
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        if ($composer -like '*.phar') { & $php $composer @Arguments 2>&1 | ForEach-Object { "$_" } | Write-Host } else { & $composer @Arguments 2>&1 | ForEach-Object { "$_" } | Write-Host }
        $code = $LASTEXITCODE
    }
    finally { $ErrorActionPreference = $previous }
    if ($code -ne 0) { throw "composer $($Arguments -join ' ') failed" }
}

Write-Host "1/5 Copying the project to $stage"
New-Item -ItemType Directory -Force $stage | Out-Null
# Not shipped: dependencies (reinstalled below without dev packages), VCS, secrets, local data, tests, docs, CI, Docker.
# storage: the server keeps its own (photos, logs, update files); the empty skeleton is recreated in step 4.
# BACKUP: a private folder (access details, copies) that must never leave this computer.
$excludeDirs = @('vendor', 'node_modules', '.git', '.github', '.claude', 'dist', 'tests', 'Tests', 'docs', 'docker', 'bin', 'mobile', 'storage', 'BACKUP', 'Backup', 'backup')
$excludeFiles = @('.env', '*.sqlite', '*.log', 'Dockerfile', 'compose.yaml', '.dockerignore', 'phpstan.neon', 'pint.json', 'phpunit.xml', 'CLAUDE.md', '.phpunit.result.cache', '.editorconfig', '.gitattributes')
robocopy $root $stage /E /NFL /NDL /NJH /NJS /NP /XD @excludeDirs /XF @excludeFiles | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# Composer's post-install step boots Laravel, which needs these folders to exist (storage itself is not copied).
foreach ($dir in 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache') {
    New-Item -ItemType Directory -Force (Join-Path $stage $dir) | Out-Null
}

Write-Host '2/5 Installing production dependencies'
Push-Location $stage
try {
    Invoke-Composer @('install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress', '--prefer-dist')

    # Known vulnerabilities of the exact versions shipped, written next to the code: the Administration > System page
    # shows them without needing Composer on the server. A failure here never blocks the release (audit = null).
    Write-Host '2b/5 Checking known vulnerabilities (composer audit)'
    $audit = $null
    try {
        $ErrorActionPreference = 'Continue'
        $raw = if ($composer -like '*.phar') { & $php $composer audit --locked --no-dev --format=json --no-interaction 2>$null } else { & $composer audit --locked --no-dev --format=json --no-interaction 2>$null }
        $ErrorActionPreference = 'Stop'
        $data = ($raw -join "`n") | ConvertFrom-Json
        $found = @()
        # "advisories" is an object keyed by package when something was found, an empty array otherwise.
        if ($data.advisories -is [System.Management.Automation.PSCustomObject]) {
            foreach ($package in $data.advisories.PSObject.Properties) {
                foreach ($advisory in @($package.Value)) { $found += [pscustomobject]@{ package = [string] $advisory.packageName; title = [string] $advisory.title; link = [string] $advisory.link } }
            }
        }
        $audit = [pscustomobject]@{ count = $found.Count; advisories = $found }
        if ($found.Count -gt 0) { Write-Warning "$($found.Count) known vulnerabilities in the shipped packages (see Administration > System)." }
    }
    catch { Write-Warning 'composer audit could not be run: this release carries no audit result.' }
    $release = [ordered]@{ id = $id; type = $Type; built_at = $now.ToString('o'); audit = $audit }
    [IO.File]::WriteAllText((Join-Path $stage 'release.json'), ($release | ConvertTo-Json -Depth 6), (New-Object Text.UTF8Encoding($false)))

    Write-Host '3/5 Publishing module and admin assets'
    $env:APP_KEY = 'base64:' + [Convert]::ToBase64String((1..32 | ForEach-Object { Get-Random -Maximum 256 }) -as [byte[]])
    $env:DB_CONNECTION = 'sqlite'; $env:DB_DATABASE = ':memory:'; $env:XIAHDEH_CSP = 'false'
    $ErrorActionPreference = 'Continue'
    & $php artisan xiahdeh:assets 2>&1 | Out-Null
    $ErrorActionPreference = 'Stop'
    if ($LASTEXITCODE -ne 0) { throw 'xiahdeh:assets failed' }

    Write-Host '4/5 Preparing writable folders'
    foreach ($dir in 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache') {
        New-Item -ItemType Directory -Force (Join-Path $stage $dir) | Out-Null
        New-Item -ItemType File -Force (Join-Path $stage "$dir/.gitignore") | Out-Null
    }
    Remove-Item (Join-Path $stage 'bootstrap/cache/*.php') -Force -ErrorAction SilentlyContinue
}
finally {
    Pop-Location
    Remove-Item Env:APP_KEY, Env:DB_CONNECTION, Env:DB_DATABASE, Env:XIAHDEH_CSP -ErrorAction SilentlyContinue
}

Write-Host '5/5 Creating the ZIP'
New-Item -ItemType Directory -Force $Out | Out-Null
$zip = Join-Path $Out "xiahdeh-$id.zip"   # this exact name is what the installed sites look for
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
# Entries are written one by one with "/" separators: Windows PowerShell's built-in zipping uses "\",
# which Linux servers read as part of the file name.
if (Test-Path $zip) { Remove-Item $zip -Force }
$archive = [IO.Compression.ZipFile]::Open($zip, [IO.Compression.ZipArchiveMode]::Create)
try {
    $prefixLength = $stage.TrimEnd('\').Length + 1
    Get-ChildItem $stage -Recurse -File -Force | ForEach-Object {
        $entryName = $_.FullName.Substring($prefixLength).Replace('\', '/')
        [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $_.FullName, $entryName, [IO.Compression.CompressionLevel]::Optimal)
    }
}
finally {
    $archive.Dispose()
}
Remove-Item $stage -Recurse -Force

# Signature: the id, the type and the exact bytes of the ZIP are signed with the private key (never in the project).
$signed = $false
$keyFile = if ($env:XIAHDEH_SIGNING_KEY) { $env:XIAHDEH_SIGNING_KEY } else { Join-Path $env:USERPROFILE '.xiahdeh\release-signing-key.pem' }
if (Test-Path $keyFile) {
    & $php (Join-Path $PSScriptRoot 'release-sign.php') $zip $id $Type $keyFile
    if ($LASTEXITCODE -ne 0) { throw 'Signing failed.' }
    $signed = $true
}
else {
    Write-Warning "No signing key ($keyFile): the ZIP is UNSIGNED. Sites will not install it by themselves. Make one with: php bin\release-keys.php"
}

$size = [math]::Round((Get-Item $zip).Length / 1MB, 1)
Write-Host "Done: $zip ($size MB) - release $id ($Type), $(if ($signed) { 'signed' } else { 'UNSIGNED' })" -ForegroundColor Green

# The engine (api\) travels with the same release: a signed archive of its sources, which the host of the server rebuilds into
# a Docker image (server\engine-update.sh). Same id, same type, same key: the site and the engine always move together.
$engineExtra = @()
$engineDir = Join-Path (Split-Path $root -Parent) 'api'
if (Test-Path (Join-Path $engineDir 'package.json')) {
    $engineTgz = Join-Path $Out "xiahdeh-engine-$id.tgz"
    if (Test-Path $engineTgz) { Remove-Item $engineTgz -Force }
    & tar -czf $engineTgz --exclude=node_modules --exclude=data --exclude=.env --exclude='.env.*' --exclude=test --exclude=docs -C $engineDir .
    if ($LASTEXITCODE -ne 0) { throw 'tar failed while packing the engine.' }
    if ($signed) {
        & $php (Join-Path $PSScriptRoot 'release-sign.php') $engineTgz $id $Type $keyFile
        if ($LASTEXITCODE -ne 0) { throw 'Signing the engine package failed.' }
        $engineExtra = @($engineTgz, "$engineTgz.sig")
    }
    Write-Host "Engine: $engineTgz ($([math]::Round((Get-Item $engineTgz).Length / 1MB, 1)) MB), $(if ($signed) { 'signed' } else { 'UNSIGNED' })" -ForegroundColor Green
}

if ($Publish) {
    if (-not $signed) { throw 'Refusing to publish an UNSIGNED release: the sites would never install it. Make the signing key first (php bin\release-keys.php).' }
    $git = if (Get-Command git -ErrorAction SilentlyContinue) { 'git' } else { 'C:\Program Files\Git\cmd\git.exe' }
    $sha = ((& $git -C $root rev-parse HEAD) -join '').Trim()
    if ($sha -notmatch '^[0-9a-f]{40}$') { throw 'Cannot read the current git commit.' }
    if (-not ((& $git -C $root branch -r --contains $sha) -join '').Trim()) { throw 'The current commit is not on GitHub yet: run git push first, then publish.' }
    if ((& $git -C $root status --porcelain) -join '') { Write-Warning 'There are uncommitted changes: they ARE in this release but not in the commit it is tagged with. Commit them first if that is not intended.' }

    $notes = "Release $id ($Type), built from commit $($sha.Substring(0, 7))."
    Write-Host "Ready to publish release $id ($Type) to https://github.com/$Repo" -ForegroundColor Cyan
    if ($DryRun) {
        Write-Host 'Dry run: nothing was uploaded.' -ForegroundColor Yellow
    }
    else {
        if (-not $Yes) {
            $answer = Read-Host 'Publish it so the site can install it? (o/n)'
            if ($answer -notmatch '^(o|y)') { Write-Host 'Not published. The files stay in dist\.'; return }
        }
        Publish-GitHubRelease -Token $token -Repo $Repo -Id $id -Type $Type -Zip $zip -Sha $sha -Notes $notes -Extra $engineExtra
        Write-Host "Published: https://github.com/$Repo/releases/tag/v$id" -ForegroundColor Green
        Write-Host 'On the site: Administration > System > "Check for an update", then Install. The server then installs the engine of the same release by itself (a few minutes).'
    }
}
else {
    Write-Host 'Install: publish it with  .\bin\release.ps1 -Publish  (or drop the ZIP and its .sig in storage/app/updates/incoming on the server by FTP, and the engine package xiahdeh-engine-<id>.tgz + .sig in /opt/apps/xiahdeh/updates/incoming), then Administration > System > Check for an update > Install.'
}
Write-Host 'First install on a new server (no update system yet): unzip over the site, then  php artisan migrate --force ; php artisan optimize ; php artisan xiahdeh:modules'

<#
.SYNOPSIS
  Sets the ONE version of the application: the engine (api/) and the site (site/) always carry the same one.
.EXAMPLE
  .\bin\version.ps1                 # shows both
  .\bin\version.ps1 2026.12.04.1    # sets both (format YYYY.MM.DD or YYYY.MM.DD.n)
#>
param([string]$Version)

$root = Split-Path -Parent $PSScriptRoot
$pattern = '^\d{4}\.\d{2}\.\d{2}(\.\d{1,6})?$'
$utf8 = New-Object Text.UTF8Encoding($false)

$package = Join-Path $root 'api\package.json'
$lock = Join-Path $root 'api\package-lock.json'
$site = Join-Path $root 'site\VERSION'

if (-not $Version) {
    $engine = ([regex]::Match([IO.File]::ReadAllText($package), '"version":\s*"([^"]+)"')).Groups[1].Value
    Write-Host "engine (api/package.json): $engine"
    Write-Host "site   (site/VERSION)    : $((Get-Content $site -Raw).Trim())"
    return
}
if ($Version -notmatch $pattern) { throw "Version '$Version' does not look like YYYY.MM.DD[.n]" }

function Swap([string]$file, [string]$regex, [string]$replacement, [int]$count = 1) {
    $text = [IO.File]::ReadAllText($file)
    $re = New-Object Text.RegularExpressions.Regex($regex)
    if (-not $re.IsMatch($text)) { throw "Nothing to replace in $file" }
    [IO.File]::WriteAllText($file, $re.Replace($text, $replacement, $count), $utf8)
}

Swap $package '"version":\s*"[^"]+"' ('"version": "' + $Version + '"')
# package-lock.json carries the version of the project twice (top level, then packages[""]).
Swap $lock '"version":\s*"[^"]+"' ('"version": "' + $Version + '"') 2
[IO.File]::WriteAllText($site, $Version + "`n", $utf8)
Write-Host "Version set to $Version (api/package.json, api/package-lock.json, site/VERSION). Add the CHANGELOG.md entry."

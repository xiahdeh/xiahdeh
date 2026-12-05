<#
.SYNOPSIS
    Helpers to publish a signed release as a GitHub Release (dot-sourced by release.ps1 -Publish). Nothing runs here by itself.

.DESCRIPTION
    No GitHub CLI needed: the REST API is called with the token Git already remembers for github.com (`git credential fill`),
    or with $env:XIAHDEH_GITHUB_TOKEN when set. The token is kept in memory only: never printed, never written to disk.

    A release is created as a DRAFT, its two files (xiahdeh-<id>.zip and xiahdeh-<id>.zip.sig) are uploaded, and only then is
    it published: the installed sites ignore drafts, so a half-uploaded release is never seen. What is uploaded is already
    SIGNED with the private key kept on this computer; the sites verify it with the public key and install nothing else.
#>

$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

function Get-GitHubToken {
    if ($env:XIAHDEH_GITHUB_TOKEN) { return $env:XIAHDEH_GITHUB_TOKEN }
    $git = if (Get-Command git -ErrorAction SilentlyContinue) { 'git' } elseif (Test-Path 'C:\Program Files\Git\cmd\git.exe') { 'C:\Program Files\Git\cmd\git.exe' } else { $null }
    if (-not $git) { throw 'Git was not found. Install Git, or set XIAHDEH_GITHUB_TOKEN (a token allowed to write the releases of the repository).' }
    $env:GIT_TERMINAL_PROMPT = '0'
    # The request (host only, no secret) goes through a file with plain line feeds: Windows PowerShell pipes lines with CRLF, which git refuses.
    $request = Join-Path ([IO.Path]::GetTempPath()) ('xiahdeh-credential-' + [guid]::NewGuid().ToString('N') + '.txt')
    [IO.File]::WriteAllText($request, "protocol=https`nhost=github.com`n`n", (New-Object Text.UTF8Encoding($false)))
    try { $answer = & cmd.exe /c "`"$git`" credential fill < `"$request`" 2>nul" }
    finally { Remove-Item $request -Force -ErrorAction SilentlyContinue }
    foreach ($line in @($answer)) {
        if ($line -like 'password=*') { return $line.Substring(9) }
    }
    throw 'No GitHub login is remembered by Git on this computer. Push once (git push) and sign in, or set XIAHDEH_GITHUB_TOKEN.'
}

# "owner/name" of the repository: -Repo, XIAHDEH_UPDATE_REPO, or the origin remote.
function Get-ReleaseRepo {
    param([string] $Repo)
    if ($Repo) { $candidate = $Repo }
    elseif ($env:XIAHDEH_UPDATE_REPO) { $candidate = $env:XIAHDEH_UPDATE_REPO }
    else {
        $git = if (Get-Command git -ErrorAction SilentlyContinue) { 'git' } else { 'C:\Program Files\Git\cmd\git.exe' }
        $url = (& $git -C $PSScriptRoot remote get-url origin) -join ''
        if ($url -match 'github\.com[:/]([^/]+/[^/]+?)(?:\.git)?$') { $candidate = $Matches[1] } else { $candidate = '' }
    }
    if ($candidate -notmatch '^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$') { throw "Cannot tell which GitHub repository to publish to (got '$candidate'). Use -Repo owner/name." }
    return $candidate
}

function Invoke-GitHubApi {
    param([string] $Token, [string] $Method, [string] $Url, $Body = $null, [string] $InFile = $null, [string] $ContentType = 'application/json')
    $headers = @{ Authorization = "Bearer $Token"; Accept = 'application/vnd.github+json'; 'X-GitHub-Api-Version' = '2022-11-28'; 'User-Agent' = 'xiahdeh-release-script' }
    $arguments = @{ Method = $Method; Uri = $Url; Headers = $headers; ContentType = $ContentType }
    if ($InFile) { $arguments.InFile = $InFile }
    elseif ($null -ne $Body) { $arguments.Body = ($Body | ConvertTo-Json -Depth 6) }
    try { return Invoke-RestMethod @arguments }
    catch {
        $status = if ($_.Exception.Response) { [int] $_.Exception.Response.StatusCode } else { 0 }
        throw "GitHub answered $status for $Method $($Url -replace '\?.*', ''): $($_.Exception.Message)"
    }
}

# The ids (2026.11.29, 2026.11.29.2...) of the releases already published, so a new one always gets a bigger id.
function Get-PublishedReleaseIds {
    param([string] $Token, [string] $Repo)
    $ids = @()
    foreach ($page in 1..3) {
        $list = Invoke-GitHubApi -Token $Token -Method Get -Url "https://api.github.com/repos/$Repo/releases?per_page=100&page=$page"
        foreach ($release in @($list)) { if ($release.tag_name -match '^v(\d{4}\.\d{2}\.\d{2}(?:\.\d{1,6})?)$') { $ids += $Matches[1] } }
        if (@($list).Count -lt 100) { break }
    }
    return $ids
}

# Creates the draft, uploads the package and its signature, publishes. $Sha = the commit the release is built from (must be pushed).
function Publish-GitHubRelease {
    param([string] $Token, [string] $Repo, [string] $Id, [string] $Type, [string] $Zip, [string] $Sha, [string] $Notes, [string[]] $Extra = @())
    $api = "https://api.github.com/repos/$Repo"
    $draft = Invoke-GitHubApi -Token $Token -Method Post -Url "$api/releases" -Body @{ tag_name = "v$Id"; target_commitish = $Sha; name = "Release $Id"; body = $Notes; draft = $true; prerelease = $false }
    $uploadBase = ($draft.upload_url -replace '\{.*$', '')
    try {
        # The site package and its signature, then any other signed package of the same release (the engine's: xiahdeh-engine-<id>.tgz + .sig).
        foreach ($file in (@($Zip, "$Zip.sig") + $Extra)) {
            $name = [IO.Path]::GetFileName($file)
            Write-Host "  uploading $name ($([math]::Round((Get-Item $file).Length / 1MB, 1)) MB)"
            [void](Invoke-GitHubApi -Token $Token -Method Post -Url ($uploadBase + '?name=' + [uri]::EscapeDataString($name)) -InFile $file -ContentType 'application/octet-stream')
        }
        [void](Invoke-GitHubApi -Token $Token -Method Patch -Url "$api/releases/$($draft.id)" -Body @{ draft = $false })
    }
    catch {
        # Never leave a half-built draft behind.
        try { [void](Invoke-GitHubApi -Token $Token -Method Delete -Url "$api/releases/$($draft.id)") } catch { }
        throw
    }
}

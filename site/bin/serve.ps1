<#
.SYNOPSIS
  Local dev server with OPcache and a realpath cache enabled.

.DESCRIPTION
  A bare `php -S` (and the portable PHP's php.ini) runs without OPcache: Laravel then re-reads and re-compiles
  ~1000 PHP files on every request, which takes 2 to 5 seconds on a synced drive. With OPcache the same page
  answers in ~0.2 s. Edits to PHP files are still picked up (checked every second).

  Usage:  .\bin\serve.ps1            (port 8000)
          .\bin\serve.ps1 -Port 8080
  Set XIAHDEH_PHP to a php.exe path if `php` is not on the PATH.
  For the push module's key generation, set OPENSSL_CONF before running (see CLAUDE.md).
#>
param([int]$Port = 8000)

$php = if ($env:XIAHDEH_PHP) { $env:XIAHDEH_PHP } else { 'php' }
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

& $php `
    -d zend_extension=opcache `
    -d opcache.enable=1 -d opcache.enable_cli=1 `
    -d opcache.memory_consumption=256 -d opcache.max_accelerated_files=20000 `
    -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=1 `
    -d realpath_cache_size=4096K -d realpath_cache_ttl=600 `
    -S "127.0.0.1:$Port" -t public

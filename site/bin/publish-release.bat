@echo off
rem Builds, signs and publishes a release on GitHub (then: Administration > System > Check for an update > Install).
rem Double-click it. Uses the portable PHP and Composer of this computer unless XIAHDEH_PHP / XIAHDEH_COMPOSER are set.
setlocal
if "%XIAHDEH_PHP%"=="" set "XIAHDEH_PHP=C:\Users\%USERNAME%\kDrive\COWORK\php-8.4\php.exe"
if "%XIAHDEH_COMPOSER%"=="" set "XIAHDEH_COMPOSER=C:\Users\%USERNAME%\kDrive\COWORK\composer\composer.phar"
if "%OPENSSL_CONF%"=="" set "OPENSSL_CONF=C:\Users\%USERNAME%\kDrive\COWORK\php-8.4\extras\ssl\openssl.cnf"
if "%CURL_CA_BUNDLE%"=="" set "CURL_CA_BUNDLE=C:\Users\%USERNAME%\kDrive\COWORK\php-8.4\extras\ssl\cacert.pem"

echo.
echo What kind of release?
echo   1 = patch  (security fix, bug fix: may be installed by itself at night)
echo   2 = minor  (new features)
echo   3 = major
set /p KIND="Your choice [1/2/3]: "
set "TYPE=minor"
if "%KIND%"=="1" set "TYPE=patch"
if "%KIND%"=="3" set "TYPE=major"

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0release.ps1" -Publish -Type %TYPE%
echo.
pause

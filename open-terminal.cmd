@echo off
:: ===========================================================================
::  RSTW 2026 — Project Terminal
::  Opens a command prompt pre-configured with PHP 8.4, Composer, Node & ng.
:: ===========================================================================
setlocal

set "PHP_DIR="
if exist "%~dp0..\php84\php.exe" set "PHP_DIR=%~dp0..\php84"
if not defined PHP_DIR (
    for /d %%D in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4*") do (
        if exist "%%D\php.exe" set "PHP_DIR=%%D"
    )
)
if not defined PHP_DIR if exist "C:\php\php.exe" set "PHP_DIR=C:\php"

set "NODE_DIR="
if exist "%~dp0..\node\node.exe" set "NODE_DIR=%~dp0..\node"
if not defined NODE_DIR if exist "C:\Program Files\nodejs\node.exe" set "NODE_DIR=C:\Program Files\nodejs"

set "NPM_GLOBAL=%APPDATA%\npm"
set "NG_LOCAL=%~dp0des-web\node_modules\.bin"

if defined PHP_DIR (
    if defined NODE_DIR (
        set "PATH=%PHP_DIR%;%NG_LOCAL%;%NPM_GLOBAL%;%NODE_DIR%;%PATH%"
    ) else (
        set "PATH=%PHP_DIR%;%NG_LOCAL%;%NPM_GLOBAL%;%PATH%"
    )
) else (
    if defined NODE_DIR (
        set "PATH=%NG_LOCAL%;%NPM_GLOBAL%;%NODE_DIR%;%PATH%"
    ) else (
        set "PATH=%NG_LOCAL%;%NPM_GLOBAL%;%PATH%"
    )
)

set "APP_PACKAGES_CACHE=storage/framework/cache/packages.php"
set "APP_SERVICES_CACHE=storage/framework/cache/services.php"
set "APP_CONFIG_CACHE=storage/framework/cache/config.php"
set "APP_ROUTES_CACHE=storage/framework/cache/routes-v7.php"
set "APP_EVENTS_CACHE=storage/framework/cache/events.php"

cd /d "%~dp0"
echo.
echo ======================================================
echo   RSTW 2026 Developer Terminal
echo ======================================================
echo   PHP      : 
php -v | findstr "PHP 8"
echo   Node     : 
node -v
echo   Location : %CD%
echo ======================================================
echo.

cmd /k


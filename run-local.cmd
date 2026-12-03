@echo off
:: ===========================================================================
::  RSTW 2026 — One-click run
::  Starts Laravel backend and Angular frontend servers.
:: ===========================================================================
setlocal

:: ── 1. Locate PHP 8.4+ ─────────────────────────────────────────────────────
set "PHP_DIR="
if exist "%~dp0..\php84\php.exe" (
    set "PHP_DIR=%~dp0..\php84"
)
if not defined PHP_DIR (
    for /d %%D in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4*") do (
        if exist "%%D\php.exe" set "PHP_DIR=%%D"
    )
)
if not defined PHP_DIR (
    if exist "C:\php\php.exe" set "PHP_DIR=C:\php"
)

:: ── 2. Locate Node.js & npm / ng ───────────────────────────────────────────
set "NODE_DIR="
if exist "%~dp0..\node\node.exe" (
    set "NODE_DIR=%~dp0..\node"
)
if not defined NODE_DIR (
    if exist "C:\Program Files\nodejs\node.exe" (
        set "NODE_DIR=C:\Program Files\nodejs"
    )
)
set "NPM_GLOBAL=%APPDATA%\npm"
set "NG_LOCAL=%~dp0des-web\node_modules\.bin"

:: ── 3. Put PHP 8.4 and Node/npm at the VERY FRONT of PATH to override XAMPP ─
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

:: Cache redirects to avoid antivirus/permission locks on bootstrap/cache
set "APP_PACKAGES_CACHE=storage/framework/cache/packages.php"
set "APP_SERVICES_CACHE=storage/framework/cache/services.php"
set "APP_CONFIG_CACHE=storage/framework/cache/config.php"
set "APP_ROUTES_CACHE=storage/framework/cache/routes-v7.php"
set "APP_EVENTS_CACHE=storage/framework/cache/events.php"

:: ── 4. Pre-flight checks ───────────────────────────────────────────────────
php -v >nul 2>&1
if %ERRORLEVEL% NEQ 0 (
    echo.
    echo  [ERROR] PHP is not found.
    echo  Please run setup-local.cmd first.
    echo.
    pause
    exit /b 1
)

node -v >nul 2>&1
if %ERRORLEVEL% NEQ 0 (
    echo.
    echo  [ERROR] Node.js is not found.
    echo  Please run setup-local.cmd first.
    echo.
    pause
    exit /b 1
)

if not exist "%~dp0des-api\vendor\autoload.php" (
    echo.
    echo  [ERROR] Backend dependencies are not installed.
    echo  Please run setup-local.cmd first.
    echo.
    pause
    exit /b 1
)

if not exist "%~dp0des-web\node_modules" (
    echo.
    echo  [ERROR] Frontend dependencies are not installed.
    echo  Please run setup-local.cmd first.
    echo.
    pause
    exit /b 1
)

:: ── 5. Start Servers ───────────────────────────────────────────────────────
echo.
echo  ======================================================
echo    RSTW 2026 - Starting Servers
echo  ======================================================
echo.
echo  Starting Backend (Laravel) on http://0.0.0.0:8000 ...
start "RSTW Backend (Laravel)" /D "%~dp0des-api" cmd /k "title RSTW Backend [Laravel] & color 0A & echo. & echo ====================================================== & echo  Laravel Backend: http://0.0.0.0:8000 & echo ====================================================== & echo. & php artisan serve --host=0.0.0.0 --port=8000"

echo  Starting Frontend (Angular) on https://0.0.0.0:4200 ...
start "RSTW Frontend (Angular)" /D "%~dp0des-web" cmd /k "title RSTW Frontend [Angular] & color 0B & echo. & echo ====================================================== & echo  Angular Frontend: https://0.0.0.0:4200 & echo ====================================================== & echo. & ng serve --host 0.0.0.0 --ssl --proxy-config proxy.conf.json"

:: ── 6. Open browser ────────────────────────────────────────────────────────
echo.
echo  Waiting for servers to initialize...
ping -n 7 127.0.0.1 >nul
start "" https://localhost:4200/admin/login

echo.
echo  ======================================================
echo    System is running!
echo  ======================================================
echo.
echo    Backend  : http://localhost:8000  (listening on 0.0.0.0)
echo    Frontend : https://localhost:4200 (listening on 0.0.0.0, SSL)
echo    Admin    : https://localhost:4200/admin/login
echo.
echo    Close the two server windows to stop.
echo  ======================================================
echo.
pause

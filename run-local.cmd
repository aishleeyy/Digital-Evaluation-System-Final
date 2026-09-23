@echo off
start "RSTW Backend" /D "%~dp0des-api" cmd /k php artisan serve --host=127.0.0.1 --port=8000
start "RSTW Frontend" /D "%~dp0des-web" cmd /k npm start -- --host 127.0.0.1 --port 4200
echo Open http://127.0.0.1:4200 after both servers finish starting.

@echo off
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0deploy\setup-local.ps1" %*
pause

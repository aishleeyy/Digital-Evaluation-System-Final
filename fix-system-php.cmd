@echo off
:: ===========================================================================
::  Fix System PHP (Run as Administrator)
::  Sets PHP 8.4 as the default system-wide PHP and removes old XAMPP PHP 7.4.
:: ===========================================================================
echo Requesting administrator privileges...
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "Start-Process powershell -Verb RunAs -ArgumentList '-NoProfile -ExecutionPolicy Bypass -Command \"$php84 = ''C:\RSTW 2026\php84''; $mPath = [Environment]::GetEnvironmentVariable(''Path'', ''Machine''); $clean = ($mPath -split '';'' | Where-Object { $_ -ne ''C:\xampp\php'' -and $_ -ne '''' -and $_ -ne $php84 }) -join '';''; [Environment]::SetEnvironmentVariable(''Path'', \"$php84;$clean\", ''Machine''); Write-Host ''PHP 8.4 is now the system-wide default!'' -ForegroundColor Green; pause\"'"


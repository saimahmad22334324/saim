@echo off
title The Helping Hands - local preview
cd /d "%~dp0"

set "PORT=8080"
set "PHP=%~dp0runtime\php\php.exe"
if not exist "%PHP%" set "PHP=php"

if not exist "%PHP%" (
  echo PHP was not found. Install PHP 8.1+ or put the PHP folder in .\runtime\php
  pause
  exit /b 1
)

echo.
echo   The Helping Hands - Rehabilitation Center
echo   Local preview:  http://127.0.0.1:%PORT%/
echo   Stop server:   press Ctrl + C
echo.

start "" "http://127.0.0.1:%PORT%/"
"%PHP%" -S 127.0.0.1:%PORT% -t public router.php

pause
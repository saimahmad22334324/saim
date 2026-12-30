@echo off
title The Helping Hands - public link (Cloudflare tunnel)
cd /d "%~dp0"

set "PORT=8080"
set "PHP=%~dp0runtime\php\php.exe"
if not exist "%PHP%" set "PHP=php"
set "CF=%~dp0runtime\cloudflared.exe"

if not exist "%CF%" (
  echo.
  echo   cloudflared.exe is missing from runtime\
  echo   Download it once from:
  echo   https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe
  echo   and save it as runtime\cloudflared.exe
  echo.
  pause
  exit /b 1
)

echo.
echo   The Helping Hands - sharing the local site on the internet
echo   ----------------------------------------------------------
echo   1. the site starts on http://127.0.0.1:%PORT%  (minimised window "HH site")
echo   2. cloudflared prints a public https://....trycloudflare.com link below
echo   3. keep this window open; Ctrl+C stops the public link
echo      (and close the "HH site" window to stop the local server)
echo.

start "HH site" /min "%PHP%" -S 127.0.0.1:%PORT% -t public router.php
timeout /t 3 >nul

"%CF%" tunnel --url http://127.0.0.1:%PORT% --no-autoupdate

echo.
echo   Tunnel closed. The local site may still be running in the "HH site" window.
pause
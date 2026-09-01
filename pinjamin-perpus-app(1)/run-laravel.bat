@echo off
title PinjamIn Perpus - Laravel Server
cd /d "%~dp0backend-laravel"
echo ===================================================
echo   [LARAVEL SERVER] Running at http://127.0.0.1:8000
echo ===================================================
echo.
call php artisan serve --host=127.0.0.1 --port=8000
pause

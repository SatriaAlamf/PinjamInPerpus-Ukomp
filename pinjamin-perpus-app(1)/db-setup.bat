@echo off
title PinjamIn Perpus - Database Setup
cd /d "%~dp0backend-laravel"
echo ===================================================
echo   [DB SETUP] Running Laravel Migration & Seeder
echo ===================================================
echo.
call php artisan migrate --force
call php artisan db:seed --force
echo.
echo [DB SETUP] Migration and seeding complete.
pause

@echo off
title PinjamIn Perpus - Web Staff (Vite + Server)

echo ===================================================
echo   [WEB STAFF] Building + Starting Dev Server
echo ===================================================
echo.

cd /d "%~dp0web-staff-vite"

echo [1/2] Building Vite app...
call npm run build
if %errorlevel% neq 0 (
    echo.
    echo [ERROR] Build failed!
    pause
    exit /b %errorlevel%
)

echo.
echo [SUCCESS] Build complete.
echo.
echo [2/2] Starting Vite Dev Server (http://localhost:5173)...
echo Press Ctrl+C to stop.
echo.
call npm run dev
pause

@echo off
title PinjamIn Perpus - ADB Reverse

echo ===================================================
echo   [ADB REVERSE] Port Forwarding 8000 -> 8000
echo ===================================================
echo.

:: Add ADB to PATH if needed
set "PATH=%PATH%;C:\Users\SATRIA ALAM FAJAR\AppData\Local\Android\Sdk\platform-tools"

echo Checking connected devices...
adb devices
echo.

echo Running adb reverse tcp:8000 tcp:8000...
adb reverse tcp:8000 tcp:8000

if %errorlevel% neq 0 (
    echo.
    echo [ERROR] adb reverse failed! Make sure device/emulator is connected with USB Debugging on.
) else (
    echo.
    echo [SUCCESS] Port 8000 reversed! Mobile app can now access localhost:8000 backend.
)

echo.
pause

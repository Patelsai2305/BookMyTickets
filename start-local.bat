@echo off
setlocal

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-local.ps1"
if errorlevel 1 (
    echo.
    echo BookMyTicket could not start. Review the message above.
    pause
    exit /b 1
)

endlocal

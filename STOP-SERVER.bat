@echo off
setlocal EnableExtensions
title QUANTUM CAT - Stop local server
chcp 65001 >nul

echo Stopping the QUANTUM CAT local server (ports 8000-8010)...
set FOUND=0
for %%P in (8000 8001 8002 8003 8004 8005 8006 8007 8008 8009 8010) do (
    for /f "tokens=5" %%I in ('netstat -ano ^| findstr /R /C:":%%P .*LISTENING"') do (
        echo   killing PID %%I on port %%P
        taskkill /PID %%I /F >nul 2>nul
        set FOUND=1
    )
)
if "!FOUND!"=="0" (
    echo No running server found on ports 8000-8010.
) else (
    echo Done.
)
pause

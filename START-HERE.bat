@echo off
setlocal EnableExtensions EnableDelayedExpansion
title QUANTUM CAT - Physics Society - Build ^& Start
chcp 65001 >nul

echo ==========================================================
echo   QUANTUM CAT - Physics Society Platform
echo   One-click build ^& start (local Windows)
echo ==========================================================
echo.

cd /d "%~dp0"

rem ------------------------------------------------------------------
rem 1) Find PHP (PATH first, then common install locations)
rem ------------------------------------------------------------------
set "PHP_EXE="
where php >nul 2>nul && set "PHP_EXE=php"

if not defined PHP_EXE (
    for %%D in (
        "C:\php\php.exe"
        "C:\php8\php.exe"
        "C:\xampp\php\php.exe"
        "C:\laragon\bin\php\php-8.4\php.exe"
        "C:\laragon\bin\php\php-8.3\php.exe"
        "C:\laragon\bin\php\php-8.2\php.exe"
        "C:\tools\php\php.exe"
        "%ProgramFiles%\php\php.exe"
        "%LOCALAPPDATA%\Programs\php\php.exe"
    ) do (
        if not defined PHP_EXE if exist %%D set "PHP_EXE=%%~D"
    )
)

if not defined PHP_EXE (
    for /R "C:\laragon\bin\php" %%F in (php.exe) do if not defined PHP_EXE set "PHP_EXE=%%F"
)

if not defined PHP_EXE (
    echo [ERROR] PHP was not found on this computer.
    echo.
    echo Install PHP 8.x once, then run this file again:
    echo   1^) Download "VS x64 Non Thread Safe" ZIP from https://windows.php.net/download/
    echo   2^) Extract it to  C:\php
    echo   3^) Open Start menu ^> "Edit the system environment variables"
    echo      ^> Environment Variables ^> Path ^> New ^> add  C:\php
    echo   4^) Reopen this file.
    echo.
    pause
    exit /b 1
)

echo [1/3] Using PHP: !PHP_EXE!
"!PHP_EXE!" -v | findstr /R "^PHP" 

rem ------------------------------------------------------------------
rem 1b) Hardening: stale machine-wide environment variables must never
rem     override the project .env (a foreign DATABASE_URL breaks the app).
rem ------------------------------------------------------------------
set "DATABASE_URL="
set "UPLOAD_DIR="
set "SECRET_KEY="
set "APP_ENV="
set "QCAT_HANDOUT_DISTRIBUTION_APPROVED="
set "QCAT_PHET_DISTRIBUTION_APPROVED="

rem ------------------------------------------------------------------
rem 2) Build: provision private environment + database + self-check
rem ------------------------------------------------------------------
echo.
echo [2/3] Building and verifying the platform (first run takes a moment)...
"!PHP_EXE!" deploy\local_setup.php
if errorlevel 1 (
    echo.
    echo [ERROR] Self-check failed. Fix the messages above and run again.
    pause
    exit /b 1
)

rem ------------------------------------------------------------------
rem 3) Start the site on the first free port
rem ------------------------------------------------------------------
set PORT=8000
:portloop
netstat -ano | findstr /R /C:":!PORT! .*LISTENING" >nul 2>nul
if not errorlevel 1 (
    set /a PORT+=1
    if !PORT! GTR 8010 (
        echo [ERROR] Ports 8000-8010 are all busy.
        pause
        exit /b 1
    )
    goto portloop
)

echo.
echo [3/3] Starting the site...
echo.
echo   Address : http://localhost:!PORT!
echo   Admin   : see the password file printed by the setup step above
echo             (also saved in %%LOCALAPPDATA%%\PhysicsSociety\admin-password.txt)
echo   Stop    : close this window, or run STOP-SERVER.bat
echo.
start "" "http://localhost:!PORT!"
"!PHP_EXE!" -S localhost:!PORT! router.php

echo.
echo Server stopped.
pause

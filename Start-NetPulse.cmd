@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title NetPulse - Demarrage
echo.
echo  NetPulse V2.4.0 - Live et Simulation
echo  --------------------
set "PHP_EXE="
if defined NETPULSE_PHP set "PHP_EXE=%NETPULSE_PHP%"
if not defined PHP_EXE if exist "C:\php83\php.exe" set "PHP_EXE=C:\php83\php.exe"
if not defined PHP_EXE for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
if not defined PHP_EXE goto no_php
"%PHP_EXE%" -r "exit(version_compare(PHP_VERSION,'8.3.0','>=') ? 0 : 1);"
if errorlevel 1 goto no_php
for %%P in ("%PHP_EXE%") do set "PATH=%%~dpP;%PATH%"
if not defined MIBDIRS if exist "C:\xampp\php\extras\mibs" set "MIBDIRS=C:\xampp\php\extras\mibs"
if not exist "vendor\autoload.php" goto setup
if not exist ".env" goto setup
echo  PHP: %PHP_EXE%
echo  Verification des processus Artisan existants...
powershell -NoProfile -Command "$p=Get-CimInstance Win32_Process | Where-Object { $_.Name -eq 'php.exe' -and $_.CommandLine -match 'artisan.{1,8}(serve|queue:work|schedule:work|schedule:run)' }; if($p){ $p | Select-Object ProcessId,CommandLine | Format-Table -AutoSize; exit 3 }"
if errorlevel 1 goto already_running
echo  Nettoyage des vues et des verrous du scheduler arrete...
"%PHP_EXE%" artisan config:clear
if errorlevel 1 goto setup
"%PHP_EXE%" artisan view:clear
if errorlevel 1 goto setup
"%PHP_EXE%" artisan schedule:clear-cache
if errorlevel 1 goto setup
start "NetPulse Serveur" "%ComSpec%" /d /k ""%PHP_EXE%" artisan serve --host=127.0.0.1 --port=8000"
start "NetPulse Worker" "%ComSpec%" /d /k ""%PHP_EXE%" artisan queue:work --sleep=1 --timeout=180 --tries=1"
start "NetPulse Scheduler" "%ComSpec%" /d /k ""%PHP_EXE%" artisan schedule:work"
echo.
echo  Gardez les trois fenetres ouvertes.
timeout /t 2 /nobreak >nul
start "" "http://localhost:8000"
echo  Arret: Ctrl+C dans chacune des trois fenetres.
pause
exit /b 0
:no_php
echo  PHP 8.3 ou plus recent est requis.
echo  Installez PHP puis definissez au besoin NETPULSE_PHP vers php.exe.
pause
exit /b 1
:setup
echo  Installation ou configuration incomplete. Suivez README.md.
echo  Ne remplacez jamais votre .env ou votre base existante.
pause
exit /b 1
:already_running
echo  Un processus Artisan est deja actif ou la verification a echoue.
echo  Arretez les anciens processus NetPulse proprement avant de relancer.
pause
exit /b 1

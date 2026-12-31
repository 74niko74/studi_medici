@echo off
REM ============================================================
REM  avvia_gestionale.bat — controlla MySQL e avvia il server
REM  del gestionale su Windows (equivalente di avvia_gestionale.sh)
REM ============================================================
REM Uso: doppio clic, oppure da prompt:  avvia_gestionale.bat [porta]
REM Porta predefinita: 8081
REM Requisiti: XAMPP installato in C:\xampp (o php/mysqldump nel PATH)
REM ============================================================

setlocal EnableDelayedExpansion
cd /d "%~dp0"

set PORTA=%1
if "%PORTA%"=="" set PORTA=8081

REM --- PHP: XAMPP (C:\xampp) oppure quello nel PATH ---
set PHP_BIN=php
if exist "C:\xampp\php\php.exe" set PHP_BIN=C:\xampp\php\php.exe

echo PHP in uso: %PHP_BIN%
"%PHP_BIN%" -v | findstr /R "^PHP" >nul 2>&1
if errorlevel 1 (
  echo ERRORE: PHP non trovato. Installa XAMPP in C:\xampp o aggiungi php al PATH.
  pause
  exit /b 1
)

REM --- 1) MySQL attivo su 127.0.0.1:3306? ---
"%PHP_BIN%" -r "try { new PDO('mysql:host=127.0.0.1;port=3306','root',''); } catch (Exception $e) { exit(1); }" >nul 2>&1
if errorlevel 1 (
  echo ATTENZIONE: MySQL non risulta attivo su 127.0.0.1:3306.
  echo    -^> Apri il pannello XAMPP e premi "Start" su MySQL, poi rilancia questo script.
  start "" "C:\xampp\xampp-control.exe" 2>nul
  pause
  exit /b 1
)
echo [OK] MySQL attivo.

REM --- 2) Migrazioni database (install.php e' idempotente) ---
echo Verifica migrazioni database...
"%PHP_BIN%" install.php
if errorlevel 1 (
  echo ATTENZIONE: migrazione fallita - risolvi l'errore sopra prima di avviare.
  pause
  exit /b 1
)

REM --- 3) porta gia' occupata? ---
netstat -an | findstr /R /C:":%PORTA% .*LISTENING" >nul 2>&1
if not errorlevel 1 (
  echo ATTENZIONE: la porta %PORTA% e' gia' occupata: forse il server e' gia' attivo.
  echo    Prova: start http://127.0.0.1:%PORTA%/index.php   (oppure cambia porta: avvia_gestionale.bat 8082)
  pause
  exit /b 1
)

echo [OK] Avvio server gestionale su http://127.0.0.1:%PORTA%  (chiudi la finestra per fermare)
start "" "http://127.0.0.1:%PORTA%/index.php"
"%PHP_BIN%" -S 127.0.0.1:%PORTA% -t .

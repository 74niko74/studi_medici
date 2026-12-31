@echo off
REM ============================================================
REM  Installazione client gestionale - computer della STANZA
REM  Studio Medico Polispecialistico - Windows
REM ============================================================
REM Uso: doppio clic (eventualmente "Esegui come amministratore"
REM non necessario). Crea un collegamento sul Desktop che apre
REM il client gia' configurato per la stanza scelta, nel browser
REM predefinito (Edge, Chrome, Firefox...).
REM ============================================================

set APP_URL_PATH=/studi_medici/index.php

echo ===============================================
echo  Installazione client - Studio Medico
echo ===============================================

set /p SERVER=Indirizzo server [INVIO = localhost]: 
if "%SERVER%"=="" set SERVER=localhost

set /p STANZA=Numero stanza di questo computer (1/2/3) [INVIO = 1]: 
if "%STANZA%"=="" set STANZA=1
if not "%STANZA%"=="1" if not "%STANZA%"=="2" if not "%STANZA%"=="3" set STANZA=1

set URL=http://%SERVER%%APP_URL_PATH%#stanza=%STANZA%

set DESKTOP=%USERPROFILE%\Desktop

REM Collegamento .url: si apre sempre con il browser predefinito
REM (iexplore.exe non esiste piu' su Windows 10/11 aggiornati)
> "%DESKTOP%\Studio Medico - Stanza %STANZA%.url" (
  echo [InternetShortcut]
  echo URL=%URL%
  echo IconIndex=0
)

echo.
echo Creato collegamento sul Desktop: "Studio Medico - Stanza %STANZA%"
echo URL configurato: %URL%
echo.
pause
start "" "%URL%"

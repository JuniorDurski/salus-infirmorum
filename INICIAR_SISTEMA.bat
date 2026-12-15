@echo off
title SALUS INFIRMORUM - Iniciar sistema
rem Doble clic para levantar el sistema (usa Git Bash, no el bash de WSL).
rem Para modo solo local:  iniciar_sistema.bat --local

set "GITBASH=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%GITBASH%" set "GITBASH=%ProgramFiles(x86)%\Git\bin\bash.exe"
if not exist "%GITBASH%" set "GITBASH=%LocalAppData%\Programs\Git\bin\bash.exe"
if not exist "%GITBASH%" (
    echo No se encontro Git Bash. Instale Git para Windows: https://git-scm.com
    pause
    exit /b 1
)

"%GITBASH%" "%~dp0iniciar_sistema.sh" %*

@echo off
setlocal EnableExtensions
chcp 65001 >nul
title Lojas da Quebrada - iniciador
cd /d "%~dp0"

rem ============================================================
rem  Lojas da Quebrada - inicia a API (Laravel, porta 8000) e o Vite
rem  (frontend React, porta 5173) ao mesmo tempo.
rem  Coloque este arquivo na raiz do projeto Laravel (frontend em frontend\) e de duplo clique.
rem ============================================================

set "API_PORT=8000"
set "VITE_PORT=5173"
set "START_QUEUE=0"
rem  START_QUEUE=1 abre uma terceira janela com a fila (ERP, notas fiscais, reembolsos).

rem --- 1) Localiza o Laravel (pasta que contem o arquivo artisan) ---
set "BACK="
for %%D in (".") do (
  if not defined BACK if exist "%%~D\artisan" set "BACK=%%~D"
)
if not defined BACK (
  echo [ERRO] Nao achei o arquivo "artisan" na raiz.
  echo        Rode este arquivo na raiz do projeto Laravel 13.
  pause
  exit /b 1
)

rem --- 2) Localiza o frontend (pasta que contem package.json) ---
set "FRONT="
for %%D in ("frontend" ".") do (
  if not defined FRONT if exist "%%~D\package.json" set "FRONT=%%~D"
)
if not defined FRONT (
  echo [ERRO] Nao achei o package.json do frontend em frontend\ nem na raiz.
  pause
  exit /b 1
)

rem --- 3) Programas necessarios ---
where php >nul 2>&1 || (
  echo [ERRO] PHP nao encontrado no PATH. Instale o PHP 8.3+ e reabra este arquivo.
  pause
  exit /b 1
)
where npm >nul 2>&1 || (
  echo [ERRO] Node.js/npm nao encontrado no PATH. Instale o Node 20+ e reabra este arquivo.
  pause
  exit /b 1
)

rem --- 4) Porta da API livre? ---
netstat -ano | findstr /R /C:":%API_PORT% .*LISTENING" >nul 2>&1
if not errorlevel 1 (
  echo [ERRO] A porta %API_PORT% ja esta em uso. Feche o programa que a usa ou mude API_PORT no topo deste arquivo.
  pause
  exit /b 1
)

echo.
echo === Preparando o backend em "%BACK%" ===
pushd "%BACK%"
if not exist "vendor\autoload.php" (
  where composer >nul 2>&1 || (
    echo [ERRO] Composer nao encontrado. Instale o Composer ou rode "composer install" na raiz do projeto.
    popd
    pause
    exit /b 1
  )
  echo Instalando dependencias PHP, pode demorar...
  call composer install --no-interaction
  if errorlevel 1 (
    echo [ERRO] composer install falhou.
    popd
    pause
    exit /b 1
  )
)
if not exist ".env" (
  if exist ".env.example" (
    copy /y ".env.example" ".env" >nul
    echo Criei o .env a partir do .env.example
  ) else (
    echo [AVISO] Nao ha .env nem .env.example nesta pasta.
  )
)
findstr /R /C:"^APP_KEY=base64:" ".env" >nul 2>&1
if errorlevel 1 (
  echo Gerando APP_KEY...
  php artisan key:generate --force
)
rem Garante que as rotas /api (login, cadastro) estao registradas no bootstrap/app.php
php artisan lnr:doctor --routes-only --fix
popd

echo.
echo === Preparando o frontend em "%FRONT%" ===
if not exist "%FRONT%\node_modules" (
  echo Instalando dependencias do frontend, pode demorar...
  pushd "%FRONT%"
  call npm install
  if errorlevel 1 (
    echo [ERRO] npm install falhou.
    popd
    pause
    exit /b 1
  )
  popd
)

echo.
echo === Iniciando ===
rem APP_URL na porta certa: as URLs das fotos dos produtos sao montadas a partir dele.
start "Lojas da Quebrada - API (porta %API_PORT%)" /D "%BACK%" cmd /k "set APP_URL=http://127.0.0.1:%API_PORT%&& php artisan serve --host=127.0.0.1 --port=%API_PORT%"

rem VITE_API_PROXY faz o /api do site ir para a porta da API (127.0.0.1 evita problema de IPv6 do Node).
start "Lojas da Quebrada - Vite (porta %VITE_PORT%)" /D "%FRONT%" cmd /k "set VITE_API_PROXY=http://127.0.0.1:%API_PORT%&& npm run dev -- --port %VITE_PORT% --strictPort"

if "%START_QUEUE%"=="1" (
  start "Lojas da Quebrada - Fila" /D "%BACK%" cmd /k "php artisan queue:work --tries=3 --sleep=2"
)

echo Aguardando os servidores subirem...
timeout /t 6 /nobreak >nul
start "" "http://localhost:%VITE_PORT%"

echo.
echo  Site: http://localhost:%VITE_PORT%
echo  API : http://127.0.0.1:%API_PORT%/api
echo.
echo  Para parar, feche as janelas "Lojas da Quebrada" abertas.
echo.
endlocal
timeout /t 5 >nul

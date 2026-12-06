@echo off
chcp 65001 >nul
title FarmaNet Pro - Servidor de Desarrollo (Laravel 12 + MySQL XAMPP)
cd /d "%~dp0"

echo ================================================================
echo   FarmaNet Pro - Sistema Web Farmacia Privada (INACAP)
echo ================================================================
echo.

REM ----------------------------------------------------------------
REM BLOQUE 1: Determinar ejecutable de PHP (XAMPP o PATH del sistema)
REM ----------------------------------------------------------------
set "PHP_BIN=php"
if exist "C:\xampp\php\php.exe" (
    set "PHP_BIN=C:\xampp\php\php.exe"
)

REM ----------------------------------------------------------------
REM BLOQUE 2: Verificar e iniciar motor MySQL/MariaDB de XAMPP
REM ----------------------------------------------------------------
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I /N "mysqld.exe" >NUL
if "%ERRORLEVEL%"=="0" (
    echo [OK] Motor relacional MySQL/MariaDB ya se encuentra activo.
) else (
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        echo [*] Iniciando motor MySQL/MariaDB de XAMPP en segundo plano...
        start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
        timeout /t 3 /nobreak >nul
        echo [OK] Motor MySQL/MariaDB iniciado en 127.0.0.1:3306.
    ) else (
        echo [!] No se encontro C:\xampp\mysql\bin\mysqld.exe. Asegurese de tener MySQL activo.
    )
)

REM ----------------------------------------------------------------
REM BLOQUE 3: Instalar carpeta vendor/ automaticamente si se descargo de GitHub
REM ----------------------------------------------------------------
if not exist "vendor\autoload.php" (
    echo.
    echo [*] Primera ejecucion detectada: Falta la carpeta 'vendor' ^(GitHub no incluye dependencias^).
    echo [*] Instalando dependencias de Laravel automaticamente...
    where composer >nul 2>nul
    if "%ERRORLEVEL%"=="0" (
        call composer install --no-interaction --prefer-dist
    ) else (
        if not exist "composer.phar" (
            echo [*] Descargando instalador portatil composer.phar...
            powershell -NoProfile -ExecutionPolicy Bypass -Command "[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12; Invoke-WebRequest -Uri 'https://getcomposer.org/composer-stable.phar' -OutFile 'composer.phar'"
        )
        "%PHP_BIN%" composer.phar install --no-interaction --prefer-dist
    )
    echo [OK] Dependencias instaladas en 'vendor/'.
)

REM ----------------------------------------------------------------
REM BLOQUE 4: Crear archivo .env automaticamente si no existe
REM ----------------------------------------------------------------
if not exist ".env" (
    echo [*] Creando archivo de configuracion .env desde .env.example...
    copy /Y ".env.example" ".env" >nul
    "%PHP_BIN%" artisan key:generate --force >nul 2>nul
    echo [OK] Archivo .env configurado.
)

REM ----------------------------------------------------------------
REM BLOQUE 5: Crear base de datos farmanet_pro y cargar datos iniciales si esta vacia
REM ----------------------------------------------------------------
if exist "C:\xampp\mysql\bin\mysql.exe" (
    "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS farmanet_pro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>nul
    "C:\xampp\mysql\bin\mysql.exe" -u root -N -e "SELECT COUNT(*) FROM farmanet_pro.usuarios;" >nul 2>nul
    if errorlevel 1 (
        echo [*] Inicializando tablas y catalogo farmaceutico en MySQL ^(farmanet_pro^)...
        "%PHP_BIN%" artisan migrate:fresh --seed --force
        echo [OK] Base de datos farmanet_pro lista con catalogo y usuarios.
    ) else (
        echo [*] Aplicando las migraciones pendientes de FarmaNet Pro...
        "%PHP_BIN%" artisan migrate --force
        if errorlevel 1 (
            echo [ERROR] No se pudieron aplicar las migraciones.
            pause
            exit /b 1
        )
    )
)

echo.
echo [*] Abriendo navegador en http://127.0.0.1:8000 ...
start "" "http://127.0.0.1:8000"

echo [*] Ejecutando servidor Laravel (presiona Ctrl+C para detener)...
echo.
"%PHP_BIN%" artisan serve --host=127.0.0.1 --port=8000
pause

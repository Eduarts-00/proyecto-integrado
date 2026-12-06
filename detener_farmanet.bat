@echo off
chcp 65001 >nul
title FarmaNet Pro - Detener Servicios
cd /d "%~dp0"

echo ================================================================
echo   FarmaNet Pro - Apagando Servidor Web y Base de Datos
echo ================================================================
echo.

echo [*] Deteniendo servidor de desarrollo Laravel (artisan serve en puerto 8000)...
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
    "$procs = Get-CimInstance Win32_Process -Filter \"Name = 'php.exe'\" | Where-Object { $_.CommandLine -match 'artisan\s+serve' }; " ^
    "if ($procs) { $procs | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }; exit 0 } else { exit 1 }"
if "%ERRORLEVEL%"=="0" (
    echo [OK] Servidor Laravel detenido correctamente sin afectar otros procesos PHP.
) else (
    echo [i] El servidor Laravel ya estaba apagado.
)

echo [*] Deteniendo motor MySQL/MariaDB local (si aplica)...
if exist "C:\xampp\mysql\bin\mysqladmin.exe" (
    "C:\xampp\mysql\bin\mysqladmin.exe" -u root -h 127.0.0.1 -P 3306 shutdown >NUL 2>&1
    if "%ERRORLEVEL%"=="0" (
        echo [OK] Motor MySQL/MariaDB apagado de forma segura.
    ) else (
        echo [i] Motor MySQL/MariaDB no requirio apagado o requiere credenciales.
    )
) else (
    echo [i] XAMPP MySQL no detectado en ruta estandar; omitiendo apagado de BD.
)

echo.
echo [LISTO] Servicios de FarmaNet Pro finalizados de forma segura.
timeout /t 3

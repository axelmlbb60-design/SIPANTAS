@echo off
chcp 65001 >nul
title Setup Database SIPANTAS XAMPP
echo ===================================================
echo     SIPANTAS - Setup ^& Import Database XAMPP
echo ===================================================
echo.

set "MYSQL_EXE=C:\xampp\mysql\bin\mysql.exe"
set "SQL_FILE=%~dp0sipantas_db.sql"

if not exist "%MYSQL_EXE%" (
    echo [ERROR] MySQL XAMPP tidak ditemukan di C:\xampp\mysql\bin\mysql.exe!
    echo Pastikan XAMPP terinstal di drive C:\xampp.
    echo.
    pause
    exit /b
)

echo [1/3] Memeriksa koneksi ke MySQL XAMPP...
"%MYSQL_EXE%" -u root -e "SELECT 1;" >nul 2>&1
if %ERRORLEVEL% neq 0 (
    echo [PERINGATAN] MySQL belum aktif di XAMPP!
    echo Silakan buka "XAMPP Control Panel" lalu klik tombol "Start" pada Apache dan MySQL.
    echo Setelah modul MySQL berwarna hijau, tekan sembarang tombol untuk mencoba lagi...
    pause >nul
    "%MYSQL_EXE%" -u root -e "SELECT 1;" >nul 2>&1
    if %ERRORLEVEL% neq 0 (
        echo [ERROR] MySQL masih belum dapat diakses. Pastikan sudah klik Start pada MySQL di XAMPP.
        echo.
        pause
        exit /b
    )
)

echo [2/3] Mengimpor database sipantas_db dari sipantas_db.sql...
"%MYSQL_EXE%" -u root < "%SQL_FILE%"
if %ERRORLEVEL% neq 0 (
    echo [ERROR] Gagal mengimpor database!
    echo.
    pause
    exit /b
)

echo [OK] Database sipantas_db berhasil dibuat dan diimpor lengkap!
echo.
echo [3/3] Membuka Portal Web SIPANTAS di Browser...
start http://localhost/api_sipantas/admin/login.php
echo.
echo ===================================================
echo   Setup Berhasil!
echo   - Web Admin: http://localhost/api_sipantas/admin/login.php
echo   - Akun Admin: Username 'admin' ^| Password: 'admin'
echo   - Akun Petugas: Username 'kelurahan' ^| Password: 'password123'
echo   - Akun RT: Username 'rt_01' ^| Password: 'password123'
echo   - Akun RW: Username 'rw_03' ^| Password: 'password123'
echo   - Akun Warga: NIK '7371471240100001' ^| Password: 'password123'
echo ===================================================
echo.
pause

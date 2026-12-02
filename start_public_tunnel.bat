@echo off
title SIPANTAS - Server Akses Beda Jaringan (Public Tunnel)
color 0A
echo ========================================================================
echo   SIPANTAS - PANDUAN & JALANKAN AKSES SERVER BEDA JARINGAN (INTERNET)
echo ========================================================================
echo.
echo Agar aplikasi Android tetap terhubung ke server laptop walaupun
echo Android menggunakan Paket Data / Wi-Fi berbeda:
echo.
echo Pastikan Apache (port 80) dan MySQL di XAMPP sudah RUNNING!
echo.

where cloudflared >nul 2>&1
if %errorlevel%==0 (
    echo [OK] Cloudflare Tunnel ^(cloudflared^) terdeteksi!
    echo Menjalankan terowongan publik ke http://localhost:80 ...
    echo Salin URL https://....trycloudflare.com yang muncul lalu masukkan
    echo ke menu Pengaturan Server di aplikasi Android ^(+ /api_sipantas/^).
    echo.
    cloudflared tunnel --url http://localhost:80
    pause
    exit /b
)

where ngrok >nul 2>&1
if %errorlevel%==0 (
    echo [OK] ngrok terdeteksi!
    echo Menjalankan ngrok http 80 ...
    echo Salin URL Forwarding https://....ngrok-free.app lalu masukkan
    echo ke menu Pengaturan Server di aplikasi Android ^(+ /api_sipantas/^).
    echo.
    ngrok http 80
    pause
    exit /b
)

echo [INFO] cloudflared / ngrok tidak terpasang di PATH.
echo Menggunakan SSH Tunnel bawaan Windows ke localhost.run ^(tanpa install^)...
echo Catatan: Jika baru pertama kali, ketik "yes" lalu tekan Enter.
echo Salin URL https://xxxxx.lhr.life yang muncul, tambahkan /api_sipantas/
echo lalu tempel di Pengaturan Server pada aplikasi Android.
echo.
ssh -o StrictHostKeyChecking=accept-new -R 80:localhost:80 nokey@localhost.run
pause

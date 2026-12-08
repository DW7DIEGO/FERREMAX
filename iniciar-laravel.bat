@echo off
setlocal
cd /d "%~dp0laravel"
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not exist "vendor\autoload.php" (
    echo Faltan las dependencias de Laravel. Ejecuta composer install dentro de laravel.
    pause
    exit /b 1
)
if not exist ".env" (
    copy ".env.example" ".env" >nul
    "%PHP%" artisan key:generate
    if errorlevel 1 exit /b 1
)
echo FerreMax Laravel: http://127.0.0.1:8080/html/home.html
echo Inicia MySQL en XAMPP y deja esta ventana abierta.
set "BIND=127.0.0.1"
if /i "%~1"=="--lan" set "BIND=0.0.0.0"
"%PHP%" artisan serve --host=%BIND% --port=8080
pause

@echo off
REM ================================
REM 未繳費訂單催繳 - 排程執行檔
REM ================================

REM PHP 執行檔路徑
set PHP_PATH=C:\wamp64\bin\php\php8.3.14\php.exe

REM PHP 程式路徑
set SCRIPT_PATH=C:\wamp64\www\0928\user\check_unpaid_orders.php

REM Log 檔案
set LOG_PATH=C:\wamp64\www\0928\user\check_unpaid_orders.log

echo ================================ >> %LOG_PATH%
echo 執行時間：%DATE% %TIME% >> %LOG_PATH%

"%PHP_PATH%" "%SCRIPT_PATH%" >> %LOG_PATH% 2>&1

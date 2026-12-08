@echo off
chcp 65001
cd /d %~dp0

echo 正在启动 NeteaseCloudMusicApiEnhanced (端口 3000)...
start "NeteaseCloudMusicApiEnhanced" cmd /c "npx @neteasecloudmusicapienhanced/api@4.41.1"
echo 正在启动 PHP 本地服务器 (端口 8099)...
php -S 127.0.0.1:8099 -t . router.php

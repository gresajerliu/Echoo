@echo off
rem =====================================================================
rem ECHOO - deploy\update-live.bat
rem Sends the code in this project folder to https://echo-uni.com
rem Run it by double-clicking, or type:  deploy\update-live.bat
rem Only code is sent. The live database, key, receipts and photos stay.
rem Needs the SSH key that was added to the DigitalOcean droplet.
rem =====================================================================
setlocal
set "SERVER=root@165.245.244.117"
set "TARFILE=%TEMP%\echoo-update.tgz"
cd /d "%~dp0.."

echo Packing the code...
"%SystemRoot%\System32\tar.exe" -czf "%TARFILE%" --exclude=./.git --exclude=./.gitignore --exclude=./.vscode --exclude=./backend/storage --exclude=./backend/tests --exclude=./backend/config.local.php --exclude=./api/install.php .
if errorlevel 1 goto failed

echo Sending it to the server...
ssh -o ConnectTimeout=20 %SERVER% "set -e; D=$(mktemp -d); tar -xzf - -C $D; tr -d '\r' < $D/deploy/server-update.sh > $D/run.sh; bash $D/run.sh $D" < "%TARFILE%"
if errorlevel 1 goto failed

del "%TARFILE%" 2>nul
echo.
pause
exit /b 0

:failed
del "%TARFILE%" 2>nul
echo.
echo The update did not finish. Read the message above.
echo "Permission denied (publickey)" means this PC is not using the droplet's SSH key.
pause
exit /b 1

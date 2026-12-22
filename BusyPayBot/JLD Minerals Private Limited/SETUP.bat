@echo off
REM Quick Setup Script for New PC
REM Run this after copying the folder to install dependencies

echo ================================================
echo BusyPayBot - Quick Setup
echo ================================================
echo.

REM Check if Python is installed
python --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: Python is not installed!
    echo.
    echo Please install Python 3.11 or 3.12 from:
    echo https://www.python.org/downloads/
    echo.
    echo IMPORTANT: Check "Add Python to PATH" during installation
    echo.
    pause
    exit /b 1
)

echo [1/3] Python is installed: 
python --version
echo.

echo [2/3] Installing required packages...
echo This may take 2-5 minutes...
echo.
python -m pip install --upgrade pip
python -m pip install -r requirements.txt
echo.

if errorlevel 1 (
    echo ERROR: Failed to install packages
    echo Try running as Administrator or check your internet connection
    echo.
    pause
    exit /b 1
)

echo [3/3] Setup complete!
echo.
echo ================================================
echo NEXT STEPS:
echo ================================================
echo.
echo 1. Check AWS credentials in config.json (if needed):
echo    - Open config.json
echo    - If AWS_ACCESS_KEY_ID shows "your-access-key-id-here"
echo    - Update with your actual AWS credentials
echo.
echo    NOTE: All other credentials are already configured!
echo.
echo 2. Verify CSV files are present:
echo    - BillsReceivable.csv
echo    - master_contacts.csv
echo.
echo 3. Test the system:
echo    - Double-click run_reminder.bat
echo.
echo ================================================
pause


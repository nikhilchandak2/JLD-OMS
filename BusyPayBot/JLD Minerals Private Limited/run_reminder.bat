@echo off
REM BusyPayBot - Invoice Reminder System for Windows PC
REM Double-click this file to run the weekly reminder process

echo ================================================
echo BusyPayBot - Weekly Invoice Reminder System
echo ================================================
echo.

REM Check if Python is installed
python --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: Python is not installed or not in PATH
    echo Please install Python from https://python.org
    echo IMPORTANT: Check "Add Python to PATH" during install
    echo.
    pause
    exit /b 1
)

REM Check Python libraries (one-time setup on new PC)
python -c "import boto3, twilio, reportlab" >nul 2>&1
if errorlevel 1 (
    echo.
    echo ERROR: Required Python packages are NOT installed yet.
    echo This happens on a new PC if SETUP was not run.
    echo.
    echo Fix: Double-click SETUP.bat in this folder
    echo   OR from the parent folder: SETUP_ONCE.bat
    echo.
    set /p INSTALL_NOW="Install packages now? (Y/N): "
    if /i not "%INSTALL_NOW%"=="Y" (
        pause
        exit /b 1
    )
    echo Installing... please wait 2-5 minutes...
    python -m pip install --upgrade pip
    python -m pip install -r requirements.txt
    if errorlevel 1 (
        echo.
        echo ERROR: Install failed. Check internet connection or run CMD as Administrator.
        pause
        exit /b 1
    )
    echo Packages installed successfully.
    echo.
)

REM Check if main.py exists
if not exist "main.py" (
    echo ERROR: main.py not found in current directory
    echo Please ensure you are running this from the BusyPayBot folder
    echo.
    pause
    exit /b 1
)

REM Check if config.json exists
if not exist "config.json" (
    echo ERROR: config.json not found
    echo Please create the configuration file with your email settings
    echo.
    pause
    exit /b 1
)

REM Check if master_contacts.csv exists
if not exist "master_contacts.csv" (
    echo WARNING: master_contacts.csv not found
    echo A sample master contact file will be created for you
    echo Please update it with your actual customer contact details
    echo.
)

REM Check for receivables export file
echo Looking for weekly receivables export file...
set "FOUND_EXPORT="
for %%f in (*.csv) do (
    echo %%f | findstr /i "receivable busy export outstanding" >nul
    if not errorlevel 1 (
        set "FOUND_EXPORT=%%f"
        echo Found receivables export: %%f
    )
)

if not defined FOUND_EXPORT (
    echo WARNING: No receivables export CSV found
    echo Please place your weekly Busy export file in this folder
    echo The file should contain columns: Ref. No., Dated, Due Date, Due Days, Pending Amt., Account Name
    echo A sample file will be created for reference
    echo.
)

echo Starting reminder process...
echo.

REM Run the main Python script
python main.py
set RUN_EXIT=%ERRORLEVEL%

echo.
echo ================================================
if %RUN_EXIT%==0 (
    echo Reminder process completed!
) else (
    echo Reminder process FAILED - see error above.
    echo If you see "No module named ...", run SETUP.bat first.
)
echo ================================================
echo.
echo WEEKLY WORKFLOW:
echo 1. Export receivables CSV from Busy software
echo 2. Place the export file in this folder
echo 3. Run this batch file to send reminders
echo.
echo SETUP (One-time):
echo - Update master_contacts.csv with customer emails and WhatsApp numbers
echo - Configure config.json with your email settings
echo.
echo To mark an invoice as paid:
echo   python mark_paid.py [invoice_id]
echo.
pause 
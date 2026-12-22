@echo off
title BusyPayBot - Clear Reminder History (Instant)
echo ================================================
echo BusyPayBot - Clear Reminder History
echo ================================================
echo.
echo This will clear all reminder history instantly.
echo After clearing, reminders can be sent to all customers again.
echo.
echo Press Ctrl+C to cancel, or any key to continue...
pause > nul

echo.
echo Clearing reminder history...

REM Clear the history by writing empty JSON
python -c "import json; open('reminder_history.json', 'w').write('{}')"

if errorlevel 0 (
    echo.
    echo ================================================
    echo ✅ Reminder History Cleared Successfully!
    echo ================================================
    echo.
    echo All customers are now eligible for reminders again.
    echo The system will start tracking from scratch.
    echo.
    echo You can now run: run_reminder.bat
    echo.
) else (
    echo.
    echo ❌ Error clearing history
    echo Please check if reminder_history.json exists
    echo.
)

pause


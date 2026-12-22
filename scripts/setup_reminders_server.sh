#!/bin/bash
# Prepare the OMS server so Accounts can upload a CSV and run reminders.
# Run from the app root after deploy:
#   bash scripts/setup_reminders_server.sh

set -e
cd "$(dirname "$0")/.."
APP_ROOT="$(pwd)"

echo "=== Reminders: storage folders ==="
mkdir -p storage/reminders_uploads storage/reminders_jobs storage/reminders_reports storage/logs
chown -R www-data:www-data storage/reminders_uploads storage/reminders_jobs storage/reminders_reports storage/logs 2>/dev/null || true
chmod -R ug+rwX storage/reminders_uploads storage/reminders_jobs storage/reminders_reports storage/logs

echo "=== Reminders: Python packages ==="
PYTHON_BIN="${PYTHON_PATH:-python3}"
if ! command -v "$PYTHON_BIN" >/dev/null 2>&1; then
  echo "Python was not found. Install python3, then run this script again."
  exit 1
fi
"$PYTHON_BIN" -m pip install -r "BusyPayBot/JLD Minerals Private Limited/requirements.txt"
"$PYTHON_BIN" -m pip install -r "BusyPayBot/Jaichand Lal Daga/requirements.txt"

echo "=== Reminders: company files that stay off git ==="
for company in "JLD Minerals Private Limited" "Jaichand Lal Daga"; do
  dir="BusyPayBot/$company"
  for file in config.json master_contacts.csv reminder_history.json; do
    if [ -f "$dir/$file" ]; then
      echo "OK    $dir/$file"
    else
      echo "MISS  $dir/$file"
    fi
  done
  chown -R www-data:www-data "$dir" 2>/dev/null || true
  chmod -R u+rwX,g+rX "$dir" 2>/dev/null || true
done

echo "=== Reminders: setup check ==="
php scripts/check_reminders_setup.php

echo
echo "If config.json, master_contacts.csv, or reminder_history.json is missing, copy them onto the server."
echo "Then add this cron line so queued jobs still start if PHP cannot launch a background process:"
echo "* * * * * php ${APP_ROOT}/scripts/process_pending_reminders.php"

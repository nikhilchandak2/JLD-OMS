#!/bin/bash
# Run this on the server (e.g. after SSH) from the app root.
# Usage: ./scripts/deploy-server.sh   or   bash scripts/deploy-server.sh

set -e
cd "$(dirname "$0")/.."
APP_ROOT="$(pwd)"

echo "=== Deploy: git safe.directory ==="
git config --global --add safe.directory "$APP_ROOT" 2>/dev/null || true

echo "=== Deploy: pull latest ==="
git pull origin main

echo "=== Deploy: composer install ==="
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader

echo "=== Deploy: run all migrations ==="
php scripts/migrate.php

echo "=== Deploy: CRM workspace files and Node engine ==="
mkdir -p storage/crm_workspace
command -v node >/dev/null || {
  echo "WARNING: Node.js is required for the sales workspace CRM."
}

echo "=== Deploy: refresh forecast actuals ==="
php scripts/crm_nightly.php || {
  echo "WARNING: Forecast actuals refresh failed. Dispatch forecast vs actual may stay on the previous snapshot until the next successful run."
}

echo "=== Deploy: verify Busy PDF parser ==="
php scripts/check_busy_pdf_setup.php || {
  echo "WARNING: Busy PDF parser check failed. Invoice PDF upload may not work until composer install succeeds."
}

echo "=== Deploy: reminders ==="
mkdir -p storage/reminders_uploads storage/reminders_jobs storage/reminders_reports storage/logs
php scripts/check_reminders_setup.php || {
  echo "WARNING: Reminder setup is incomplete. Copy config.json, master_contacts.csv, and reminder_history.json into BusyPayBot company folders, install Python packages, then run: bash scripts/setup_reminders_server.sh"
}

echo "=== Deploy: permissions ==="
chown -R www-data:www-data "$APP_ROOT" 2>/dev/null || true

echo "=== Deploy done. ==="

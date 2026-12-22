BusyPayBot - JLD Minerals Private Limited
============================================

FIRST TIME ON THIS PC (once):
  1. Install Python 3.11 or 3.12 from https://www.python.org/downloads/
     IMPORTANT: Check "Add Python to PATH" during install.
  2. Double-click SETUP.bat in this folder (wait 2-5 minutes).
  3. Confirm BillsReceivable.csv and master_contacts.csv are in this folder.

EVERY WEEK:
  1. Export receivables from Busy -> save as BillsReceivable.csv here.
  2. Update master_contacts.csv if any email or mobile changed.
  3. Double-click run_reminder.bat.
  4. Check output\delivery_report_....pdf for email/WhatsApp status.

Settings: config.json
  - WHATSAPP_ENABLED: true (JLD sends WhatsApp + email)
  - Email / Twilio / AWS: already set if you copied from working PC

Folder path tip: use C:\BusyPayBot\JLD Minerals Private Limited
  (avoid nested BusyPayBot\BusyPayBot\... paths)

More help: SETUP_ON_NEW_PC.md
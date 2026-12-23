# Payment Reminders on OMS

Accounts / Admin open **Accounts → Reminders**, upload the Busy Bills Receivable CSV, and click **Run reminders**. OMS then:

1. Saves the uploaded CSV
2. Runs that company’s BusyPayBot on the OMS server
3. Sends email and WhatsApp using the saved contacts and config
4. Shows live output
5. Lets the accountant open or download the delivery report PDF
6. Keeps past reports on **Accounts → Delivery reports** for the company selected in the header

The accountant PC does not need to stay open, and the offline runner is no longer required.

## Server requirements

On the machine that hosts OMS (`oms.jldminerals.com`):

1. Python 3 and packages from each company `requirements.txt`
2. Company folders present:
   - `BusyPayBot/JLD Minerals Private Limited/`
   - `BusyPayBot/Jaichand Lal Daga/`
3. Each folder must contain:
   - `main.py` and the other bot scripts
   - `config.json` (email, Twilio, AWS) — copied onto the server, not stored in git
   - `master_contacts.csv` — copied onto the server, not stored in git
   - `reminder_history.json` — copied from the last successful run so OMS does not resend too soon
   - `company.txt` and `company_configs/`
4. PHP CLI must be allowed to start Python (`proc_open`)
5. After deploy, run:

```bash
bash scripts/setup_reminders_server.sh
```

6. Cron fallback if a job stays queued:

```cron
* * * * * php /var/www/oms/scripts/process_pending_reminders.php
```

Check setup:

```bash
php scripts/check_reminders_setup.php
```

## Accountant flow

1. Export receivables from Busy as CSV
2. Open OMS → Reminders
3. Switch to JLD Minerals or Jaichand Lal Daga in the header
4. If contacts changed, upload `master_contacts.csv` and click **Save contacts**
5. Upload the receivables CSV and click **Run reminders**
6. Wait until status is Completed
7. Download the delivery report

## CSV format

Same Busy Bills Receivable export used before. BusyPayBot matches **Account** to `master_contacts.csv`.

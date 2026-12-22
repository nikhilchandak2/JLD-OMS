# JLD Minerals Private Limited - Payment Reminder System

## 📋 Setup Instructions

1. **Update Company Config:**
   - Open `company_configs/JLD Minerals Private Limited.json`
   - Update bank details, phone number, and other company-specific information

2. **Update config.json:**
   - Set email credentials (SENDER_EMAIL, APP_PASSWORD)
   - Set Twilio credentials (TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN)
   - Set S3 credentials (AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY)
   - Set S3 bucket name (S3_BUCKET)

3. **Add Customer Data:**
   - Place `BillsReceivable.csv` in this folder
   - Place `master_contacts.csv` in this folder

4. **Run Reminders:**
   - Double-click `run_reminder.bat`
   - Or run: `python main.py`

## 📁 Folder Structure

- `company_configs/` - Company-specific settings
- `output/pdfs/` - Generated PDF invoices
- `logs/` - System logs
- `company.txt` - Current company name (auto-set)

## ✅ This folder is self-contained and ready to deploy!

Copy this entire folder to the company's PC and follow setup instructions above.

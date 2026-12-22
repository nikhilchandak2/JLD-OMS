# 📋 Setup Instructions for Accountant's PC

## ✅ **Step 1: Copy the Folder**
1. Copy the entire company folder (e.g., `JLD Minerals Private Limited` or `Jaichand Lal Daga`)
2. Paste it anywhere on the PC (e.g., `C:\BusyPayBot\` or Desktop)

---

## ✅ **Step 2: Install Python (if not already installed)**
1. Check if Python is installed:
   - Open Command Prompt
   - Type: `python --version`
   - If you see a version number (e.g., Python 3.11.0), skip to Step 3
   
2. If Python is NOT installed:
   - Download Python 3.11 or 3.12 from [python.org](https://www.python.org/downloads/)
   - **IMPORTANT**: During installation, check "Add Python to PATH"
   - Install Python
   - Restart Command Prompt

---

## ✅ **Step 3: Install Required Packages**
1. Open Command Prompt
2. Navigate to the copied folder:
   ```bash
   cd "C:\BusyPayBot\JLD Minerals Private Limited"
   ```
   (Replace with your actual folder path)

3. Install dependencies (easiest: double-click **SETUP.bat** in this folder), or run:
   ```bash
   pip install -r requirements.txt
   ```
   
4. Wait for installation to complete (may take 2-5 minutes)

5. **WhatsApp:** `config.json` has `"WHATSAPP_ENABLED": true` for Jaichand Lal Daga (email and WhatsApp reminders).

---

## ✅ **Step 4: Update AWS Credentials (if needed)**
1. Open the folder in File Explorer
2. Open `config.json` with Notepad or any text editor
3. Check if `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` are still placeholders
4. If they show `"your-access-key-id-here"`, update them with your actual AWS credentials:

```json
{
  "AWS_ACCESS_KEY_ID": "AKIA...",
  "AWS_SECRET_ACCESS_KEY": "your-actual-secret-key"
}
```

**Note:** All other credentials (Email, Twilio) are already pre-configured and ready to use!

**Important:**
- Keep the quotes around values
- Don't remove any commas
- Don't change any other settings

---

## ✅ **Step 5: Verify CSV Files**
1. Check that `BillsReceivable.csv` exists in the folder
2. Check that `master_contacts.csv` exists in the folder
3. Make sure these files have your customer data

---

## ✅ **Step 6: Test the System**
1. Double-click `run_reminder.bat`
   - OR
2. Open Command Prompt in the folder and run:
   ```bash
   python main.py
   ```

3. Watch for:
   - ✅ PDFs being generated in `output/pdfs/` folder
   - ✅ Emails being sent
   - ✅ WhatsApp messages being sent
   - ✅ Delivery report generated in `output/` folder

---

## ⚠️ **Common Issues & Solutions**

### **Issue: "python is not recognized"**
**Solution:** Python is not installed or not in PATH
- Reinstall Python with "Add to PATH" checked
- Or use full path: `C:\Python311\python.exe main.py`

### **Issue: "pip is not recognized"**
**Solution:** Use `python -m pip` instead:
```bash
python -m pip install -r requirements.txt
```

### **Issue: "ModuleNotFoundError"**
**Solution:** Dependencies not installed
```bash
pip install -r requirements.txt
```

### **Issue: "Permission denied" or "Access denied"**
**Solution:** Run Command Prompt as Administrator
- Right-click Command Prompt → "Run as administrator"

### **Issue: Email not sending**
**Solution:** Check Gmail App Password
- Make sure you're using an App Password, not your regular Gmail password
- Generate new App Password if needed

### **Issue: WhatsApp not sending**
**Solution:** Check Twilio credentials
- Verify `TWILIO_ACCOUNT_SID` and `TWILIO_AUTH_TOKEN` are correct
- Check `TWILIO_WHATSAPP_FROM` number format: `whatsapp:+919784599161`

---

## 📝 **Quick Checklist**

After copying the folder, make sure you:
- [ ] Python is installed (check with `python --version`)
- [ ] Installed packages (`pip install -r requirements.txt`)
- [ ] Updated `config.json` with credentials
- [ ] Verified CSV files are present
- [ ] Tested with `run_reminder.bat`

---

## 🎯 **That's It!**

Once you complete these steps, the system is ready to use. Just double-click `run_reminder.bat` whenever you need to send reminders!

---

## 📞 **Need Help?**

If something doesn't work:
1. Check the error message in Command Prompt
2. Verify all credentials in `config.json`
3. Make sure all CSV files are present
4. Check that Python and packages are installed correctly


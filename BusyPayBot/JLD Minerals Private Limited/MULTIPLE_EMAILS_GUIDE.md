# 📧 Multiple Email Addresses Support

## ✅ **Feature: Comma-Separated Emails**

The payment reminder system now supports **multiple email addresses** in the `master_contacts.csv` file!

---

## 📝 **How to Use:**

### **Format in master_contacts.csv:**

```csv
customer_name,email,mobile,account_name
ABC Company,email1@example.com, email2@example.com, 1234567890,ABC Company
XYZ Ltd,accounting@xyz.com, finance@xyz.com, ceo@xyz.com,9876543210,XYZ Ltd
```

**Important:**
- Separate multiple emails with **commas**
- Spaces around commas are automatically trimmed
- Each email will receive a separate reminder email

---

## 🔧 **How It Works:**

1. **CSV Reading:** The system splits comma-separated emails into a list
2. **Email Sending:** Sends a separate email to each address
3. **Tracking:** Each email is tracked individually

---

## 📊 **Example:**

### **Before (Single Email):**
```csv
customer_name,email,mobile,account_name
ABC Company,accounting@abc.com,1234567890,ABC Company
```

**Result:** 1 email sent to `accounting@abc.com`

### **After (Multiple Emails):**
```csv
customer_name,email,mobile,account_name
ABC Company,accounting@abc.com, finance@abc.com, ceo@abc.com,1234567890,ABC Company
```

**Result:** 3 emails sent:
- ✅ `accounting@abc.com`
- ✅ `finance@abc.com`
- ✅ `ceo@abc.com`

---

## ⚠️ **Important Notes:**

1. **Separate Emails:** Each email address receives its own separate email (not CC/BCC)
2. **Validation:** Invalid email addresses are skipped with a warning
3. **Backward Compatible:** Single email addresses still work as before
4. **Delay:** 1 second delay between each email to prevent rate limiting

---

## 🧪 **Testing:**

After updating `master_contacts.csv` with comma-separated emails:

1. **Run the reminder:**
   ```bash
   python main.py
   ```

2. **Check output:**
   ```
   Sending email to email1@example.com (1/2)...
   ✓ Email sent successfully
   Sending email to email2@example.com (2/2)...
   ✓ Email sent successfully
   ✓ Email reminder sent successfully to ABC Company
     ✅ Sent to 2 recipient(s): email1@example.com, email2@example.com
   ```

---

## ✅ **Benefits:**

- ✅ Send reminders to multiple people in the same company
- ✅ Keep accounting, finance, and management informed
- ✅ No need to manually forward emails
- ✅ Each recipient gets their own copy

---

## 🔍 **Troubleshooting:**

### **Problem: Only first email receives reminder**
- **Check:** Are emails separated by commas?
- **Check:** Are there spaces? (They're automatically trimmed)

### **Problem: Invalid email warning**
- **Check:** Email format is correct (user@domain.com)
- **Check:** No extra commas or special characters

### **Problem: Emails not sending**
- **Check:** All email addresses are valid
- **Check:** Gmail App Password is correct
- **Check:** SMTP settings in config.json

---

**The system is now ready to handle multiple email addresses!** 🎉





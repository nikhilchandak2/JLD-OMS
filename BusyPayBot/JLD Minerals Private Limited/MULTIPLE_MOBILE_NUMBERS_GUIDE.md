# 📱 Multiple Mobile Numbers Support

## ✅ **Feature: Comma-Separated Mobile Numbers**

The payment reminder system now supports **multiple mobile/WhatsApp numbers** in the `master_contacts.csv` file, similar to how multiple emails are handled!

---

## 📝 **How to Use:**

### **Format in master_contacts.csv:**

```csv
customer_name,email,mobile,account_name
CYGEN CERAMIC LLP,purchase@marquinatiles.com,"7574033338, 9909958153",CYGEN CERAMIC LLP
ABC Company,email@example.com,"9876543210, 9876543211, 9876543212",ABC Company
```

**Important:**
- Separate multiple mobile numbers with **commas**
- Spaces around commas are automatically trimmed
- Each mobile number will receive a separate WhatsApp message
- Numbers are automatically formatted (adds +91 for 10-digit Indian numbers)

---

## 🔧 **How It Works:**

1. **CSV Reading:** The system splits comma-separated mobile numbers into a list
2. **Phone Formatting:** Each number is automatically formatted (Indian numbers get +91 prefix)
3. **WhatsApp Sending:** Sends a separate WhatsApp message to each number
4. **Tracking:** Each number is tracked individually

---

## 📊 **Example:**

### **Before (Single Mobile Number):**
```csv
customer_name,email,mobile,account_name
CYGEN CERAMIC LLP,purchase@marquinatiles.com,7574033338,CYGEN CERAMIC LLP
```

**Result:** 1 WhatsApp message sent to `+917574033338`

### **After (Multiple Mobile Numbers):**
```csv
customer_name,email,mobile,account_name
CYGEN CERAMIC LLP,purchase@marquinatiles.com,"7574033338, 9909958153",CYGEN CERAMIC LLP
```

**Result:** 2 WhatsApp messages sent:
- ✅ `+917574033338`
- ✅ `+919909958153`

---

## ⚙️ **Configuration:**

You can configure delays between multiple WhatsApp messages in `config.json`:

```json
{
  "WHATSAPP_DELAY_SECONDS": 60,
  "WHATSAPP_DELAY_BETWEEN_NUMBERS": 5
}
```

- `WHATSAPP_DELAY_SECONDS`: Delay after all WhatsApp messages for a customer (default: 60 seconds)
- `WHATSAPP_DELAY_BETWEEN_NUMBERS`: Delay between multiple numbers for the same customer (default: 5 seconds)

---

## ⚠️ **Important Notes:**

1. **Separate Messages:** Each mobile number receives its own separate WhatsApp message (not a group message)
2. **Validation:** Invalid phone numbers are skipped with a warning
3. **Backward Compatible:** Single mobile numbers still work as before
4. **Rate Limiting:** Delays are automatically added to prevent Meta rate limiting (Error 63049/131049)
5. **Partial Success:** If some numbers succeed and others fail, the system reports partial success

---

## 🧪 **Testing:**

After updating `master_contacts.csv` with comma-separated mobile numbers:

1. **Run the reminder:**
   ```bash
   python main.py
   ```

2. **Check output:**
   ```
   Processing customer 1/10: CYGEN CERAMIC LLP
     Phones: +917574033338, +919909958153 (2 numbers)
     → Sending WhatsApp to +917574033338 (1/2)
     → Sending WhatsApp to +919909958153 (2/2)
   ```

3. **Verify delivery:**
   - Check Twilio dashboard for delivery status
   - Use `check_monday_complete_delivery.py` to verify all numbers received messages

---

## 🔍 **Troubleshooting:**

### **Issue: Some numbers not receiving messages**

1. **Check phone number format:** Ensure numbers are valid (10 digits for India, or include country code)
2. **Check Twilio logs:** Verify messages were sent to all numbers
3. **Check rate limiting:** If Error 63049/131049 appears, the system automatically waits 10 minutes

### **Issue: Numbers not being split**

1. **Check CSV format:** Ensure mobile numbers are in quotes if they contain commas: `"7574033338, 9909958153"`
2. **Check for typos:** Verify no extra spaces or special characters

---

## 📋 **Summary:**

- ✅ Multiple mobile numbers supported (comma-separated)
- ✅ Automatic phone number formatting
- ✅ Separate WhatsApp message per number
- ✅ Configurable delays to prevent rate limiting
- ✅ Partial success tracking
- ✅ Backward compatible with single numbers

---

**Last Updated:** 2026-02-02
**Fixed Issue:** CYGEN CERAMIC LLP numbers (7574033338, 9909958153) were not receiving messages


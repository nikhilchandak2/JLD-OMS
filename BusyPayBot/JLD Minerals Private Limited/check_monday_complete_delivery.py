"""Comprehensive check of all WhatsApp messages that should have been sent on Monday
and verify delivery status for all numbers."""

import json
import csv
from datetime import datetime, timezone, timedelta
from twilio.rest import Client


def load_config():
    with open("config.json", "r") as f:
        return json.load(f)


def load_master_contacts():
    """Load master contacts CSV and return dict mapping customer+email to mobile numbers."""
    contacts = {}
    with open("master_contacts.csv", "r", encoding="utf-8") as f:
        reader = csv.DictReader(f)
        for row in reader:
            customer = row.get("customer_name", "").strip()
            email = row.get("email", "").strip()
            mobile = row.get("mobile", "").strip()
            
            if customer:
                key = f"{customer}|{email}"
                # Handle multiple mobile numbers (comma-separated)
                if mobile:
                    # Split by comma and clean up
                    numbers = [n.strip() for n in mobile.split(",") if n.strip()]
                    contacts[key] = numbers
                else:
                    contacts[key] = []
    return contacts


def load_reminder_history():
    """Load reminder history to see which customers were sent reminders on Monday."""
    with open("reminder_history.json", "r") as f:
        return json.load(f)


def normalize_phone(phone):
    """Normalize phone number for comparison."""
    # Remove whatsapp: prefix, spaces, dashes
    phone = phone.replace("whatsapp:", "").replace(" ", "").replace("-", "")
    # Add +91 if it's a 10-digit number
    if len(phone) == 10 and phone.isdigit():
        return f"+91{phone}"
    # If it already has country code, return as is
    if phone.startswith("+91"):
        return phone
    return phone


def main():
    config = load_config()
    client = Client(config["TWILIO_ACCOUNT_SID"], config["TWILIO_AUTH_TOKEN"])
    
    # Target date: Monday (India time)
    target_date = datetime(2026, 2, 9).date()  # 2026-02-09 (Monday)
    ist = timezone(timedelta(hours=5, minutes=30))
    
    print("=" * 70)
    print(f"COMPREHENSIVE MONDAY DELIVERY CHECK - {target_date} (IST)")
    print("=" * 70)
    
    # Load data
    master_contacts = load_master_contacts()
    reminder_history = load_reminder_history()
    
    # Find customers sent reminders on Monday
    monday_customers = []
    for customer_key, data in reminder_history.items():
        last_sent = data.get("last_sent")
        if last_sent:
            try:
                sent_date = datetime.fromisoformat(last_sent).date()
                if sent_date == target_date:
                    monday_customers.append(customer_key)
            except:
                pass
    
    print(f"\nCustomers sent reminders on Monday: {len(monday_customers)}")
    
    # Get expected phone numbers
    expected_numbers = set()
    customer_to_numbers = {}
    
    for customer_key in monday_customers:
        numbers = master_contacts.get(customer_key, [])
        normalized_numbers = [normalize_phone(n) for n in numbers if n]
        if normalized_numbers:
            customer_to_numbers[customer_key] = normalized_numbers
            expected_numbers.update(normalized_numbers)
    
    print(f"Expected phone numbers to receive messages: {len(expected_numbers)}")
    
    # Fetch all messages sent on Monday
    messages = client.messages.list(
        from_=config["TWILIO_WHATSAPP_FROM"],
        limit=1000,
    )
    
    # Filter messages sent on Monday
    monday_messages = {}
    for msg in messages:
        if not msg.date_sent:
            continue
        sent_time_utc = msg.date_sent
        sent_time_ist = sent_time_utc.astimezone(ist)
        if sent_time_ist.date() != target_date:
            continue
        
        phone = normalize_phone(msg.to)
        if phone not in monday_messages:
            monday_messages[phone] = []
        monday_messages[phone].append({
            "time": sent_time_ist,
            "status": (msg.status or "").lower(),
            "sid": msg.sid
        })
    
    print(f"Actual messages sent on Monday: {len(monday_messages)} unique numbers\n")
    
    # Compare expected vs actual
    print("=" * 70)
    print("EXPECTED vs ACTUAL - BY CUSTOMER:")
    print("=" * 70)
    
    missing_numbers = set()
    delivered_numbers = set()
    undelivered_numbers = set()
    read_numbers = set()
    
    for customer_key in sorted(monday_customers):
        numbers = customer_to_numbers.get(customer_key, [])
        customer_name = customer_key.split("|")[0]
        
        print(f"\n{customer_name}:")
        if not numbers:
            print("  [NO MOBILE NUMBERS IN MASTER CONTACTS]")
            continue
        
        for num in numbers:
            if num not in monday_messages:
                print(f"  {num}: [NOT SENT]")
                missing_numbers.add(num)
            else:
                latest = max(monday_messages[num], key=lambda x: x["time"])
                status = latest["status"]
                if status == "delivered":
                    print(f"  {num}: [DELIVERED] at {latest['time'].strftime('%H:%M:%S')}")
                    delivered_numbers.add(num)
                elif status == "read":
                    print(f"  {num}: [READ] at {latest['time'].strftime('%H:%M:%S')}")
                    read_numbers.add(num)
                elif status == "undelivered":
                    print(f"  {num}: [UNDELIVERED] at {latest['time'].strftime('%H:%M:%S')}")
                    undelivered_numbers.add(num)
                else:
                    print(f"  {num}: [{status.upper()}] at {latest['time'].strftime('%H:%M:%S')}")
    
    # Summary
    print("\n" + "=" * 70)
    print("SUMMARY:")
    print("=" * 70)
    print(f"Expected numbers: {len(expected_numbers)}")
    print(f"Successfully delivered (delivered + read): {len(delivered_numbers) + len(read_numbers)}")
    print(f"  - Delivered: {len(delivered_numbers)}")
    print(f"  - Read: {len(read_numbers)}")
    print(f"Undelivered: {len(undelivered_numbers)}")
    print(f"NOT SENT (missing from Twilio): {len(missing_numbers)}")
    
    if missing_numbers:
        print(f"\nMISSING NUMBERS (not sent at all):")
        for num in sorted(missing_numbers):
            print(f"  - {num}")
    
    if undelivered_numbers:
        print(f"\nUNDELIVERED NUMBERS:")
        for num in sorted(undelivered_numbers):
            print(f"  - {num}")
    
    print("\n" + "=" * 70)


if __name__ == "__main__":
    main()


"""Check detailed error information for undelivered WhatsApp messages"""

import json
from datetime import datetime, timezone, timedelta
from twilio.rest import Client


def load_config():
    with open("config.json", "r") as f:
        return json.load(f)


def main():
    config = load_config()
    client = Client(config["TWILIO_ACCOUNT_SID"], config["TWILIO_AUTH_TOKEN"])
    
    # Target date: February 9, 2026
    target_date = datetime(2026, 2, 9).date()
    ist = timezone(timedelta(hours=5, minutes=30))
    
    print("=" * 70)
    print(f"UNDELIVERED MESSAGES ANALYSIS - {target_date} (IST)")
    print("=" * 70)
    
    # Fetch messages sent on the target date
    messages = client.messages.list(
        from_=config["TWILIO_WHATSAPP_FROM"],
        limit=1000,
    )
    
    undelivered_messages = []
    
    for msg in messages:
        if not msg.date_sent:
            continue
        
        sent_time_utc = msg.date_sent
        sent_time_ist = sent_time_utc.astimezone(ist)
        
        if sent_time_ist.date() != target_date:
            continue
        
        status = (msg.status or "").lower()
        if status in ["undelivered", "failed"]:
            phone = msg.to.replace("whatsapp:", "")
            undelivered_messages.append({
                "phone": phone,
                "status": status,
                "error_code": getattr(msg, 'error_code', None),
                "error_message": getattr(msg, 'error_message', None),
                "sid": msg.sid,
                "time": sent_time_ist,
                "date_updated": msg.date_updated
            })
    
    if not undelivered_messages:
        print("\nNo undelivered messages found for this date.")
        return
    
    print(f"\nFound {len(undelivered_messages)} undelivered messages:\n")
    
    # Group by error code
    error_groups = {}
    for msg in undelivered_messages:
        error_code = msg['error_code'] or "UNKNOWN"
        if error_code not in error_groups:
            error_groups[error_code] = []
        error_groups[error_code].append(msg)
    
    # Display by error code
    for error_code, msgs in sorted(error_groups.items()):
        print("=" * 70)
        print(f"ERROR CODE: {error_code}")
        print("=" * 70)
        
        # Get error description
        error_descriptions = {
            "30008": "Unknown destination handset - The destination number is not a valid WhatsApp number or is not registered on WhatsApp",
            "63016": "Invalid recipient - The recipient's phone number is not valid",
            "63007": "Unsubscribed recipient - The recipient has opted out of receiving messages",
            "63019": "Message expired - The message could not be delivered within the validity period",
            "63029": "Invalid phone number format",
            "63049": "Rate limit exceeded - Too many messages sent too quickly",
            "131047": "Invalid recipient - Phone number not registered on WhatsApp",
            "131048": "Recipient opted out - User has blocked or unsubscribed",
            "131051": "Message expired",
            "131052": "Invalid phone number",
        }
        
        description = error_descriptions.get(str(error_code), "Unknown error code")
        print(f"Description: {description}\n")
        
        for msg in msgs:
            print(f"Phone: {msg['phone']}")
            print(f"Status: {msg['status'].upper()}")
            print(f"Time: {msg['time'].strftime('%H:%M:%S')} IST")
            print(f"SID: {msg['sid']}")
            if msg['error_message']:
                print(f"Error Message: {msg['error_message']}")
            print()
    
    # Summary
    print("=" * 70)
    print("SUMMARY")
    print("=" * 70)
    print(f"Total undelivered: {len(undelivered_messages)}")
    print(f"Unique error codes: {len(error_groups)}")
    print("\nError Code Breakdown:")
    for error_code, msgs in sorted(error_groups.items()):
        print(f"  {error_code}: {len(msgs)} message(s)")
    
    print("\n" + "=" * 70)
    print("RECOMMENDATIONS")
    print("=" * 70)
    
    # Provide recommendations based on error codes
    if "30008" in error_groups or "131047" in error_groups:
        print("• Phone numbers may not be registered on WhatsApp")
        print("  → Verify numbers are active WhatsApp accounts")
        print("  → Ask customers to confirm their WhatsApp numbers")
    
    if "63007" in error_groups or "131048" in error_groups:
        print("• Recipients have opted out or blocked your number")
        print("  → Contact customers to re-subscribe")
        print("  → Remove from contact list if they don't want messages")
    
    if "63019" in error_groups or "131051" in error_groups:
        print("• Messages expired before delivery")
        print("  → Check network connectivity")
        print("  → Verify Twilio account status")
    
    if "63029" in error_groups or "131052" in error_groups:
        print("• Invalid phone number format")
        print("  → Verify phone numbers in master_contacts.csv")
        print("  → Ensure numbers include country code (+91 for India)")
    
    if "63049" in error_groups:
        print("• Rate limiting detected")
        print("  → Increase delays between messages")
        print("  → Reduce number of messages per hour")
    
    print("\n" + "=" * 70)


if __name__ == "__main__":
    main()


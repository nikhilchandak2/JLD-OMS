"""Check latest WhatsApp delivery status - just ran reminder"""
import json
from twilio.rest import Client
from datetime import datetime, timedelta, timezone

# IST = UTC+5:30
IST = timezone(timedelta(hours=5, minutes=30))

def to_ist_str(dt):
    """Convert datetime to IST and return formatted string."""
    if not dt:
        return 'N/A'
    # Twilio returns UTC naive datetime
    if dt.tzinfo is None:
        dt = dt.replace(tzinfo=timezone.utc)
    ist_dt = dt.astimezone(IST)
    return ist_dt.strftime('%Y-%m-%d %H:%M:%S IST')

def to_ist_time_str(dt):
    """Convert datetime to IST time only (HH:MM:SS IST)."""
    if not dt:
        return 'N/A'
    if dt.tzinfo is None:
        dt = dt.replace(tzinfo=timezone.utc)
    ist_dt = dt.astimezone(IST)
    return ist_dt.strftime('%H:%M:%S IST')

def load_config():
    with open('config.json', 'r') as f:
        return json.load(f)

config = load_config()
client = Client(config['TWILIO_ACCOUNT_SID'], config['TWILIO_AUTH_TOKEN'])

print("=" * 70)
print("LATEST WHATSAPP DELIVERY STATUS - JLD MINERALS PRIVATE LIMITED")
print("=" * 70)

# Get most recent messages (last 100 to catch latest run)
messages = client.messages.list(
    limit=100,
    from_=config['TWILIO_WHATSAPP_FROM']
)

if not messages:
    print("\n❌ No WhatsApp messages found")
else:
    # Sort by date (most recent first)
    sorted_messages = sorted(messages, key=lambda x: x.date_sent if x.date_sent else datetime.min, reverse=True)
    
    # Get messages from last 1 hour (very recent run)
    cutoff_time = datetime.now() - timedelta(hours=1)
    recent_messages = []
    for msg in sorted_messages:
        if msg.date_sent:
            msg_time = msg.date_sent.replace(tzinfo=None) if hasattr(msg.date_sent, 'replace') else msg.date_sent
            if msg_time >= cutoff_time:
                recent_messages.append(msg)
    
    if not recent_messages:
        # If no messages in last hour, get the 30 most recent
        recent_messages = sorted_messages[:30]
        print(f"\n📅 Showing 30 most recent messages (no messages in last 1 hour)")
        print(f"   Latest message time: {to_ist_str(sorted_messages[0].date_sent)}")
    else:
        print(f"\n📅 Messages from last 1 hour: {len(recent_messages)}")
        if recent_messages:
            print(f"   Latest message time: {to_ist_str(recent_messages[0].date_sent)}")
    
    print("-" * 70)
    
    # Group by status
    delivered = []
    undelivered = []
    
    for msg in recent_messages:
        status = msg.status.lower()
        if status == 'delivered':
            delivered.append(msg)
        elif status == 'undelivered':
            undelivered.append(msg)
    
    # Get unique phone numbers for delivered
    delivered_numbers = {}
    for msg in delivered:
        phone = msg.to.replace('whatsapp:', '')
        if phone not in delivered_numbers:
            delivered_numbers[phone] = msg
    
    # Summary
    print(f"\n📊 DELIVERY SUMMARY:")
    print(f"   ✅ Delivered: {len(delivered)} messages to {len(delivered_numbers)} unique numbers")
    print(f"   ❌ Undelivered: {len(undelivered)}")
    
    if delivered_numbers:
        print(f"\n✅ WHATSAPP MESSAGES DELIVERED TO {len(delivered_numbers)} NUMBERS:")
        print("=" * 70)
        for i, (phone, msg) in enumerate(sorted(delivered_numbers.items(), 
                                                 key=lambda x: x[1].date_sent if x[1].date_sent else datetime.min, 
                                                 reverse=True), 1):
            time_str = to_ist_time_str(msg.date_sent)
            print(f"   {i}. {phone} (Delivered at {time_str})")
        print("=" * 70)
    else:
        print("\n❌ No messages delivered yet (may still be processing)")
    
    if undelivered:
        print(f"\n❌ UNDELIVERED MESSAGES ({len(undelivered)}):")
        print("-" * 70)
        undelivered_numbers = set()
        for msg in undelivered:
            phone = msg.to.replace('whatsapp:', '')
            undelivered_numbers.add(phone)
        
        for phone in sorted(undelivered_numbers):
            error_code = None
            for msg in undelivered:
                if msg.to.replace('whatsapp:', '') == phone:
                    if hasattr(msg, 'error_code') and msg.error_code:
                        error_code = msg.error_code
                        break
            print(f"   📱 {phone} (Error: {error_code if error_code else 'Unknown'})")

print("\n" + "=" * 70)
print("💡 For complete details, check the delivery report PDF")
print(f"   Location: output/delivery_report_*.pdf")
print("=" * 70)





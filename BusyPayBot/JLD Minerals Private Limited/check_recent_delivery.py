"""Check most recent WhatsApp delivery status"""
import json
from twilio.rest import Client
from datetime import datetime, timedelta, timezone

# IST = UTC+5:30
IST = timezone(timedelta(hours=5, minutes=30))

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
print("MOST RECENT WHATSAPP DELIVERY STATUS")
print("=" * 70)

# Get most recent messages (last 50)
messages = client.messages.list(
    limit=50,
    from_=config['TWILIO_WHATSAPP_FROM']
)

if not messages:
    print("\n❌ No WhatsApp messages found")
else:
    # Sort by date (most recent first)
    sorted_messages = sorted(messages, key=lambda x: x.date_sent if x.date_sent else datetime.min, reverse=True)
    
    # Get messages from last 3 hours (most recent run)
    cutoff_time = datetime.now() - timedelta(hours=3)
    recent_messages = []
    for msg in sorted_messages:
        if msg.date_sent:
            msg_time = msg.date_sent.replace(tzinfo=None) if hasattr(msg.date_sent, 'replace') else msg.date_sent
            if msg_time >= cutoff_time:
                recent_messages.append(msg)
    
    if not recent_messages:
        # If no messages in last 3 hours, get the 20 most recent
        recent_messages = sorted_messages[:20]
        print(f"\n📅 Showing 20 most recent messages (no messages in last 3 hours)")
    else:
        print(f"\n📅 Messages from last 3 hours: {len(recent_messages)}")
    
    print("-" * 70)
    
    # Group by status
    delivered = []
    undelivered = []
    failed = []
    queued = []
    sent = []
    
    for msg in recent_messages:
        status = msg.status.lower()
        if status == 'delivered':
            delivered.append(msg)
        elif status == 'undelivered':
            undelivered.append(msg)
        elif status == 'failed':
            failed.append(msg)
        elif status == 'queued':
            queued.append(msg)
        elif status == 'sent':
            sent.append(msg)
    
    # Get unique phone numbers for delivered
    delivered_numbers = set()
    for msg in delivered:
        phone = msg.to.replace('whatsapp:', '')
        delivered_numbers.add(phone)
    
    # Summary
    print(f"\n📊 DELIVERY SUMMARY:")
    print(f"   ✅ Delivered: {len(delivered)} messages to {len(delivered_numbers)} unique numbers")
    print(f"   ❌ Undelivered: {len(undelivered)}")
    print(f"   ⏳ Queued: {len(queued)}")
    print(f"   📤 Sent: {len(sent)}")
    print(f"   ⚠️  Failed: {len(failed)}")
    
    if delivered_numbers:
        print(f"\n✅ SUCCESSFULLY DELIVERED TO {len(delivered_numbers)} NUMBERS:")
        print("-" * 70)
        for i, phone in enumerate(sorted(delivered_numbers), 1):
            # Find the most recent delivered message for this number
            latest_msg = None
            for msg in delivered:
                if msg.to.replace('whatsapp:', '') == phone:
                    if not latest_msg or (msg.date_sent and latest_msg.date_sent and msg.date_sent > latest_msg.date_sent):
                        latest_msg = msg
            
            time_str = to_ist_time_str(latest_msg.date_sent if latest_msg else None)
            print(f"   {i}. {phone} (Delivered at {time_str})")
    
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
print("💡 Check delivery report PDF for complete details")
print(f"   Location: output/delivery_report_*.pdf")
print("=" * 70)





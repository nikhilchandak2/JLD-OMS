"""Check WhatsApp message delivery status for recent messages"""
import json
from twilio.rest import Client
from datetime import datetime, timedelta

def load_config():
    with open('config.json', 'r') as f:
        return json.load(f)

config = load_config()
client = Client(config['TWILIO_ACCOUNT_SID'], config['TWILIO_AUTH_TOKEN'])

print("=" * 70)
print("WHATSAPP MESSAGE DELIVERY STATUS CHECK")
print("=" * 70)
print(f"\n📅 Checking most recent messages...")
print(f"📤 From: {config['TWILIO_WHATSAPP_FROM']}")
print("-" * 70)

# Get most recent messages (last 50)
messages = client.messages.list(
    limit=50,
    from_=config['TWILIO_WHATSAPP_FROM']
)

if not messages:
    print("\n❌ No WhatsApp messages found")
else:
    # Get the most recent messages (sorted by date)
    recent_messages = sorted(messages, key=lambda x: x.date_sent if x.date_sent else datetime.min, reverse=True)[:30]
    
    if not recent_messages:
        print(f"\n❌ No messages found in last 24 hours")
        print(f"   (Found {len(messages)} older messages)")
    else:
        print(f"\n✅ Found {len(recent_messages)} WhatsApp message(s) in last 24 hours\n")
        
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
        
        # Summary
        print("📊 DELIVERY SUMMARY:")
        print(f"   ✅ Delivered: {len(delivered)}")
        print(f"   ⏳ Queued: {len(queued)}")
        print(f"   📤 Sent: {len(sent)}")
        print(f"   ❌ Undelivered: {len(undelivered)}")
        print(f"   ⚠️  Failed: {len(failed)}")
        
        # Show delivered messages
        if delivered:
            print(f"\n✅ DELIVERED MESSAGES ({len(delivered)}):")
            print("-" * 70)
            for msg in delivered[:10]:  # Show first 10
                phone = msg.to.replace('whatsapp:', '')
                print(f"   📱 {phone}")
                print(f"      Status: {msg.status}")
                print(f"      Time: {msg.date_sent.strftime('%Y-%m-%d %H:%M:%S') if msg.date_sent else 'N/A'}")
                print(f"      SID: {msg.sid}")
                print()
        
        # Show undelivered messages with errors
        if undelivered:
            print(f"\n❌ UNDELIVERED MESSAGES ({len(undelivered)}):")
            print("-" * 70)
            for msg in undelivered[:10]:  # Show first 10
                phone = msg.to.replace('whatsapp:', '')
                print(f"   📱 {phone}")
                print(f"      Status: {msg.status}")
                error_code = msg.error_code if hasattr(msg, 'error_code') else None
                error_msg = msg.error_message if hasattr(msg, 'error_message') else None
                if error_code:
                    print(f"      Error Code: {error_code}")
                if error_msg:
                    print(f"      Error: {error_msg}")
                print(f"      Time: {msg.date_sent.strftime('%Y-%m-%d %H:%M:%S') if msg.date_sent else 'N/A'}")
                print(f"      SID: {msg.sid}")
                print()
        
        # Show queued/sent messages
        if queued or sent:
            print(f"\n⏳ PENDING MESSAGES ({len(queued) + len(sent)}):")
            print("-" * 70)
            for msg in (queued + sent)[:5]:  # Show first 5
                phone = msg.to.replace('whatsapp:', '')
                print(f"   📱 {phone}")
                print(f"      Status: {msg.status}")
                print(f"      Time: {msg.date_sent.strftime('%Y-%m-%d %H:%M:%S') if msg.date_sent else 'N/A'}")
                print()

print("\n" + "=" * 70)
print("💡 TIP: Check the delivery report PDF for detailed status")
print(f"   Location: output/delivery_report_*.pdf")
print("=" * 70)


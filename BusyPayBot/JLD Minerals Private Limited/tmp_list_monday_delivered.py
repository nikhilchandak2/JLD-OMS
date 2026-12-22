"""Temporary helper to list all WhatsApp numbers with delivered status
for a specific date (in India Standard Time) for JLD Minerals Private Limited."""

import json
from datetime import datetime, timezone, timedelta
from twilio.rest import Client


def load_config():
    with open("config.json", "r") as f:
        return json.load(f)


def main():
    config = load_config()
    client = Client(config["TWILIO_ACCOUNT_SID"], config["TWILIO_AUTH_TOKEN"])

    # Target date: Monday run (India time)
    target_date = datetime(2026, 2, 9).date()  # 2026-02-09 (Monday)
    ist = timezone(timedelta(hours=5, minutes=30))

    print("=" * 70)
    print(f"Listing delivered WhatsApp messages for {target_date} (IST)")
    print("=" * 70)

    # Fetch a generous number of recent messages to cover the day
    messages = client.messages.list(
        from_=config["TWILIO_WHATSAPP_FROM"],
        limit=1000,
    )

    all_messages = {}  # All messages sent on Monday
    delivered_numbers = {}

    for msg in messages:
        if not msg.date_sent:
            continue

        # Convert Twilio UTC time to IST
        sent_time_utc = msg.date_sent
        sent_time_ist = sent_time_utc.astimezone(ist)

        if sent_time_ist.date() != target_date:
            continue

        phone = msg.to.replace("whatsapp:", "")
        status = (msg.status or "").lower()

        # Track all messages sent on Monday
        if phone not in all_messages:
            all_messages[phone] = []
        all_messages[phone].append({
            "time": sent_time_ist,
            "status": status,
            "sid": msg.sid
        })

        # Track delivered messages (including "read" which means delivered + read)
        if status in ["delivered", "read"]:
            existing = delivered_numbers.get(phone)
            if not existing or sent_time_ist > existing["time"]:
                delivered_numbers[phone] = {"time": sent_time_ist, "status": status, "sid": msg.sid}

    print(f"\nTotal messages sent on {target_date} (IST): {len(all_messages)} unique numbers")
    print(f"Successfully delivered messages (delivered + read): {len(delivered_numbers)} unique numbers\n")

    if all_messages:
        print("=" * 70)
        print("ALL MESSAGES SENT ON MONDAY (with current status):")
        print("=" * 70)
        for i, (phone, msgs) in enumerate(
            sorted(all_messages.items(), key=lambda x: x[1][0]["time"]), 1
        ):
            latest = max(msgs, key=lambda x: x["time"])
            status_icon = "[DELIVERED]" if latest["status"] == "delivered" else "[READ/DELIVERED]" if latest["status"] == "read" else f"[{latest['status'].upper()}]"
            print(f" {i:2}. {phone} {status_icon} (Sent at {latest['time'].strftime('%H:%M:%S')} IST)")

    if delivered_numbers:
        print("\n" + "=" * 70)
        print("SUCCESSFULLY DELIVERED MESSAGES (Delivered + Read):")
        print("=" * 70)
        for i, (phone, info) in enumerate(
            sorted(delivered_numbers.items(), key=lambda x: x[1]["time"]), 1
        ):
            status_text = "Read" if info.get("status") == "read" else "Delivered"
            print(f" {i:2}. {phone} ({status_text} at {info['time'].strftime('%H:%M:%S')} IST, SID={info['sid']})")
    else:
        print(f"\nNo delivered messages found for {target_date} (IST).")


if __name__ == "__main__":
    main()



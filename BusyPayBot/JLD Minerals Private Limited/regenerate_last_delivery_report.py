#!/usr/bin/env python3
"""
Rebuild delivery report PDF for the last reminder run day in reminder_history.json.
Uses the same rules as main.py (respects WHATSAPP_ENABLED and company Twilio filters).
"""
import json
import os
from datetime import datetime, timedelta, timezone

from delivery_report_generator import (
    fetch_whatsapp_delivery_status,
    generate_delivery_report,
    whatsapp_reminders_enabled,
    _read_config_json,
    _empty_whatsapp_delivery,
)

IST = timezone(timedelta(hours=5, minutes=30))


def _latest_run_day():
    with open("reminder_history.json", encoding="utf-8") as f:
        hist = json.load(f)
    latest_dt = None
    for val in hist.values():
        last = val.get("last_sent")
        if not last:
            continue
        dt = datetime.fromisoformat(last)
        if latest_dt is None or dt > latest_dt:
            latest_dt = dt
    if not latest_dt:
        raise SystemExit("reminder_history.json has no last_sent timestamps")
    return latest_dt.date(), latest_dt


def _sent_on_day(day):
    with open("reminder_history.json", encoding="utf-8") as f:
        hist = json.load(f)
    rows = []
    for key, val in hist.items():
        last = val.get("last_sent")
        if not last:
            continue
        dt = datetime.fromisoformat(last)
        if dt.date() != day:
            continue
        if "|" in key:
            name, email = key.split("|", 1)
        else:
            name, email = key, ""
        rows.append({"name": name.strip(), "email": email.strip(), "dt": dt})
    rows.sort(key=lambda r: r["dt"])
    return rows


def _phones_for_customer(name):
    try:
        from invoice_csv_reader import load_master_contacts

        contacts = load_master_contacts("master_contacts.csv")
    except Exception:
        return []
    name_u = name.upper()
    for c in contacts.values():
        if (c.get("customer_name") or "").upper() == name_u:
            mobiles = list(c.get("mobile_list") or [])
            if not mobiles and c.get("mobile"):
                mobiles = [c["mobile"]]
            return [m.strip() for m in mobiles if m and str(m).strip()]
    return []


def main():
    config = _read_config_json()
    wa_on = whatsapp_reminders_enabled(config)

    day, latest_dt = _latest_run_day()
    sent_rows = _sent_on_day(day)
    if not sent_rows:
        raise SystemExit(f"No reminder_history entries for run day {day}")

    run_times = [r["dt"] for r in sent_rows]
    run_start = min(run_times) - timedelta(minutes=15)
    run_end = max(run_times) + timedelta(hours=2)
    if run_start.tzinfo is None:
        run_start = run_start.replace(tzinfo=IST)
    if run_end.tzinfo is None:
        run_end = run_end.replace(tzinfo=IST)

    print(f"Regenerating report for run day {day} ({len(sent_rows)} email reminders logged)")
    print(f"Latest last_sent: {latest_dt.isoformat()}")
    print(f"WhatsApp enabled: {wa_on}")

    phone_to_customer = {}
    successful = []
    email_messages = []

    for row in sent_rows:
        name = row["name"]
        email = row["email"]
        phones = _phones_for_customer(name) if wa_on else []
        if wa_on:
            for p in phones:
                phone_to_customer[p] = name
        successful.append(
            {
                "customer": name,
                "phones": phones,
                "emails": [email] if email else [],
                "whatsapp_status": "disabled" if not wa_on else "not_sent",
                "email_status": "sent",
            }
        )
        if email:
            email_messages.append(
                {
                    "customer_name": name,
                    "email": email,
                    "status": "sent",
                    "error": "",
                    "time_ist": row["dt"].strftime("%H:%M:%S"),
                }
            )

    if wa_on and phone_to_customer:
        wa = fetch_whatsapp_delivery_status(
            since=run_start,
            until=run_end,
            run_phone_to_customer=phone_to_customer,
        )
    elif wa_on:
        wa = fetch_whatsapp_delivery_status(since=run_start, until=run_end)
    else:
        wa = _empty_whatsapp_delivery(
            "WhatsApp reminders are disabled in config.json (WHATSAPP_ENABLED=false)."
        )

    delivery_data = {
        "total_customers": len(sent_rows),
        "successful": successful,
        "failed": [],
        "skipped": [],
        "timestamp": datetime.now(),
        "phone_to_customer": phone_to_customer,
        "email_delivery": {"messages": email_messages},
        "whatsapp_delivery": wa,
    }

    path = generate_delivery_report(delivery_data)
    if path:
        print(f"OK: {os.path.abspath(path)}")
    else:
        raise SystemExit("Report generation failed")


if __name__ == "__main__":
    main()

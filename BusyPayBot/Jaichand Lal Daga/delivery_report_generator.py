#!/usr/bin/env python3
"""
Delivery Status Report Generator
Generates detailed PDF report of WhatsApp and Email delivery status
Matches the brand design of payment reminder PDFs
Includes actual Twilio WhatsApp delivery receipts (delivered/read/undelivered).
"""

import os
import json
import re
from datetime import datetime, timedelta, timezone
from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.platypus import SimpleDocTemplate, Table, TableStyle, Paragraph, Spacer, KeepTogether, PageBreak
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.units import inch
from reportlab.lib.enums import TA_CENTER, TA_LEFT, TA_RIGHT
from company_config_loader import get_company_config

# Brand Colors (can be overridden by company config)
BRAND_COLOR = colors.HexColor('#2b235e')
CONTRAST_COLOR = colors.HexColor('#e8e5f2')
SUCCESS_COLOR = colors.HexColor('#2e7d32')  # Green for success
ERROR_COLOR = colors.HexColor('#c62828')    # Red for errors
TEXT_COLOR = colors.HexColor('#333333')

IST = timezone(timedelta(hours=5, minutes=30))


def _read_config_json():
    try:
        with open('config.json', 'r', encoding='utf-8') as f:
            return json.load(f)
    except Exception:
        return {}


def whatsapp_reminders_enabled(config=None):
    cfg = config if config is not None else _read_config_json()
    return bool(cfg.get('WHATSAPP_ENABLED', True))


def _empty_whatsapp_delivery(note):
    return {
        'messages': [],
        'summary': {
            'total': 0,
            'delivered': 0,
            'read': 0,
            'sent': 0,
            'undelivered': 0,
            'failed': 0,
            'queued': 0,
            'success_unique': 0,
            'failed_unique': 0,
        },
        'window_label': 'N/A',
        'fetched_at': datetime.now(IST).strftime('%Y-%m-%d %H:%M:%S IST'),
        'error': None,
        'note': note,
        'disabled': True,
    }


def _to_ist(dt):
    """Convert Twilio datetime to IST-aware datetime."""
    if not dt:
        return None
    if dt.tzinfo is None:
        dt = dt.replace(tzinfo=timezone.utc)
    return dt.astimezone(IST)


def fetch_whatsapp_delivery_status(hours_back=None, since=None, until=None, run_phone_to_customer=None):
    """
    Fetch actual WhatsApp delivery status from Twilio for today's run.

    Args:
        hours_back: Look back this many hours from now (optional).
        since: datetime to start from (optional). Defaults to start of today IST.
        until: end of window (IST). Defaults to now + 5 minutes.
        run_phone_to_customer: phones attempted this run (filters shared Twilio number).

    Returns:
        dict with messages, summary, window_label, fetched_at, and optional error.
    """
    result = {
        'messages': [],
        'summary': {},
        'window_label': '',
        'fetched_at': datetime.now(IST).strftime('%Y-%m-%d %H:%M:%S IST'),
        'error': None,
        'note': None,
        'disabled': False,
    }

    try:
        config = _read_config_json()
    except Exception as e:
        result['error'] = f'Could not load config.json: {e}'
        return result

    if not whatsapp_reminders_enabled(config):
        empty = _empty_whatsapp_delivery(
            'WhatsApp reminders are disabled in config.json (WHATSAPP_ENABLED=false). '
            'No WhatsApp messages were sent for this company.'
        )
        empty['window_label'] = result['window_label']
        return empty

    try:
        from twilio.rest import Client
    except ImportError:
        result['error'] = 'twilio package not installed'
        return result

    account_sid = config.get('TWILIO_ACCOUNT_SID')
    auth_token = config.get('TWILIO_AUTH_TOKEN')
    from_whatsapp = config.get('TWILIO_WHATSAPP_FROM')

    if not all([account_sid, auth_token, from_whatsapp]):
        result['error'] = 'Twilio credentials missing in config.json'
        return result

    now_ist = datetime.now(IST)
    if since is not None:
        if since.tzinfo is None:
            day_start = since.replace(tzinfo=IST)
        else:
            day_start = since.astimezone(IST)
    elif hours_back is not None:
        day_start = now_ist - timedelta(hours=hours_back)
    else:
        day_start = now_ist.replace(hour=0, minute=0, second=0, microsecond=0)

    if until is not None:
        if until.tzinfo is None:
            day_end = until.replace(tzinfo=IST)
        else:
            day_end = until.astimezone(IST)
    else:
        day_end = now_ist + timedelta(minutes=5)
    start_utc = day_start.astimezone(timezone.utc).replace(tzinfo=None)
    end_utc = day_end.astimezone(timezone.utc).replace(tzinfo=None)

    result['window_label'] = (
        f"{day_start.strftime('%Y-%m-%d %H:%M')} to "
        f"{day_end.strftime('%Y-%m-%d %H:%M')} IST"
    )

    try:
        client = Client(account_sid, auth_token)
        messages = client.messages.list(
            from_=from_whatsapp,
            date_sent_after=start_utc,
            date_sent_before=end_utc,
            limit=500,
        )
    except Exception as e:
        result['error'] = f'Twilio API error: {e}'
        return result

    window = []
    for msg in messages:
        ist = _to_ist(msg.date_sent or msg.date_created)
        if ist and day_start <= ist <= day_end:
            window.append(msg)

    window.sort(
        key=lambda m: (m.date_sent or m.date_created or datetime.min),
        reverse=True,
    )

    detailed = []

    for msg in window:
        status = (msg.status or '').lower()
        phone = (msg.to or '').replace('whatsapp:', '')
        ist = _to_ist(msg.date_sent or msg.date_created)
        # Extract customer name from template body: Dear *NAME*,
        body_name = ''
        body = msg.body or ''
        match = re.search(r'Dear\s+\*([^*]+)\*', body)
        if match:
            body_name = match.group(1).strip()
        detailed.append({
            'phone': phone,
            'status': status,
            'time_ist': ist.strftime('%H:%M:%S') if ist else 'N/A',
            'error_code': msg.error_code,
            'error_message': msg.error_message or '',
            'customer_name': body_name,
            'body_customer_name': body_name,
            'content_sid': getattr(msg, 'content_sid', None) or '',
        })

    detailed, summary = _filter_whatsapp_messages_for_company(
        detailed, config, run_phone_to_customer=run_phone_to_customer
    )

    result['messages'] = detailed
    result['summary'] = summary
    if run_phone_to_customer:
        result['note'] = (
            'Counts include only WhatsApp messages to numbers used in this reminder run '
            '(shared Twilio number filtered by company).'
        )
    else:
        result['note'] = (
            'Counts include only WhatsApp messages to numbers listed in master_contacts.csv '
            'for this company (shared Twilio number filtered).'
        )
    return result


def _normalize_phone(phone):
    """Normalize phone for matching (digits only, keep leading country sense)."""
    if not phone:
        return ""
    cleaned = str(phone).strip().replace(" ", "").replace("-", "")
    digits = "".join(ch for ch in cleaned if ch.isdigit())
    if len(digits) == 10:
        return "91" + digits
    if digits.startswith("0") and len(digits) == 11:
        return "91" + digits[1:]
    return digits


def _filter_whatsapp_messages_for_company(detailed, config, run_phone_to_customer=None):
    """Keep only Twilio rows for this company (not all sends on shared WhatsApp number)."""
    from collections import defaultdict

    company_phones = set(_load_phone_map_from_master_contacts().keys())
    template_sids = set()
    for key in ('TWILIO_WA_TEMPLATE_SID', 'TWILIO_WA_MEDIA_TEMPLATE_SID'):
        sid = config.get(key)
        if sid:
            template_sids.add(sid)

    run_keys = set()
    if run_phone_to_customer:
        for phone in run_phone_to_customer:
            key = _normalize_phone(phone)
            if key:
                run_keys.add(key)

    filtered = []
    by_status = defaultdict(list)
    for item in detailed:
        key = _normalize_phone(item.get('phone'))
        if run_keys:
            if key not in run_keys:
                continue
        elif company_phones and key not in company_phones:
            continue
        content_sid = item.get('content_sid') or ''
        if template_sids and content_sid and content_sid not in template_sids:
            continue
        filtered.append(item)
        by_status[(item.get('status') or '').lower()].append(item)

    ok_statuses = {'delivered', 'read', 'sent'}
    fail_statuses = {'failed', 'undelivered'}
    ok_phones = {
        _normalize_phone(m.get('phone'))
        for m in filtered
        if (m.get('status') or '').lower() in ok_statuses
    }
    fail_phones = {
        _normalize_phone(m.get('phone'))
        for m in filtered
        if (m.get('status') or '').lower() in fail_statuses
    }

    summary = {
        'total': len(filtered),
        'delivered': len(by_status.get('delivered', [])),
        'read': len(by_status.get('read', [])),
        'sent': len(by_status.get('sent', [])),
        'undelivered': len(by_status.get('undelivered', [])),
        'failed': len(by_status.get('failed', [])),
        'queued': len(by_status.get('queued', [])),
        'success_unique': len({p for p in ok_phones if p}),
        'failed_unique': len({p for p in fail_phones if p}),
    }
    return filtered, summary


def _load_phone_map_from_master_contacts():
    """Build phone -> customer name from master_contacts.csv if available."""
    phone_map = {}
    try:
        from invoice_csv_reader import load_master_contacts
        contacts = load_master_contacts("master_contacts.csv")
    except Exception:
        return phone_map

    for contact in contacts.values():
        name = contact.get("customer_name") or ""
        mobiles = contact.get("mobile_list") or []
        if not mobiles and contact.get("mobile"):
            mobiles = [contact.get("mobile")]
        for mobile in mobiles:
            key = _normalize_phone(mobile)
            if key and name:
                phone_map[key] = name
    return phone_map


def _build_phone_to_customer_map(delivery_data):
    """Merge phone->name from run data and master contacts."""
    phone_map = _load_phone_map_from_master_contacts()

    # Explicit map from this reminder run (preferred)
    for phone, name in (delivery_data.get("phone_to_customer") or {}).items():
        key = _normalize_phone(phone)
        if key and name:
            phone_map[key] = name

    # Also from successful/failed rows if phones were stored
    for section in ("successful", "failed"):
        for item in delivery_data.get(section, []) or []:
            name = item.get("customer") or ""
            # Skip if "customer" is actually a phone number
            if name and _normalize_phone(name) and len(_normalize_phone(name)) >= 10 and not any(
                ch.isalpha() for ch in name
            ):
                continue
            for phone in item.get("phones") or []:
                key = _normalize_phone(phone)
                if key and name:
                    phone_map[key] = name
    return phone_map


def _enrich_whatsapp_messages_with_names(delivery_data):
    """Attach customer_name onto each Twilio WhatsApp message row."""
    wa = delivery_data.get("whatsapp_delivery") or {}
    messages = wa.get("messages") or []
    if not messages:
        return
    phone_map = _build_phone_to_customer_map(delivery_data)
    for item in messages:
        key = _normalize_phone(item.get("phone"))
        # Prefer master/run mapping; fall back to name embedded in Twilio message body
        mapped = phone_map.get(key, "")
        body_name = item.get("body_customer_name") or ""
        item["customer_name"] = mapped or body_name or item.get("customer_name", "")




def _report_time_ist():
    return datetime.now(IST).strftime('%H:%M:%S')


def append_email_delivery_row(delivery_data, customer_name, email, status, error=''):
    """Add a row to the Email delivery report page."""
    em = delivery_data.setdefault('email_delivery', {'messages': []})
    em.setdefault('messages', []).append({
        'customer_name': customer_name,
        'email': email or '-',
        'status': status,
        'error': error or '',
        'time_ist': _report_time_ist(),
    })


def append_whatsapp_not_sent_row(delivery_data, customer_name, phone, reason):
    """Add a row for WhatsApp not sent (missing contact / not attempted)."""
    delivery_data.setdefault('whatsapp_not_sent', []).append({
        'customer_name': customer_name,
        'phone': phone or '-',
        'status': 'not_sent',
        'error': reason or 'Phone number not available',
        'time_ist': _report_time_ist(),
    })


def record_contact_missing_email(delivery_data, customer_name, reason='Email address not available'):
    append_email_delivery_row(delivery_data, customer_name, '-', 'skipped', reason)


def record_contact_missing_whatsapp(delivery_data, customer_name, reason='Phone number not available'):
    append_whatsapp_not_sent_row(delivery_data, customer_name, '-', reason)


def record_no_master_contact(delivery_data, customer_name):
    reason = 'No contact details available in master_contacts.csv'
    record_contact_missing_email(delivery_data, customer_name, reason)
    record_contact_missing_whatsapp(delivery_data, customer_name, reason)


def finalize_email_delivery(email_delivery):
    """Compute summary counts for email delivery page."""
    email_delivery = email_delivery or {
        'messages': [],
        'summary': {},
        'fetched_at': '',
        'note': 'SMTP accept status (sent/failed). Unlike WhatsApp, Gmail SMTP does not provide read/delivered receipts.',
    }
    messages = email_delivery.get('messages') or []
    sent = sum(1 for m in messages if (m.get('status') or '').lower() == 'sent')
    failed = sum(1 for m in messages if (m.get('status') or '').lower() in ('failed', 'undelivered', 'error'))
    skipped = sum(1 for m in messages if (m.get('status') or '').lower() in ('skipped', 'not_sent'))
    email_delivery['summary'] = {
        'total': len(messages),
        'sent': sent,
        'failed': failed,
        'skipped': skipped,
        'success_unique': len({m.get('email') for m in messages if (m.get('status') or '').lower() == 'sent'}),
        'failed_unique': len({m.get('email') for m in messages if (m.get('status') or '').lower() in ('failed', 'undelivered', 'error')}),
    }
    if not email_delivery.get('fetched_at'):
        email_delivery['fetched_at'] = datetime.now(IST).strftime('%Y-%m-%d %H:%M:%S IST')
    if not email_delivery.get('note'):
        email_delivery['note'] = (
            'SMTP accept status (sent/failed). Unlike WhatsApp, Gmail SMTP does not provide read/delivered receipts.'
        )
    return email_delivery


def _append_email_delivery_section(elements, delivery_data, styles, heading_style, cell_style):
    """Append Email delivery status on a separate page (name + email id + status)."""
    em = finalize_email_delivery(delivery_data.get('email_delivery'))
    delivery_data['email_delivery'] = em
    messages = em.get('messages') or []
    summary = em.get('summary') or {}

    note_style = ParagraphStyle(
        'EmailNote',
        parent=styles['Normal'],
        fontSize=8,
        textColor=colors.grey,
        spaceAfter=8,
    )
    name_style = ParagraphStyle(
        'EmailNameCell',
        parent=styles['Normal'],
        fontSize=8,
        textColor=TEXT_COLOR,
        fontName='Helvetica',
        leading=10,
    )

    elements.append(PageBreak())

    heading = Paragraph("Email Delivery Status (SMTP)", heading_style)
    note = Paragraph(
        f"Fetched: {em.get('fetched_at', 'N/A')}<br/>"
        f"{em.get('note', '')}<br/>"
        f"Customer names are shown with each email address and send status.",
        note_style,
    )

    summary_rows = [
        ['Total Email Messages:', str(summary.get('total', 0))],
        ['Sent (accepted by mail server):', str(summary.get('sent', 0))],
        ['Failed:', str(summary.get('failed', 0))],
        ['Skipped (contact not available):', str(summary.get('skipped', 0))],
        ['Success (unique emails):', str(summary.get('success_unique', 0))],
        ['Failed (unique emails):', str(summary.get('failed_unique', 0))],
    ]
    summary_table = Table(summary_rows, colWidths=[3.4*inch, 3.1*inch])
    summary_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.white),
        ('TEXTCOLOR', (0, 0), (0, -1), BRAND_COLOR),
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, -1), 9),
        ('ALIGN', (0, 0), (-1, -1), 'LEFT'),
        ('LEFTPADDING', (0, 0), (-1, -1), 10),
        ('RIGHTPADDING', (0, 0), (-1, -1), 10),
        ('TOPPADDING', (0, 0), (-1, -1), 6),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 6),
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),
        ('ROWBACKGROUNDS', (0, 0), (-1, -1), [CONTRAST_COLOR, colors.white]),
    ]))

    elements.append(heading)
    elements.append(note)
    elements.append(summary_table)
    elements.append(Spacer(1, 12))

    if messages:
        detail_data = [['#', 'Time', 'Customer Name', 'Email ID', 'Status', 'Error']]
        for idx, item in enumerate(messages, 1):
            status = item.get('status', '')
            err = item.get('error') or '-'
            detail_data.append([
                str(idx),
                item.get('time_ist', 'N/A') or 'N/A',
                Paragraph(item.get('customer_name') or '-', name_style),
                Paragraph(item.get('email') or '-', name_style),
                status,
                Paragraph(str(err), name_style),
            ])

        detail_table = Table(
            detail_data,
            colWidths=[0.3*inch, 0.65*inch, 1.7*inch, 2.0*inch, 0.7*inch, 1.15*inch],
        )
        detail_table.setStyle(TableStyle([
            ('BACKGROUND', (0, 0), (-1, 0), BRAND_COLOR),
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 8),
            ('ALIGN', (0, 0), (-1, 0), 'CENTER'),
            ('BACKGROUND', (0, 1), (-1, -1), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -1), [CONTRAST_COLOR, colors.white]),
            ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -1), 8),
            ('ALIGN', (0, 1), (0, -1), 'CENTER'),
            ('ALIGN', (1, 1), (1, -1), 'CENTER'),
            ('ALIGN', (2, 1), (3, -1), 'LEFT'),
            ('ALIGN', (4, 1), (4, -1), 'CENTER'),
            ('ALIGN', (5, 1), (5, -1), 'LEFT'),
            ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
            ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),
            ('LINEBELOW', (0, 0), (-1, 0), 1.5, BRAND_COLOR),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
            ('TOPPADDING', (0, 0), (-1, -1), 5),
            ('BOTTOMPADDING', (0, 0), (-1, -1), 5),
            ('LEFTPADDING', (0, 0), (-1, -1), 4),
            ('RIGHTPADDING', (0, 0), (-1, -1), 4),
        ]))

        for row_idx, item in enumerate(messages, 1):
            status = (item.get('status') or '').lower()
            if status in ('failed', 'undelivered', 'error'):
                detail_table.setStyle(TableStyle([
                    ('TEXTCOLOR', (4, row_idx), (4, row_idx), ERROR_COLOR),
                    ('FONTNAME', (4, row_idx), (4, row_idx), 'Helvetica-Bold'),
                ]))
            elif status in ('skipped', 'not_sent'):
                detail_table.setStyle(TableStyle([
                    ('TEXTCOLOR', (4, row_idx), (4, row_idx), colors.HexColor('#ef6c00')),
                    ('FONTNAME', (4, row_idx), (4, row_idx), 'Helvetica-Bold'),
                ]))
            elif status == 'sent':
                detail_table.setStyle(TableStyle([
                    ('TEXTCOLOR', (4, row_idx), (4, row_idx), SUCCESS_COLOR),
                    ('FONTNAME', (4, row_idx), (4, row_idx), 'Helvetica-Bold'),
                ]))

        elements.append(Paragraph("Message-by-message email status", heading_style))
        elements.append(Spacer(1, 6))
        elements.append(detail_table)
    else:
        elements.append(Paragraph(
            "No email messages were recorded for this run.",
            cell_style,
        ))

    elements.append(Spacer(1, 20))


def _append_whatsapp_not_sent_table(elements, delivery_data, heading_style, cell_style, name_style):
    """Customers whose WhatsApp reminder was not sent (usually missing phone)."""
    rows = delivery_data.get('whatsapp_not_sent') or []
    if not rows:
        return
    elements.append(Paragraph(
        "Not sent — contact information not available",
        heading_style,
    ))
    elements.append(Spacer(1, 6))
    table_data = [['#', 'Time', 'Customer Name', 'Phone', 'Status', 'Reason']]
    for idx, item in enumerate(rows, 1):
        table_data.append([
            str(idx),
            item.get('time_ist', 'N/A') or 'N/A',
            Paragraph(item.get('customer_name') or '-', name_style),
            Paragraph(item.get('phone') or '-', name_style),
            item.get('status', 'not_sent'),
            Paragraph(item.get('error') or '-', name_style),
        ])
    tbl = Table(
        table_data,
        colWidths=[0.3*inch, 0.7*inch, 2.1*inch, 1.25*inch, 0.85*inch, 1.3*inch],
    )
    tbl.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#ef6c00')),
        ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
        ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, 0), 8),
        ('ALIGN', (0, 0), (-1, 0), 'CENTER'),
        ('BACKGROUND', (0, 1), (-1, -1), colors.white),
        ('ROWBACKGROUNDS', (0, 1), (-1, -1), [colors.HexColor('#fff3e0'), colors.white]),
        ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
        ('FONTSIZE', (0, 1), (-1, -1), 8),
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
        ('BOX', (0, 0), (-1, -1), 1.5, colors.HexColor('#ef6c00')),
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('TOPPADDING', (0, 0), (-1, -1), 5),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 5),
    ]))
    elements.append(tbl)
    elements.append(Spacer(1, 16))


def _append_whatsapp_delivery_section(elements, delivery_data, styles, heading_style, cell_style):
    """Append Twilio WhatsApp actual delivery status on a separate page."""
    wa = delivery_data.get('whatsapp_delivery')
    if not wa:
        return

    name_style = ParagraphStyle(
        'WANameCell',
        parent=styles['Normal'],
        fontSize=8,
        textColor=TEXT_COLOR,
        fontName='Helvetica',
        leading=10,
    )

    if wa.get('disabled'):
        elements.append(PageBreak())
        heading = Paragraph("WhatsApp Actual Delivery Status (Twilio)", heading_style)
        note = Paragraph(
            wa.get('note') or 'WhatsApp reminders are disabled for this company.',
            ParagraphStyle(
                'WADisabledNote',
                parent=styles['Normal'],
                fontSize=10,
                textColor=TEXT_COLOR,
            ),
        )
        elements.append(KeepTogether([heading, Spacer(1, 8), note]))
        _append_whatsapp_not_sent_table(
            elements, delivery_data, heading_style, cell_style, name_style
        )
        elements.append(Spacer(1, 20))
        return

    _enrich_whatsapp_messages_with_names(delivery_data)

    note_style = ParagraphStyle(
        'WANote',
        parent=styles['Normal'],
        fontSize=8,
        textColor=colors.grey,
        spaceAfter=8,
    )

    # Start WhatsApp delivery status on its own page
    elements.append(PageBreak())

    if wa.get('error'):
        err_heading = Paragraph("WhatsApp Actual Delivery Status (Twilio)", heading_style)
        err_text = Paragraph(
            f"Could not fetch Twilio delivery status: {wa['error']}",
            cell_style,
        )
        elements.append(KeepTogether([err_heading, Spacer(1, 8), err_text]))
        elements.append(Spacer(1, 20))
        return

    messages = wa.get('messages', [])
    summary = wa.get('summary', {})

    heading = Paragraph("WhatsApp Actual Delivery Status (Twilio)", heading_style)
    note = Paragraph(
        f"Window: {wa.get('window_label', 'N/A')} &nbsp;|&nbsp; "
        f"Fetched: {wa.get('fetched_at', 'N/A')}<br/>"
        f"This is the real delivery receipt from WhatsApp (delivered / read / undelivered), "
        f"not just whether BusyPayBot submitted the message. "
        f"Customer names are shown with their WhatsApp numbers.",
        note_style,
    )

    summary_rows = [
        ['Total WhatsApp Messages:', str(summary.get('total', 0))],
        ['Read:', str(summary.get('read', 0))],
        ['Delivered:', str(summary.get('delivered', 0))],
        ['Sent (pending receipt):', str(summary.get('sent', 0))],
        ['Undelivered:', str(summary.get('undelivered', 0))],
        ['Failed:', str(summary.get('failed', 0))],
        ['Success (unique numbers):', str(summary.get('success_unique', 0))],
        ['Failed (unique numbers):', str(summary.get('failed_unique', 0))],
    ]

    summary_table = Table(summary_rows, colWidths=[3*inch, 3.5*inch])
    summary_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.white),
        ('TEXTCOLOR', (0, 0), (0, -1), BRAND_COLOR),
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, -1), 9),
        ('ALIGN', (0, 0), (-1, -1), 'LEFT'),
        ('LEFTPADDING', (0, 0), (-1, -1), 10),
        ('RIGHTPADDING', (0, 0), (-1, -1), 10),
        ('TOPPADDING', (0, 0), (-1, -1), 6),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 6),
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),
        ('ROWBACKGROUNDS', (0, 0), (-1, -1), [CONTRAST_COLOR, colors.white]),
    ]))

    elements.append(heading)
    elements.append(note)
    elements.append(summary_table)
    elements.append(Spacer(1, 12))

    if messages:
        detail_data = [['#', 'Time', 'Customer Name', 'Phone', 'Status', 'Error']]
        for idx, item in enumerate(messages, 1):
            status = item.get('status', '')
            err = ''
            if item.get('error_code'):
                err = f"{item['error_code']}"
                if item.get('error_message'):
                    err += f": {item['error_message']}"
            customer_name = item.get('customer_name') or '-'
            detail_data.append([
                str(idx),
                item.get('time_ist', 'N/A'),
                Paragraph(customer_name, name_style),
                item.get('phone', ''),
                status,
                Paragraph(err or '-', name_style),
            ])

        detail_table = Table(
            detail_data,
            colWidths=[0.3*inch, 0.7*inch, 2.1*inch, 1.25*inch, 0.85*inch, 1.3*inch],
        )
        detail_table.setStyle(TableStyle([
            ('BACKGROUND', (0, 0), (-1, 0), BRAND_COLOR),
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 8),
            ('ALIGN', (0, 0), (-1, 0), 'CENTER'),
            ('BACKGROUND', (0, 1), (-1, -1), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -1), [CONTRAST_COLOR, colors.white]),
            ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -1), 8),
            ('ALIGN', (0, 1), (0, -1), 'CENTER'),
            ('ALIGN', (1, 1), (1, -1), 'CENTER'),
            ('ALIGN', (2, 1), (2, -1), 'LEFT'),
            ('ALIGN', (3, 1), (3, -1), 'LEFT'),
            ('ALIGN', (4, 1), (4, -1), 'CENTER'),
            ('ALIGN', (5, 1), (5, -1), 'LEFT'),
            ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
            ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),
            ('LINEBELOW', (0, 0), (-1, 0), 1.5, BRAND_COLOR),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
            ('TOPPADDING', (0, 0), (-1, -1), 5),
            ('BOTTOMPADDING', (0, 0), (-1, -1), 5),
            ('LEFTPADDING', (0, 0), (-1, -1), 4),
            ('RIGHTPADDING', (0, 0), (-1, -1), 4),
        ]))

        for row_idx, item in enumerate(messages, 1):
            status = item.get('status', '')
            if status in ('undelivered', 'failed'):
                detail_table.setStyle(TableStyle([
                    ('TEXTCOLOR', (4, row_idx), (4, row_idx), ERROR_COLOR),
                    ('FONTNAME', (4, row_idx), (4, row_idx), 'Helvetica-Bold'),
                ]))
            elif status in ('delivered', 'read'):
                detail_table.setStyle(TableStyle([
                    ('TEXTCOLOR', (4, row_idx), (4, row_idx), SUCCESS_COLOR),
                    ('FONTNAME', (4, row_idx), (4, row_idx), 'Helvetica-Bold'),
                ]))

        elements.append(Paragraph("Message-by-message status", heading_style))
        elements.append(Spacer(1, 6))
        elements.append(detail_table)
    else:
        elements.append(Paragraph(
            "No WhatsApp messages found in Twilio for this window.",
            cell_style,
        ))

    _append_whatsapp_not_sent_table(
        elements, delivery_data, heading_style, cell_style, name_style
    )

    elements.append(Spacer(1, 20))



def _sync_successful_ticks_from_detail_pages(delivery_data):
    """
    Align Successfully Sent WhatsApp/Email ticks with detail pages.
    A customer can appear in Successfully Sent if either channel worked,
    but the Email/WhatsApp columns must match the detail lists.
    """
    # email -> statuses by customer name (upper)
    email_by_customer = {}
    for row in (delivery_data.get('email_delivery') or {}).get('messages') or []:
        name = (row.get('customer_name') or '').strip()
        if not name or name == '-':
            continue
        email_by_customer.setdefault(name.upper(), []).append(
            (row.get('status') or '').lower()
        )

    # phone statuses by customer name
    wa_by_customer = {}
    for row in (delivery_data.get('whatsapp_delivery') or {}).get('messages') or []:
        name = (row.get('customer_name') or '').strip()
        if not name or name == '-':
            continue
        wa_by_customer.setdefault(name.upper(), []).append(
            (row.get('status') or '').lower()
        )

    def email_tick(name):
        statuses = email_by_customer.get((name or '').upper())
        if not statuses:
            return None  # keep existing
        if any(s == 'sent' for s in statuses):
            return 'sent'
        return 'failed'

    def wa_tick(name):
        if (delivery_data.get('whatsapp_delivery') or {}).get('disabled'):
            return 'disabled'
        statuses = wa_by_customer.get((name or '').upper())
        if not statuses:
            return None
        ok = {'delivered', 'read', 'sent'}
        if any(s in ok for s in statuses):
            return 'sent'
        return 'failed'

    for item in delivery_data.get('successful', []) or []:
        name = item.get('customer') or ''
        e = email_tick(name)
        w = wa_tick(name)
        if e is not None:
            item['email_status'] = e
        if w is not None:
            item['whatsapp_status'] = w

    for item in delivery_data.get('failed', []) or []:
        name = item.get('customer') or ''
        e = email_tick(name)
        w = wa_tick(name)
        # Keep display-friendly marks for failed table
        if e is not None:
            item['email_status'] = '✓' if e == 'sent' else '✗'
        if w is not None:
            item['whatsapp_status'] = '✓' if w == 'sent' else '✗'


def generate_delivery_report(delivery_data, output_dir="output"):
    """
    Generate PDF delivery report.

    Args:
        delivery_data (dict): Dictionary with keys:
            - total_customers: int
            - successful: list of {customer, whatsapp_status, email_status}
            - failed: list of {customer, reason, whatsapp_status, email_status}
            - skipped: list of {customer, reason}
            - timestamp: datetime
            - whatsapp_delivery: optional Twilio status dict from
              fetch_whatsapp_delivery_status()
        output_dir (str): Directory to save report

    Returns:
        str: Path to generated PDF report
    """

    # Create output directory
    if not os.path.exists(output_dir):
        os.makedirs(output_dir)

    # Generate filename
    timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
    filename = os.path.join(output_dir, f"delivery_report_{timestamp}.pdf")

    print(f"  📄 Creating delivery report: {filename}")

    # Auto-fetch Twilio WhatsApp status if not already attached
    if 'whatsapp_delivery' not in delivery_data:
        print("  📱 Fetching actual WhatsApp delivery status from Twilio...")
        delivery_data['whatsapp_delivery'] = fetch_whatsapp_delivery_status(
            run_phone_to_customer=delivery_data.get('phone_to_customer'),
        )

    # Keep Successfully Sent ticks consistent with Email/WhatsApp detail pages
    delivery_data['email_delivery'] = finalize_email_delivery(
        delivery_data.get('email_delivery')
    )
    _sync_successful_ticks_from_detail_pages(delivery_data)

    # Create PDF document
    doc = SimpleDocTemplate(filename, pagesize=A4, rightMargin=50, leftMargin=50,
                          topMargin=30, bottomMargin=30)

    elements = []
    styles = getSampleStyleSheet()

    # Custom styles matching invoice PDF
    title_style = ParagraphStyle(
        'ReportTitle',
        parent=styles['Heading1'],
        fontSize=18,
        textColor=BRAND_COLOR,
        spaceAfter=5,
        alignment=TA_CENTER,
        fontName='Helvetica-Bold'
    )

    company_style = ParagraphStyle(
        'CompanyName',
        parent=styles['Heading1'],
        fontSize=16,
        textColor=BRAND_COLOR,
        spaceAfter=10,
        alignment=TA_CENTER,
        fontName='Helvetica-Bold'
    )

    date_style = ParagraphStyle(
        'DateStyle',
        parent=styles['Normal'],
        fontSize=10,
        textColor=BRAND_COLOR,
        alignment=TA_CENTER,
        spaceAfter=20
    )

    heading_style = ParagraphStyle(
        'SectionHeading',
        parent=styles['Heading2'],
        fontSize=13,
        textColor=BRAND_COLOR,
        spaceAfter=10,
        spaceBefore=15,
        fontName='Helvetica'
    )

    normal_style = ParagraphStyle(
        'Normal',
        parent=styles['Normal'],
        fontSize=10,
        textColor=TEXT_COLOR,
        fontName='Helvetica'
    )

    # Load company-specific configuration
    company_config = get_company_config()
    company_name = company_config.get('company_name', 'Company Name')

    # Company name
    company = Paragraph(f"<b>{company_name}</b>", company_style)
    elements.append(company)

    # Report title
    title = Paragraph("Reminder Delivery Report", title_style)
    elements.append(title)

    # Date
    date = Paragraph(f"{datetime.now().strftime('%d %B %Y')}", date_style)
    elements.append(date)
    elements.append(Spacer(1, 20))

    # Summary Statistics Card
    summary_heading = Paragraph("Summary", heading_style)
    elements.append(summary_heading)
    elements.append(Spacer(1, 10))

    total_customers = delivery_data.get('total_customers', 0)
    successful = len(delivery_data.get('successful', []))
    failed = len(delivery_data.get('failed', []))
    skipped = len(delivery_data.get('skipped', []))

    summary_data = [
        ['Total Customers Processed:', str(total_customers)],
        ['Successfully Sent:', str(successful)],
        ['Failed:', str(failed)],
        ['Skipped:', str(skipped)],
    ]

    em = finalize_email_delivery(delivery_data.get('email_delivery'))
    delivery_data['email_delivery'] = em
    em_summary = em.get('summary') or {}
    if em_summary.get('total', 0) > 0:
        summary_data.extend([
            ['Email Sent (SMTP):', str(em_summary.get('sent', 0))],
            ['Email Failed (SMTP):', str(em_summary.get('failed', 0))],
        ])

    wa = delivery_data.get('whatsapp_delivery') or {}
    wa_summary = wa.get('summary') or {}
    if wa.get('disabled'):
        summary_data.append(['WhatsApp reminders:', 'Disabled (WHATSAPP_ENABLED=false)'])
    elif wa_summary and not wa.get('error'):
        summary_data.extend([
            ['WhatsApp Delivered/Read (Twilio):',
             str(wa_summary.get('delivered', 0) + wa_summary.get('read', 0))],
            ['WhatsApp Undelivered/Failed (Twilio):',
             str(wa_summary.get('undelivered', 0) + wa_summary.get('failed', 0))],
        ])

    summary_table = Table(summary_data, colWidths=[3*inch, 3.5*inch])
    summary_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.white),
        ('TEXTCOLOR', (0, 0), (0, -1), BRAND_COLOR),
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, -1), 10),
        ('ALIGN', (0, 0), (0, -1), 'LEFT'),
        ('ALIGN', (1, 0), (1, -1), 'LEFT'),
        ('LEFTPADDING', (0, 0), (-1, -1), 12),
        ('RIGHTPADDING', (0, 0), (-1, -1), 12),
        ('TOPPADDING', (0, 0), (-1, -1), 10),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 10),
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),
        ('ROWBACKGROUNDS', (0, 0), (-1, -1), [CONTRAST_COLOR, colors.white]),
    ]))

    summary_section = KeepTogether([summary_table])
    elements.append(summary_section)
    elements.append(Spacer(1, 20))

    # Style for wrapping text in cells (reusable)
    cell_style = ParagraphStyle(
        'CellText',
        parent=styles['Normal'],
        fontSize=9,
        textColor=TEXT_COLOR,
        fontName='Helvetica',
        leading=11
    )

    # Successfully Sent Section
    if successful > 0:
        success_data = [['#', 'Customer Name', 'WhatsApp', 'Email']]

        for idx, item in enumerate(delivery_data.get('successful', []), 1):
            wa_raw = str(item.get('whatsapp_status', '')).lower()
            em_raw = str(item.get('email_status', '')).lower()
            if wa_raw in ('disabled', 'off', 'n/a'):
                wa_status = 'Off'
            else:
                wa_status = '✓' if wa_raw in ('sent', 'delivered', 'read', '✓') else '✗'
            email_status = '✓' if em_raw in ('sent', '✓') else '✗'

            success_data.append([
                str(idx),
                Paragraph(item.get('customer', 'Unknown'), cell_style),
                wa_status,
                email_status
            ])

        success_table = Table(success_data, colWidths=[0.4*inch, 3.6*inch, 1.25*inch, 1.25*inch])
        success_table.setStyle(TableStyle([
            # Header
            ('BACKGROUND', (0, 0), (-1, 0), BRAND_COLOR),
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 10),
            ('ALIGN', (0, 0), (-1, 0), 'CENTER'),

            # Data rows
            ('BACKGROUND', (0, 1), (-1, -1), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -1), [CONTRAST_COLOR, colors.white]),
            ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -1), 9),
            ('ALIGN', (0, 1), (0, -1), 'CENTER'),
            ('ALIGN', (1, 1), (1, -1), 'LEFT'),
            ('ALIGN', (2, 1), (3, -1), 'CENTER'),
            ('ALIGN', (4, 1), (4, -1), 'LEFT'),

            # Borders
            ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
            ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),
            ('LINEBELOW', (0, 0), (-1, 0), 1.5, BRAND_COLOR),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
            ('TOPPADDING', (0, 0), (-1, -1), 8),
            ('BOTTOMPADDING', (0, 0), (-1, -1), 8),
        ]))

        # Wrap heading + table together to prevent page splits
        success_heading = Paragraph("Successfully Sent", heading_style)
        success_note = Paragraph(
            "Customers listed here had at least one channel succeed. "
            "WhatsApp / Email columns show each channel separately "
            "(✓ = sent/delivered, ✗ = failed or not available) and match the detail pages.",
            ParagraphStyle(
                'SuccessNote',
                parent=styles['Normal'],
                fontSize=8,
                textColor=colors.grey,
                spaceAfter=6,
            ),
        )
        success_section = KeepTogether([success_heading, success_note, Spacer(1, 6), success_table])
        elements.append(success_section)
        elements.append(Spacer(1, 20))

    # Failed/Not Sent Section
    if failed > 0:
        failed_data = [['#', 'Customer Name', 'Reason', 'WA', 'Email']]

        for idx, item in enumerate(delivery_data.get('failed', []), 1):
            failed_data.append([
                str(idx),
                Paragraph(item.get('customer', 'Unknown'), cell_style),
                Paragraph(item.get('reason', 'Unknown error'), cell_style),
                item.get('whatsapp_status', '✗'),
                item.get('email_status', '✗')
            ])

        # Adjusted column widths: Total width = 6.5 inches (matching other tables)
        failed_table = Table(failed_data, colWidths=[0.4*inch, 2.2*inch, 2.7*inch, 0.6*inch, 0.6*inch])
        failed_table.setStyle(TableStyle([
            # Header
            ('BACKGROUND', (0, 0), (-1, 0), ERROR_COLOR),
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 10),
            ('ALIGN', (0, 0), (-1, 0), 'CENTER'),

            # Data rows
            ('BACKGROUND', (0, 1), (-1, -1), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -1), [colors.HexColor('#ffe0e0'), colors.white]),
            ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -1), 9),
            ('ALIGN', (0, 1), (0, -1), 'CENTER'),
            ('ALIGN', (1, 1), (1, -1), 'LEFT'),
            ('ALIGN', (2, 1), (2, -1), 'LEFT'),
            ('ALIGN', (3, 1), (-1, -1), 'CENTER'),

            # Borders
            ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
            ('BOX', (0, 0), (-1, -1), 1.5, ERROR_COLOR),
            ('LINEBELOW', (0, 0), (-1, 0), 1.5, ERROR_COLOR),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
            ('TOPPADDING', (0, 0), (-1, -1), 8),
            ('BOTTOMPADDING', (0, 0), (-1, -1), 8),
        ]))

        # Wrap heading + table together to prevent page splits
        failed_heading = Paragraph("Failed to Send", heading_style)
        failed_section = KeepTogether([failed_heading, Spacer(1, 10), failed_table])
        elements.append(failed_section)
        elements.append(Spacer(1, 20))

    # Skipped Section
    if skipped > 0:
        skipped_data = [['#', 'Customer Name', 'Reason']]

        for idx, item in enumerate(delivery_data.get('skipped', []), 1):
            skipped_data.append([
                str(idx),
                Paragraph(item.get('customer', 'Unknown'), cell_style),
                Paragraph(item.get('reason', 'Unknown'), cell_style)
            ])

        # Adjusted column widths for better text wrapping
        skipped_table = Table(skipped_data, colWidths=[0.4*inch, 2.8*inch, 3.3*inch])
        skipped_table.setStyle(TableStyle([
            # Header
            ('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#ff9800')),  # Orange
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 10),
            ('ALIGN', (0, 0), (-1, 0), 'CENTER'),

            # Data rows
            ('BACKGROUND', (0, 1), (-1, -1), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -1), [colors.HexColor('#fff3e0'), colors.white]),
            ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -1), 9),
            ('ALIGN', (0, 1), (0, -1), 'CENTER'),
            ('ALIGN', (1, 1), (-1, -1), 'LEFT'),

            # Borders
            ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),
            ('BOX', (0, 0), (-1, -1), 1.5, colors.HexColor('#ff9800')),
            ('LINEBELOW', (0, 0), (-1, 0), 1.5, colors.HexColor('#ff9800')),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
            ('TOPPADDING', (0, 0), (-1, -1), 8),
            ('BOTTOMPADDING', (0, 0), (-1, -1), 8),
        ]))

        # Wrap heading + table together to prevent page splits
        skipped_heading = Paragraph("Skipped Customers", heading_style)
        skipped_section = KeepTogether([skipped_heading, Spacer(1, 10), skipped_table])
        elements.append(skipped_section)
        elements.append(Spacer(1, 20))

    # Email delivery page (name + email id + SMTP status)
    _append_email_delivery_section(
        elements, delivery_data, styles, heading_style, cell_style
    )

    # WhatsApp actual Twilio delivery receipts
    _append_whatsapp_delivery_section(
        elements, delivery_data, styles, heading_style, cell_style
    )

    # Footer
    footer_line = Table([['']], colWidths=[6.5*inch])
    footer_line.setStyle(TableStyle([
        ('LINEABOVE', (0, 0), (-1, 0), 1.5, BRAND_COLOR),
    ]))
    elements.append(footer_line)
    elements.append(Spacer(1, 10))

    footer = Paragraph(
        f"<i>Report generated on {datetime.now().strftime('%d %B %Y at %I:%M %p')}</i>",
        ParagraphStyle('Footer', parent=styles['Normal'], fontSize=8, textColor=colors.grey, alignment=TA_CENTER)
    )
    elements.append(footer)

    # Build PDF
    try:
        doc.build(elements)
        print(f"\n📊 Delivery report generated: {filename}")
        return filename
    except Exception as e:
        print(f"\n❌ Error generating delivery report: {e}")
        return None


if __name__ == "__main__":
    # Test delivery report with live Twilio status for today
    print("Testing Delivery Report Generator (with Twilio WhatsApp status)")
    print("=" * 70)

    wa_status = fetch_whatsapp_delivery_status()
    print(f"Twilio fetch: total={wa_status.get('summary', {}).get('total', 0)} "
          f"error={wa_status.get('error')}")

    test_data = {
        'total_customers': 10,
        'successful': [
            {'customer': 'ABC Industries Ltd', 'whatsapp_status': 'sent', 'email_status': 'sent'},
            {'customer': 'XYZ Ceramics Pvt Ltd', 'whatsapp_status': 'sent', 'email_status': 'sent'},
            {'customer': 'PQR Tiles Ltd', 'whatsapp_status': 'sent', 'email_status': 'sent'},
        ],
        'failed': [
            {'customer': 'Failed Customer 1', 'reason': 'Email address not available', 'whatsapp_status': '✓', 'email_status': '✗'},
            {'customer': 'Failed Customer 2', 'reason': 'Phone number not available', 'whatsapp_status': '✗', 'email_status': '✓'},
        ],
        'skipped': [
            {'customer': 'Skipped Customer 1', 'reason': 'No overdue invoices'},
            {'customer': 'Skipped Customer 2', 'reason': 'Reminder sent recently (within 7 days)'},
            {'customer': 'Skipped Customer 3', 'reason': 'Maximum reminders reached (10)'},
        ],
        'timestamp': datetime.now(),
        'whatsapp_delivery': wa_status,
    }

    report_path = generate_delivery_report(test_data)

    if report_path:
        print(f"\n✅ Test report created: {report_path}")
        print("📂 Check the output/ folder")
    else:
        print("\n❌ Test failed!")

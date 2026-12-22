#!/usr/bin/env python3
"""Generate a sample delivery report PDF for layout review (no reminders sent)."""
from datetime import datetime, timezone, timedelta

from delivery_report_generator import (
    generate_delivery_report,
    whatsapp_reminders_enabled,
    _read_config_json,
    _empty_whatsapp_delivery,
)

IST = timezone(timedelta(hours=5, minutes=30))


def main():
    config = _read_config_json()
    wa_on = whatsapp_reminders_enabled(config)

    delivery_data = {
        'total_customers': 8,
        'successful': [
            {
                'customer': 'Adoration Ceramica Pvt.Ltd.',
                'whatsapp_status': 'disabled',
                'email_status': 'sent',
            },
            {
                'customer': 'Commander Vitrified Pvt.Ltd.',
                'whatsapp_status': 'disabled',
                'email_status': 'sent',
            },
        ],
        'failed': [
            {
                'customer': 'INVOICE ONLY CUSTOMER',
                'reason': 'No contact details available in master_contacts.csv',
                'whatsapp_status': '✗',
                'email_status': '✗',
            },
        ],
        'skipped': [
            {'customer': 'Feona Ceramics Pvt. Ltd.', 'reason': 'No overdue invoices'},
        ],
        'timestamp': datetime.now(),
        'phone_to_customer': {},
        'email_delivery': {
            'messages': [
                {
                    'customer_name': 'Adoration Ceramica Pvt.Ltd.',
                    'email': 'info@adorationceramica.com',
                    'status': 'sent',
                    'error': '',
                    'time_ist': '17:05:12',
                },
                {
                    'customer_name': 'Commander Vitrified Pvt.Ltd.',
                    'email': 'account@commandervitrified.com',
                    'status': 'sent',
                    'error': '',
                    'time_ist': '17:06:40',
                },
                {
                    'customer_name': 'HEM ENTERPRISES',
                    'email': '-',
                    'status': 'skipped',
                    'error': 'Email address not available',
                    'time_ist': '17:07:02',
                },
                {
                    'customer_name': 'INVOICE ONLY CUSTOMER',
                    'email': '-',
                    'status': 'skipped',
                    'error': 'No contact details available in master_contacts.csv',
                    'time_ist': '17:07:03',
                },
            ],
        },
        'whatsapp_not_sent': [
            {
                'customer_name': 'HEM ENTERPRISES',
                'phone': '-',
                'status': 'not_sent',
                'error': 'Phone number not available',
                'time_ist': '17:07:02',
            },
            {
                'customer_name': 'INVOICE ONLY CUSTOMER',
                'phone': '-',
                'status': 'not_sent',
                'error': 'No contact details available in master_contacts.csv',
                'time_ist': '17:07:03',
            },
        ],
    }

    if wa_on:
        delivery_data['whatsapp_delivery'] = {
            'window_label': 'Sample data (review only)',
            'fetched_at': datetime.now(IST).strftime('%Y-%m-%d %H:%M:%S IST'),
            'disabled': False,
            'messages': [],
            'summary': {
                'total': 0,
                'read': 0,
                'delivered': 0,
                'sent': 0,
                'undelivered': 0,
                'failed': 0,
                'success_unique': 0,
                'failed_unique': 0,
            },
        }
    else:
        delivery_data['whatsapp_delivery'] = _empty_whatsapp_delivery(
            'WhatsApp reminders are disabled in config.json (WHATSAPP_ENABLED=false). '
            'No WhatsApp messages were sent for this company.'
        )

    path = generate_delivery_report(delivery_data)
    if path:
        print(path)
    else:
        raise SystemExit('Failed to generate sample report')


if __name__ == '__main__':
    main()

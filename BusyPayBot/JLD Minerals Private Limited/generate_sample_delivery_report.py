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
                'customer': 'Sega Granito LLP',
                'whatsapp_status': 'sent',
                'email_status': 'sent',
            },
            {
                'customer': 'CYGEN CERAMIC LLP',
                'whatsapp_status': 'sent',
                'email_status': 'failed',
            },
            {
                'customer': 'HEM ENTERPRISES',
                'whatsapp_status': 'failed',
                'email_status': 'sent',
            },
        ],
        'failed': [
            {
                'customer': 'UNKNOWN OVERDUE PARTY',
                'reason': 'No contact details available in master_contacts.csv',
                'whatsapp_status': '✗',
                'email_status': '✗',
            },
        ],
        'skipped': [
            {'customer': 'Future Ceramics', 'reason': 'No overdue invoices'},
            {'customer': 'Zanobia Ltd.', 'reason': 'Reminder sent recently (within 2 days)'},
        ],
        'timestamp': datetime.now(),
        'phone_to_customer': {
            '+919876543210': 'Sega Granito LLP',
            '+919888777666': 'CYGEN CERAMIC LLP',
        },
        'email_delivery': {
            'messages': [
                {
                    'customer_name': 'Sega Granito LLP',
                    'email': 'segagranito@gmail.com',
                    'status': 'sent',
                    'error': '',
                    'time_ist': '17:20:15',
                },
                {
                    'customer_name': 'CYGEN CERAMIC LLP',
                    'email': 'purchase@marquinatiles.com',
                    'status': 'failed',
                    'error': 'SMTP authentication failed',
                    'time_ist': '17:21:02',
                },
                {
                    'customer_name': 'HEM ENTERPRISES',
                    'email': 'accounts@hem.com',
                    'status': 'sent',
                    'error': '',
                    'time_ist': '17:22:44',
                },
                {
                    'customer_name': 'ARIHANT INFRASTRUCTURE LIMITED',
                    'email': '-',
                    'status': 'skipped',
                    'error': 'Email address not available',
                    'time_ist': '17:23:10',
                },
                {
                    'customer_name': 'UNKNOWN OVERDUE PARTY',
                    'email': '-',
                    'status': 'skipped',
                    'error': 'No contact details available in master_contacts.csv',
                    'time_ist': '17:23:11',
                },
            ],
        },
        'whatsapp_not_sent': [
            {
                'customer_name': 'HEM ENTERPRISES',
                'phone': '-',
                'status': 'not_sent',
                'error': 'Phone number not available',
                'time_ist': '17:22:45',
            },
            {
                'customer_name': 'UNKNOWN OVERDUE PARTY',
                'phone': '-',
                'status': 'not_sent',
                'error': 'No contact details available in master_contacts.csv',
                'time_ist': '17:23:11',
            },
        ],
    }

    if wa_on:
        delivery_data['whatsapp_delivery'] = {
            'window_label': 'Sample data (review only)',
            'fetched_at': datetime.now(IST).strftime('%Y-%m-%d %H:%M:%S IST'),
            'note': 'Sample Twilio rows for PDF layout review.',
            'disabled': False,
            'messages': [
                {
                    'phone': '+919876543210',
                    'customer_name': 'Sega Granito LLP',
                    'status': 'read',
                    'time_ist': '17:20:20',
                    'error_code': None,
                    'error_message': '',
                },
                {
                    'phone': '+919888777666',
                    'customer_name': 'CYGEN CERAMIC LLP',
                    'status': 'delivered',
                    'time_ist': '17:21:15',
                    'error_code': None,
                    'error_message': '',
                },
            ],
            'summary': {
                'total': 2,
                'read': 1,
                'delivered': 1,
                'sent': 0,
                'undelivered': 0,
                'failed': 0,
                'success_unique': 2,
                'failed_unique': 0,
            },
        }
    else:
        delivery_data['whatsapp_delivery'] = _empty_whatsapp_delivery(
            'WhatsApp reminders are disabled in config.json (WHATSAPP_ENABLED=false).'
        )

    path = generate_delivery_report(delivery_data)
    if path:
        print(path)
    else:
        raise SystemExit('Failed to generate sample report')


if __name__ == '__main__':
    main()

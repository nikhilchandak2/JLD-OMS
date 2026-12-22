#!/usr/bin/env python3
"""
BusyPayBot - Offline Invoice Reminder System for Windows PC
Weekly reminder tool for accountants to send payment reminders for overdue invoices.

Features:
- Reads invoice data from CSV file
- 60-day credit period before reminders start
- Sends reminders every 7 days (configurable)
- Maximum 10 reminders per invoice (configurable)
- Email and WhatsApp notifications
- Tracks reminder history in JSON file
- User-friendly step-by-step progress display
"""

import os
import sys
import time
from datetime import datetime, timezone, timedelta
from invoice_csv_reader import (
    load_invoices, 
    create_sample_csv, 
    load_config, 
    load_master_contacts, 
    load_busy_export_invoices,
    create_sample_master_contacts,
    create_sample_busy_export
)
from reminder_log import should_send_reminder, log_reminder, get_reminder_stats
from whatsapp_sender import send_whatsapp
from email_sender import send_email
from company_config_loader import get_company_config, detect_company_name
from delivery_report_generator import (
    record_contact_missing_email,
    record_contact_missing_whatsapp,
    record_no_master_contact,
)


def print_header():
    """Print a nice header for the application."""
    print("=" * 60)
    print("    BusyPayBot - Weekly Invoice Reminder System")
    print("    Offline Tool for Windows PC Accountants")
    print("=" * 60)
    print()


def print_step(step_num, description):
    """Print a numbered step in the process."""
    print(f"Step {step_num}: {description}")
    print("-" * 40)


def check_requirements():
    """Check if all required files and configurations are present."""
    print_step(1, "Checking system requirements")
    
    # Load and display company configuration
    company_name = detect_company_name()
    if company_name:
        company_config = get_company_config(company_name)
        print(f"  ✓ Company: {company_config.get('company_display_name', company_name)}")
    else:
        print("  ⚠️  No company name detected. Using default configuration.")
        print("     Create 'company.txt' file with company name to use company-specific settings.")
    
    issues = []
    
    # Check if config.json exists
    if not os.path.exists('config.json'):
        issues.append("config.json file not found")
    else:
        try:
            config = load_config()
            required_keys = ['SENDER_EMAIL', 'APP_PASSWORD', 'CREDIT_DAYS', 'REMINDER_INTERVAL_DAYS']
            missing_keys = [key for key in required_keys if key not in config]
            if missing_keys:
                issues.append(f"Missing keys in config.json: {', '.join(missing_keys)}")
            else:
                print(f"  ✓ Configuration loaded successfully")
                print(f"    - Credit period: {config['CREDIT_DAYS']} days")
                print(f"    - Reminder interval: {config['REMINDER_INTERVAL_DAYS']} days")
        except Exception as e:
            issues.append(f"Error reading config.json: {str(e)}")
    
    # Check if master_contacts.csv exists
    if not os.path.exists('master_contacts.csv'):
        print(f"  ⚠ master_contacts.csv not found - creating sample file")
        create_sample_master_contacts()
        issues.append("Please update master_contacts.csv with your actual customer contact details")
    else:
        print(f"  ✓ master_contacts.csv found")
    
    # OMS / command line can pass the uploaded receivables CSV as the first argument
    cli_csv = None
    if len(sys.argv) >= 2 and os.path.isfile(sys.argv[1]):
        cli_csv = os.path.abspath(sys.argv[1])
        print(f"  ✓ Receivables file provided: {cli_csv}")

    # Check for receivables export file (expected to be placed weekly)
    receivables_files = []
    if not cli_csv:
        for filename in os.listdir('.'):
            if filename.lower().endswith('.csv') and any(keyword in filename.lower() for keyword in ['receivable', 'busy', 'export', 'outstanding']):
                receivables_files.append(filename)
    
    if not cli_csv and not receivables_files:
        # Look for any CSV that isn't master_contacts.csv or config files
        csv_files = [f for f in os.listdir('.') if f.endswith('.csv') and f not in ['master_contacts.csv', 'invoice_data.csv']]
        if csv_files:
            print(f"  ℹ Found CSV files: {', '.join(csv_files)}")
            print(f"    Will attempt to use the first one as receivables export")
        else:
            print(f"  ⚠ No receivables export CSV found - creating sample file")
            create_sample_busy_export()
            issues.append("Please place your weekly Busy receivables export CSV file in this folder")
    elif receivables_files:
        print(f"  ✓ Found potential receivables export: {receivables_files[0]}")
    
    if issues:
        print(f"\n❌ Issues found:")
        for issue in issues:
            print(f"   - {issue}")
        print(f"\nPlease fix these issues and run the program again.")
        return False
    
    print(f"  ✓ All requirements satisfied")
    print()
    return True


def process_invoices():
    """Load and process overdue invoices from Busy export, matched with master contacts."""
    print_step(2, "Loading master contacts and receivables export")
    
    # Load master contact details
    print("  📋 Loading master contact details...")
    master_contacts = load_master_contacts("master_contacts.csv")
    if not master_contacts:
        print("  ❌ Failed to load master contacts")
        return {}, {}
    
    # Find receivables export file (or use path passed from app when run with: python main.py /path/to/uploaded.csv)
    receivables_file = None
    if len(sys.argv) >= 2 and os.path.isfile(sys.argv[1]):
        receivables_file = os.path.abspath(sys.argv[1])
        print(f"  📊 Using receivables file from command line: {receivables_file}")
    
    if not receivables_file:
        # Look for receivables-related CSV files first
        for filename in os.listdir('.'):
            if filename.lower().endswith('.csv') and any(keyword in filename.lower() for keyword in ['receivable', 'busy', 'export', 'outstanding']):
                receivables_file = filename
                break
        
        # If no specific file found, look for any CSV that isn't master_contacts
        if not receivables_file:
            csv_files = [f for f in os.listdir('.') if f.endswith('.csv') and f not in ['master_contacts.csv', 'invoice_data.csv']]
            if csv_files:
                receivables_file = csv_files[0]
        
        # Fall back to sample file for testing
        if not receivables_file:
            receivables_file = "sample_busy_export.csv"
        
        print(f"  📊 Loading receivables from: {receivables_file}")
    
    # Load and match invoices (also get unmatched customers)
    due_invoices, unmatched_customers = load_busy_export_invoices(receivables_file, master_contacts)
    
    if not due_invoices:
        print("  ℹ No overdue invoices found.")
        print("    This means either:")
        print("    - All invoices are within the credit period")
        print("    - No matching contact details found")
        print("    - The export file is empty or has wrong format")
        print()
        # Still return unmatched customers for tracking
        return {}, master_contacts, unmatched_customers
    
    print(f"  ✓ Found {len(due_invoices)} overdue invoices with matching contacts")
    
    # Group invoices by customer name (since multiple customers may share the same email)
    customers = {}
    for invoice in due_invoices:
        customer_key = invoice['customer_name']  # Use customer name as unique key
        if customer_key not in customers:
            customers[customer_key] = {
                'customer_name': invoice['customer_name'],
                'customer_email': invoice['customer_email'],
                'customer_phone': invoice['customer_phone'],
                'email_list': invoice.get('email_list', []),  # Support multiple emails
                'mobile_list': invoice.get('mobile_list', []),  # Support multiple mobile numbers
                'invoices': [],
                'total_amount': 0
            }
        customers[customer_key]['invoices'].append(invoice)
        customers[customer_key]['total_amount'] += invoice['amount']
    
    # Show summary of what we found
    total_amount = sum(inv['amount'] for inv in due_invoices)
    oldest_days = max(inv['days_overdue'] for inv in due_invoices)
    print(f"    - Total overdue amount: ₹{total_amount:,.2f}")
    print(f"    - Oldest invoice: {oldest_days} days overdue")
    print(f"    - Unique customers: {len(customers)}")
    print()
    
    return customers, master_contacts, unmatched_customers


def send_reminders(customers, all_master_contacts=None, unmatched_customers=None):
    """Send reminders for eligible customers with delivery tracking."""
    print_step(3, "Checking reminder eligibility and sending customer notifications")
    
    config = load_config()
    whatsapp_enabled = config.get('WHATSAPP_ENABLED', True)
    if not whatsapp_enabled:
        print("  ℹ WhatsApp reminders are OFF (WHATSAPP_ENABLED=false in config.json)")
    reminder_interval = config.get('REMINDER_INTERVAL_DAYS', 7)
    
    processed_count = 0
    skipped_count = 0
    error_count = 0
    
    # Calculate total customers: all customers from master_contacts.csv + unmatched customers
    # This includes: customers with invoices + customers without invoices + unmatched customers (with invoices but no contacts)
    total_customers_count = 0
    if all_master_contacts:
        total_customers_count = len(all_master_contacts)
    else:
        # Fallback: count customers with invoices + unmatched
        total_customers_count = len(customers) + (len(unmatched_customers) if unmatched_customers else 0)
    
    # Add unmatched customers (customers with invoices but NOT in master_contacts.csv)
    if unmatched_customers:
        total_customers_count += len(unmatched_customers)
    
    # Delivery tracking for report
    run_started_at = datetime.now(timezone(timedelta(hours=5, minutes=30)))
    delivery_data = {
        'total_customers': total_customers_count,
        'successful': [],
        'failed': [],
        'skipped': [],
        'timestamp': datetime.now(),
        'run_started_at': run_started_at,
        # phone -> customer name for Twilio WhatsApp delivery page
        'phone_to_customer': {},
        'whatsapp_not_sent': [],
        # per-email SMTP delivery rows for Email report page
        'email_delivery': {
            'messages': [],
            'summary': {},
            'fetched_at': '',
            'note': 'SMTP accept status (sent/failed). Unlike WhatsApp, Gmail SMTP does not provide read/delivered receipts.',
        },
    }
    
    # Check for customers with invoices but NO contact info (Ddmin case)
    if unmatched_customers:
        for customer_name in unmatched_customers:
            record_no_master_contact(delivery_data, customer_name)
            delivery_data['failed'].append({
                'customer': customer_name,
                'reason': 'No contact details available in master_contacts.csv',
                'whatsapp_status': '✗',
                'email_status': '✗'
            })
            error_count += 1
            print(f"\n  ❌ {customer_name}: No contact details in master file")
    
    # Check for customers in master_contacts who have NO invoices (Edmin case)
    if all_master_contacts:
        customers_with_invoices = {c['customer_name'].upper() for c in customers.values()}
        for contact_name, contact_data in all_master_contacts.items():
            if contact_name not in customers_with_invoices:
                # This customer has contact info but no overdue invoices
                delivery_data['skipped'].append({
                    'customer': contact_data['customer_name'],
                    'reason': 'No overdue invoices'
                })
                skipped_count += 1
                print(f"\n  ⏭ Skipping {contact_data['customer_name']}: No overdue invoices")
    
    customer_list = list(customers.items())
    
    for i, (customer_key, customer_data) in enumerate(customer_list, 1):
        customer_name = customer_data['customer_name']
        customer_email = customer_data['customer_email']
        customer_phone = customer_data.get('customer_phone', '')
        mobile_list = customer_data.get('mobile_list', [])  # Support multiple mobile numbers
        total_amount = customer_data['total_amount']
        invoice_count = len(customer_data['invoices'])
        oldest_days = max(inv['days_overdue'] for inv in customer_data['invoices'])
        
        print(f"\n  Processing customer {i}/{len(customer_list)}: {customer_name}")
        print(f"    Email: {customer_email if customer_email else 'Not available'}")
        # Show all phone numbers if multiple
        if mobile_list and len(mobile_list) > 1:
            print(f"    Phones: {', '.join(mobile_list)} ({len(mobile_list)} numbers)")
        else:
            print(f"    Phone: {customer_phone if customer_phone else 'Not available'}")
        print(f"    Overdue invoices: {invoice_count}")
        print(f"    Total amount: ₹{total_amount:,.2f}")
        print(f"    Oldest invoice: {oldest_days} days overdue")
        
        # Use customer name as unique key for reminder tracking
        reminder_key = f"{customer_name}|{customer_email}"
        
        # Check if reminder should be sent
        should_send, reason = should_send_reminder(reminder_key)
        
        if not should_send:
            print(f"    ⏭ Skipped: {reason}")
            skipped_count += 1
            delivery_data['skipped'].append({
                'customer': customer_name,
                'reason': reason
            })
            continue
        
        try:
            print(f"    📧 {reason}")
            
            email_success = False
            whatsapp_success = False
            email_reason = ""
            whatsapp_reason = ""
            
            # Try sending email (supports multiple addresses; record each for report)
            email_list = customer_data.get('email_list') or []
            if not email_list and customer_email and customer_email.strip():
                if ',' in customer_email:
                    email_list = [e.strip() for e in customer_email.split(',') if e.strip()]
                else:
                    email_list = [customer_email.strip()]

            if email_list:
                try:
                    print(f"    → Sending email to {', '.join(email_list)}")
                    email_results = send_email(customer_data)
                    # send_email returns list of per-recipient results
                    if isinstance(email_results, list):
                        for row in email_results:
                            delivery_data['email_delivery']['messages'].append({
                                'customer_name': customer_name,
                                'email': row.get('email', ''),
                                'status': row.get('status', 'sent'),
                                'error': row.get('error', ''),
                                'time_ist': row.get('time_ist', ''),
                            })
                        email_success = any(r.get('status') == 'sent' for r in email_results)
                        failed_rows = [r for r in email_results if r.get('status') != 'sent']
                        if failed_rows and email_success:
                            email_reason = "Partial: " + "; ".join(
                                f"{r['email']}: {r.get('error') or 'failed'}" for r in failed_rows
                            )
                        elif failed_rows and not email_success:
                            email_reason = "; ".join(
                                f"{r['email']}: {r.get('error') or 'failed'}" for r in failed_rows
                            )
                    else:
                        email_success = True
                        for em in email_list:
                            delivery_data['email_delivery']['messages'].append({
                                'customer_name': customer_name,
                                'email': em,
                                'status': 'sent',
                                'error': '',
                                'time_ist': datetime.now().strftime('%H:%M:%S'),
                            })
                    print(f"    ✓ Email sent successfully")
                except Exception as email_error:
                    email_reason = str(email_error)
                    email_success = False
                    print(f"    ✗ Email failed: {email_reason}")
                    for em in email_list:
                        delivery_data['email_delivery']['messages'].append({
                            'customer_name': customer_name,
                            'email': em,
                            'status': 'failed',
                            'error': email_reason,
                            'time_ist': datetime.now().strftime('%H:%M:%S'),
                        })
                    import traceback
                    print(f"      Error details: {traceback.format_exc()}")
            else:
                email_reason = "Email address not available"
                email_success = False
                record_contact_missing_email(delivery_data, customer_name, email_reason)
                print(f"    ✗ Email skipped: {email_reason}")
            
            # Try sending WhatsApp - support multiple mobile numbers
            whatsapp_numbers = mobile_list if mobile_list else ([customer_phone] if customer_phone and customer_phone.strip() else [])
            whatsapp_success_count = 0
            whatsapp_failed_numbers = []
            
            if not whatsapp_enabled:
                whatsapp_reason = "WhatsApp disabled in config.json (WHATSAPP_ENABLED=false)"
                whatsapp_success = False
                print(f"    ⏭ WhatsApp skipped: {whatsapp_reason}")
                if not whatsapp_numbers:
                    record_contact_missing_whatsapp(
                        delivery_data, customer_name, "Phone number not available"
                    )
            elif whatsapp_numbers:
                for phone_idx, phone_num in enumerate(whatsapp_numbers, 1):
                    if not phone_num or not phone_num.strip():
                        continue
                    
                    try:
                        total_numbers = len(whatsapp_numbers)
                        if total_numbers > 1:
                            print(f"    → Sending WhatsApp to {phone_num} ({phone_idx}/{total_numbers})")
                        else:
                            print(f"    → Sending WhatsApp to {phone_num}")
                        
                        # Create a copy of customer_data with this specific phone number
                        customer_data_with_phone = customer_data.copy()
                        customer_data_with_phone['customer_phone'] = phone_num
                        
                        send_whatsapp(customer_data_with_phone)
                        whatsapp_success_count += 1
                        # Map phone -> name for WhatsApp delivery report page
                        delivery_data['phone_to_customer'][phone_num.strip()] = customer_name
                        
                        # Add delay between multiple WhatsApp messages to same customer
                        if phone_idx < len(whatsapp_numbers):
                            delay_between = config.get('WHATSAPP_DELAY_BETWEEN_NUMBERS', 5)  # Default 5 seconds between numbers
                            print(f"    ⏱️  Waiting {delay_between} seconds before next number...")
                            time.sleep(delay_between)
                        
                    except Exception as whatsapp_error:
                        error_msg = str(whatsapp_error)
                        whatsapp_failed_numbers.append(f"{phone_num}: {error_msg}")
                        print(f"    ✗ WhatsApp failed for {phone_num}: {error_msg}")
                        
                        # If Error 131049 or 63049 (rate limiting), wait longer before next attempt
                        if "131049" in error_msg or "63049" in error_msg or "ecosystem health" in error_msg.lower():
                            print(f"    ⚠️  Meta rate limiting detected (Error 63049/131049) - waiting 10 minutes before next message...")
                            time.sleep(600)  # Wait 10 minutes for Error 63049
                
                # Determine overall WhatsApp success
                whatsapp_success = whatsapp_success_count > 0
                if whatsapp_success_count == len(whatsapp_numbers):
                    whatsapp_reason = ""
                elif whatsapp_success_count > 0:
                    whatsapp_reason = f"Partial success: {whatsapp_success_count}/{len(whatsapp_numbers)} delivered. Failed: {', '.join(whatsapp_failed_numbers)}"
                else:
                    whatsapp_reason = f"All failed: {', '.join(whatsapp_failed_numbers)}"
                
                # Add delay after all WhatsApp messages for this customer to avoid Meta rate limiting
                whatsapp_delay = config.get('WHATSAPP_DELAY_SECONDS', 60)  # Default 60 seconds
                if i < len(customer_list):  # Don't delay after last customer
                    print(f"    ⏱️  Waiting {whatsapp_delay} seconds to avoid rate limiting...")
                    time.sleep(whatsapp_delay)
            elif not whatsapp_numbers:
                whatsapp_reason = "Phone number not available"
                whatsapp_success = False
                record_contact_missing_whatsapp(delivery_data, customer_name, whatsapp_reason)
                print(f"    ✗ WhatsApp skipped: {whatsapp_reason}")
            
            # Track delivery status
            # Log reminder if at least one method succeeded
            if email_success or whatsapp_success:
                log_reminder(reminder_key)
                processed_count += 1
                
                # Show detailed status
                email_status_icon = '✓' if email_success else '✗'
                whatsapp_status_icon = '✓' if whatsapp_success else '✗'
                print(f"    ✓ Reminders sent (Email: {email_status_icon}, WhatsApp: {whatsapp_status_icon})")
                
                # If one failed, show the reason
                if not email_success and email_reason:
                    print(f"      ⚠️  Email failed: {email_reason}")
                if not whatsapp_success and whatsapp_reason:
                    print(f"      ⚠️  WhatsApp failed: {whatsapp_reason}")
                
                # Track in delivery data - mark as successful if at least one worked
                # but include the actual status of each
                delivery_data['successful'].append({
                    'customer': customer_name,
                    'phones': whatsapp_numbers,
                    'emails': email_list,
                    'whatsapp_status': (
                        'disabled' if not whatsapp_enabled
                        else ('sent' if whatsapp_success else 'failed')
                    ),
                    'email_status': 'sent' if email_success else 'failed',
                    'email_error': email_reason if not email_success and email_reason else None,
                    'whatsapp_error': whatsapp_reason if not whatsapp_success and whatsapp_reason else None
                })
            else:
                print(f"    ❌ Both email and WhatsApp failed")
                error_count += 1
                
                # Determine primary reason
                if not customer_email and not customer_phone:
                    reason = "Email and phone not available"
                elif not customer_email:
                    reason = f"Email not available. WhatsApp: {whatsapp_reason}"
                elif not customer_phone:
                    reason = f"Phone not available. Email: {email_reason}"
                else:
                    reason = f"Email: {email_reason}, WhatsApp: {whatsapp_reason}"
                
                delivery_data['failed'].append({
                    'customer': customer_name,
                    'reason': reason,
                    'whatsapp_status': '✗',
                    'email_status': '✗'
                })
            
        except Exception as e:
            print(f"    ❌ Unexpected error: {str(e)}")
            error_count += 1
            delivery_data['failed'].append({
                'customer': customer_name,
                'reason': f"Unexpected error: {str(e)}",
                'whatsapp_status': '✗',
                'email_status': '✗'
            })
            continue
    
    # Ensure delivery_data is properly structured
    if 'total_customers' not in delivery_data or delivery_data['total_customers'] == 0:
        # Recalculate if not set or zero
        if all_master_contacts:
            delivery_data['total_customers'] = len(all_master_contacts)
        else:
            delivery_data['total_customers'] = len(customers) + (len(unmatched_customers) if unmatched_customers else 0)
        
        # Add unmatched customers (customers with invoices but NOT in master_contacts.csv)
        if unmatched_customers:
            delivery_data['total_customers'] += len(unmatched_customers)
    
    print(f"\n  📊 Delivery tracking summary:")
    print(f"     Successful: {len(delivery_data.get('successful', []))}")
    print(f"     Failed: {len(delivery_data.get('failed', []))}")
    print(f"     Skipped: {len(delivery_data.get('skipped', []))}")
    
    return processed_count, skipped_count, error_count, delivery_data


def show_summary(processed_count, skipped_count, error_count):
    """Display a comprehensive summary of the reminder process."""
    print_step(4, "Process Summary")
    
    total_processed = processed_count + skipped_count + error_count
    
    print(f"  📊 REMINDER RESULTS")
    print(f"    • Total customers processed: {total_processed}")
    print(f"    • Customer reminders sent: {processed_count}")
    print(f"    • Customers skipped: {skipped_count}")
    if error_count > 0:
        print(f"    • Errors: {error_count}")
    
    # Show reminder statistics
    try:
        stats = get_reminder_stats()
        print(f"\n  📈 OVERALL STATISTICS")
        print(f"    • Total customers tracked: {stats['total_invoices_tracked']}")
        print(f"    • Total customer reminders sent (all time): {stats['total_reminders_sent']}")
        print(f"    • Average reminders per customer: {stats['average_reminders']}")
    except Exception as e:
        print(f"    Error loading statistics: {str(e)}")
    
    print(f"\n  🎯 NEXT STEPS")
    if processed_count > 0:
        config = load_config()
        interval = config.get('REMINDER_INTERVAL_DAYS', 7)
        print(f"    • Next reminder check: Run again in {interval} days")
        print(f"    • Monitor payments and mark invoices as paid when received")
    
    print(f"    • To mark an invoice as paid: python mark_paid.py [invoice_id]")
    print(f"    • To see unpaid invoices: python mark_paid.py list")
    
    print()


def main():
    """Main function for the offline reminder system."""
    print_header()
    
    try:
        # Step 1: Check requirements
        if not check_requirements():
            sys.exit(1)
        
        # Step 2: Load invoices and group by customer
        customers, master_contacts, unmatched_customers = process_invoices()
        if not customers and not master_contacts:
            show_summary(0, 0, 0)
            return
        
        # Step 3: Send reminders with tracking
        processed_count, skipped_count, error_count, delivery_data = send_reminders(customers, master_contacts, unmatched_customers)
        
        # Step 4: Show summary
        show_summary(processed_count, skipped_count, error_count)
        
        # Step 5: Generate PDF reports
        try:
            from report_generator import generate_reminder_report, generate_quick_summary
            from invoice_pdf_generator import generate_all_customer_pdfs
            
            print_step(5, "Generating PDF reports")
            
            # Generate individual customer invoice PDFs
            print("\n  📄 Generating individual customer invoice PDFs...")
            customer_pdf_files = generate_all_customer_pdfs(customers)
            
            if customer_pdf_files:
                print(f"  ✅ Generated {len(customer_pdf_files)} customer invoice PDFs")
                print(f"  📁 PDFs saved in: output/pdfs/")
            
            # Generate summary report
            print("\n  📊 Generating summary report...")
            summary_pdf_filename = generate_reminder_report(customers, processed_count, skipped_count, error_count)
            
            if summary_pdf_filename:
                print(f"  ✅ Summary report saved: {summary_pdf_filename}")
            
            # Generate console summary
            generate_quick_summary(customers, processed_count, skipped_count, error_count)
            
        except ImportError:
            print("  ⚠️  PDF generation requires reportlab library")
            print("  💡 Install with: pip install reportlab")
        except Exception as e:
            print(f"  ❌ Error generating PDFs: {str(e)}")
            import traceback
            traceback.print_exc()
        
        # Generate delivery status report (separate try-except to ensure it always runs)
        print("\n  📊 Generating delivery status report...")
        try:
            from delivery_report_generator import (
                generate_delivery_report,
                fetch_whatsapp_delivery_status,
            )
            
            # Ensure delivery_data has required structure
            if not delivery_data:
                print("  ⚠️  No delivery data available for report")
                print("  💡 This might indicate an issue with reminder tracking")
            else:
                print(f"  📋 Delivery data summary:")
                print(f"     - Successful: {len(delivery_data.get('successful', []))}")
                print(f"     - Failed: {len(delivery_data.get('failed', []))}")
                print(f"     - Skipped: {len(delivery_data.get('skipped', []))}")

                report_config = load_config()
                whatsapp_enabled = report_config.get('WHATSAPP_ENABLED', True)

                # Wait briefly so Twilio/WhatsApp can update delivery receipts
                if whatsapp_enabled:
                    wait_secs = 45
                    print(f"  ⏳ Waiting {wait_secs}s for WhatsApp delivery receipts from Twilio...")
                    time.sleep(wait_secs)

                # Finalize email delivery summary for report page
                from delivery_report_generator import finalize_email_delivery
                delivery_data['email_delivery'] = finalize_email_delivery(
                    delivery_data.get('email_delivery')
                )
                em = delivery_data.get('email_delivery') or {}
                es = em.get('summary') or {}
                print(f"  📧 Email delivery rows: {es.get('total', 0)} "
                      f"(sent {es.get('sent', 0)}, failed {es.get('failed', 0)})")

                if whatsapp_enabled:
                    print("  📱 Fetching actual WhatsApp delivery status from Twilio...")
                    run_start = delivery_data.get('run_started_at')
                    delivery_data['whatsapp_delivery'] = fetch_whatsapp_delivery_status(
                        since=run_start,
                        run_phone_to_customer=delivery_data.get('phone_to_customer'),
                    )
                else:
                    from delivery_report_generator import _empty_whatsapp_delivery
                    delivery_data['whatsapp_delivery'] = _empty_whatsapp_delivery(
                        'WhatsApp reminders are disabled in config.json (WHATSAPP_ENABLED=false).'
                    )
                wa = delivery_data.get('whatsapp_delivery') or {}
                if wa.get('error'):
                    print(f"  ⚠️  Twilio status fetch warning: {wa['error']}")
                else:
                    s = wa.get('summary') or {}
                    print(f"     - WhatsApp messages: {s.get('total', 0)}")
                    print(f"     - Read/Delivered: {s.get('read', 0) + s.get('delivered', 0)}")
                    print(f"     - Undelivered/Failed: {s.get('undelivered', 0) + s.get('failed', 0)}")
                
                delivery_report_path = generate_delivery_report(delivery_data)
                
                if delivery_report_path:
                    print(f"  ✅ Delivery report saved: {delivery_report_path}")
                    print(f"  📋 Report includes Email/WhatsApp submit status + Twilio delivery receipts")
                    print(f"  📂 Full path: {os.path.abspath(delivery_report_path)}")
                else:
                    print("  ⚠️  Delivery report generation returned no path")
                    print("  💡 Check error messages above for details")
        except Exception as report_error:
            print(f"  ❌ Error generating delivery report: {str(report_error)}")
            import traceback
            traceback.print_exc()
        
        # Final message
        print("=" * 60)
        print("BusyPayBot reminder process completed successfully!")
        print(f"Timestamp: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}")
        print("=" * 60)
        
    except KeyboardInterrupt:
        print("\n\nProcess interrupted by user.")
        print("No reminders were lost - you can run the process again safely.")
        sys.exit(1)
        
    except Exception as e:
        print(f"\n❌ An unexpected error occurred: {str(e)}")
        print("Please check your configuration and CSV file, then try again.")
        sys.exit(1)
        
    finally:
        # Keep window open on Windows if run from batch file
        if os.name == 'nt' and len(sys.argv) == 1:
            input("\nPress Enter to close this window...")


if __name__ == "__main__":
    main() 
"""
Email sender module for sending invoice reminder emails.
Uses configuration from config.json for offline operation on Windows PC.
"""

import json
import smtplib
import ssl
import time
import uuid
from datetime import datetime
from email.mime.text import MIMEText
from email.mime.multipart import MIMEMultipart
from company_config_loader import get_company_config


def load_config():
    """Load email configuration from config.json file."""
    try:
        with open('config.json', 'r') as f:
            return json.load(f)
    except FileNotFoundError:
        print("Error: config.json not found. Please create the configuration file.")
        raise
    except json.JSONDecodeError:
        print("Error: Invalid JSON in config.json file.")
        raise


def send_email(customer_data):
    """
    Send a consolidated email reminder for all overdue invoices for a customer using SMTP.
    Supports multiple email addresses separated by comma in master_contacts.csv.
    
    Args:
        customer_data (dict): Customer dictionary containing all overdue invoices and details
        
    Returns:
        bool: True if email was sent successfully to at least one recipient, False otherwise
        
    Raises:
        Exception: If there's an error sending the email
    """
    try:
        # Extract customer details
        customer_name = customer_data.get('customer_name')
        total_amount = customer_data.get('total_amount')
        invoices = customer_data.get('invoices', [])
        
        # Get email list - support both single email and multiple emails
        email_list = customer_data.get('email_list', [])
        customer_email = customer_data.get('customer_email', '')
        
        # If email_list is empty but customer_email exists, use it
        if not email_list and customer_email:
            # Check if customer_email contains comma (multiple emails)
            if ',' in customer_email:
                email_list = [e.strip() for e in customer_email.split(',') if e.strip()]
            else:
                email_list = [customer_email.strip()] if customer_email.strip() else []
        
        # Validate required fields
        if not customer_name or not invoices:
            raise ValueError("Missing required customer fields for email")
        
        if not email_list:
            raise ValueError(f"No valid email addresses found for {customer_name}")
        
        # Validate all email addresses
        valid_emails = []
        for email in email_list:
            if _is_valid_email(email):
                valid_emails.append(email)
            else:
                print(f"  ⚠ Warning: Invalid email address '{email}' for {customer_name}, skipping...")
        
        if not valid_emails:
            raise ValueError(f"No valid email addresses found for {customer_name}")
        
        # Load email configuration
        config = load_config()
        sender_email = config.get('SENDER_EMAIL')
        app_password = config.get('APP_PASSWORD')
        smtp_server = config.get('SMTP_SERVER', 'smtp.gmail.com')
        smtp_port = config.get('SMTP_PORT', 587)
        
        if not sender_email or not app_password:
            raise ValueError("Email credentials not found in config.json")
        
        # Send email to all valid recipients; collect per-address status for delivery report
        success_count = 0
        failed_count = 0
        results = []
        
        for email in valid_emails:
            send_time = datetime.now().strftime('%H:%M:%S')
            try:
                # Format the email content
                subject, body = _format_consolidated_email_content(
                    customer_name, email, customer_data.get('customer_phone', 'N/A'), invoices, total_amount
                )
                
                if len(valid_emails) > 1:
                    print(f"Sending email to {email} ({success_count + 1}/{len(valid_emails)})...")
                else:
                    print(f"Sending email to {email}...")
                print(f"Subject: {subject}")
                
                # Create email message with unique identifiers to prevent email collapsing
                message = MIMEMultipart("alternative")
                message["Subject"] = subject
                message["From"] = sender_email
                message["To"] = email
                # Add unique Message-ID to prevent email clients from collapsing similar emails
                message["Message-ID"] = f"<{uuid.uuid4()}@jldminerals.com>"
                message["Date"] = datetime.now().strftime('%a, %d %b %Y %H:%M:%S %z')
                
                # Create the HTML and/or text part
                html_part = MIMEText(body, "html")
                message.attach(html_part)
                
                # Create secure connection and send email
                context = ssl.create_default_context()
                with smtplib.SMTP(smtp_server, smtp_port) as server:
                    server.starttls(context=context)
                    server.login(sender_email, app_password)
                    server.sendmail(sender_email, email, message.as_string())
                
                success_count += 1
                results.append({
                    'email': email,
                    'status': 'sent',
                    'error': '',
                    'time_ist': send_time,
                })
                
                # Small delay between emails to prevent email client rendering issues
                # This helps Gmail and other clients properly render each email separately
                time.sleep(1)  # 1 second delay between emails
                
            except Exception as e:
                failed_count += 1
                print(f"  ✗ Failed to send to {email}: {str(e)}")
                results.append({
                    'email': email,
                    'status': 'failed',
                    'error': str(e),
                    'time_ist': send_time,
                })
                # Continue to next email instead of failing completely
        
        # Report results
        if success_count > 0:
            if len(valid_emails) > 1:
                print(f"✓ Email reminder sent successfully to {customer_name}")
                sent_addrs = [r['email'] for r in results if r['status'] == 'sent']
                print(f"  ✅ Sent to {success_count} recipient(s): {', '.join(sent_addrs)}")
                if failed_count > 0:
                    print(f"  ⚠ Failed to send to {failed_count} recipient(s)")
            else:
                print(f"✓ Email reminder sent successfully to {customer_name} ({valid_emails[0]})")
            return results
        else:
            raise Exception(f"Failed to send email to any recipient for {customer_name}")
        
    except Exception as e:
        email_str = ', '.join(email_list) if email_list else customer_email
        print(f"✗ Failed to send email to {email_str}: {str(e)}")
        raise


def _format_consolidated_email_content(customer_name, customer_email, customer_phone, invoices, total_amount):
    """
    Format the consolidated email subject and body for multiple overdue invoices in HTML format.
    Matches the PDF design with brand colors and same sections.
    
    Args:
        customer_name (str): Name of the customer
        customer_email (str): Email of the customer
        customer_phone (str): Phone of the customer
        invoices (list): List of overdue invoice dictionaries
        total_amount (float): Total amount across all invoices
        
    Returns:
        tuple: (subject, body) - Email subject and HTML body
    """
    # Load company-specific configuration
    company_config = get_company_config()
    invoice_count = len(invoices)
    
    # Subject - Use company display name from config
    company_display_name = company_config.get('company_display_name', 'Company')
    subject = f"Payment Reminder - {company_display_name}"
    
    # Create HTML invoice table rows with inline styles (prevents Gmail collapse)
    invoice_rows = ""
    row_num = 0
    for invoice in invoices:
        row_num += 1
        bg_color = '#e8e5f2' if row_num % 2 == 1 else 'white'
        invoice_rows += f"""
        <tr style="background-color: {bg_color};">
            <td style="padding: 10px; border: 1px solid #e0e0e0; text-align: center; color: #333333;">{invoice['id']}</td>
            <td style="padding: 10px; border: 1px solid #e0e0e0; text-align: center; color: #333333;">{invoice['invoice_date']}</td>
            <td style="padding: 10px; border: 1px solid #e0e0e0; text-align: center; color: #333333;">{invoice['days_overdue']}</td>
            <td style="padding: 10px; border: 1px solid #e0e0e0; text-align: center; color: #333333;">Rs. {invoice['amount']:,.2f}</td>
        </tr>"""
    
    # Create the HTML email body matching PDF design
    # Add unique identifier in HTML to prevent email client collapsing
    unique_id = f"email-{datetime.now().strftime('%Y%m%d%H%M%S%f')}"
    company_display_name = company_config.get('company_display_name', 'Company')
    
    body = f"""
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-email-id" content="{unique_id}">
    <style>
        body {{ font-family: Helvetica, Arial, sans-serif; line-height: 1.6; color: #333333; background-color: #f5f5f5; margin: 0; padding: 0; }}
        .container {{ max-width: 650px; margin: 30px auto; padding: 40px; background-color: white; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }}
        .company-name {{ color: #2b235e; font-size: 18px; font-weight: bold; text-align: center; margin-bottom: 15px; }}
        .header {{ color: #2b235e; font-size: 16px; text-align: center; margin-bottom: 8px; }}
        .date {{ color: #2b235e; font-size: 12px; text-align: center; margin-bottom: 25px; }}
        .section {{ margin: 25px 0; }}
        .section-heading {{ color: #2b235e; font-size: 14px; font-weight: bold; margin-bottom: 12px; }}
        .card {{ border: 1.5px solid #2b235e; background-color: white; padding: 0; margin-bottom: 20px; border-radius: 3px; }}
        .card-row {{ padding: 12px; border-bottom: 0.5px solid #e0e0e0; word-wrap: break-word; }}
        .card-row:last-child {{ border-bottom: none; }}
        .card-row:nth-child(odd) {{ background-color: #e8e5f2; }}
        .card-label {{ color: #2b235e; font-weight: bold; display: inline-block; width: 180px; vertical-align: top; }}
        .invoice-table {{ width: 100%; border-collapse: collapse; border: 1.5px solid #2b235e; border-radius: 3px; }}
        .invoice-table th {{ background-color: #2b235e; color: white; padding: 10px; border: 0.5px solid #e0e0e0; text-align: center; font-weight: bold; font-size: 12px; }}
        .invoice-table td {{ padding: 10px; border: 0.5px solid #e0e0e0; text-align: center; font-size: 12px; }}
        .invoice-table tr:nth-child(odd) {{ background-color: #e8e5f2; }}
        .total-row {{ background-color: #e8e5f2 !important; color: #2b235e; font-weight: bold; }}
        .footer {{ margin-top: 30px; padding-top: 15px; border-top: 1.5px solid #2b235e; font-size: 11px; color: #666; text-align: center; font-style: italic; }}
        
        /* Mobile Responsive Styles */
        @media only screen and (max-width: 600px) {{
            .container {{ padding: 20px !important; margin: 10px !important; }}
            .company-name {{ font-size: 16px !important; color: #2b235e !important; }}
            .header {{ font-size: 14px !important; color: #2b235e !important; }}
            .date {{ font-size: 11px !important; color: #2b235e !important; }}
            .section-heading {{ font-size: 13px !important; color: #2b235e !important; }}
            .card-label {{ display: block !important; width: 100% !important; margin-bottom: 5px; color: #2b235e !important; }}
            .card-row {{ padding: 10px !important; color: #333333 !important; }}
            .invoice-table {{ font-size: 11px !important; }}
            .invoice-table th {{ padding: 8px 4px !important; font-size: 11px !important; color: white !important; background-color: #2b235e !important; }}
            .invoice-table td {{ padding: 8px 4px !important; font-size: 11px !important; color: #333333 !important; }}
            .total-row td {{ color: #2b235e !important; }}
            p {{ font-size: 14px !important; color: #333333 !important; }}
        }}
        
        @media only screen and (max-width: 400px) {{
            .container {{ padding: 15px !important; }}
            .company-name {{ font-size: 14px !important; color: #2b235e !important; }}
            .header {{ font-size: 13px !important; color: #2b235e !important; }}
            .invoice-table th {{ padding: 6px 2px !important; font-size: 10px !important; color: white !important; }}
            .invoice-table td {{ padding: 6px 2px !important; font-size: 10px !important; color: #333333 !important; }}
            .total-row td {{ color: #2b235e !important; }}
        }}
    </style>
</head>
<body>
    <div class="container" id="{unique_id}">
        <!-- Company Name -->
        <div class="company-name">{company_display_name}</div>
        
        <!-- Header -->
        <div class="header">Payment Reminder Statement</div>
        <div class="date">{datetime.now().strftime('%d %B %Y')}</div>
        
        <!-- Greeting -->
        <p style="margin: 25px 0 15px 0; color: #333333;">Dear {customer_name},</p>
        
        <p style="margin: 15px 0; color: #333333;">We hope this email finds you well. This is a gentle reminder regarding <strong>{invoice_count} outstanding invoice(s)</strong> that require your attention.</p>
        
        <!-- Customer Details Card -->
        <div class="section">
            <div class="card">
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: #e8e5f2;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Customer Name:</span> <span style="color: #333333;">{customer_name}</span></div>
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: white;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Email:</span> <span style="color: #333333;">{customer_email}</span></div>
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: #e8e5f2;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Phone:</span> <span style="color: #333333;">{customer_phone}</span></div>
                <div class="card-row" style="padding: 12px; background-color: white;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Total Outstanding:</span> <span style="color: #333333;">Rs. {total_amount:,.2f}</span></div>
            </div>
        </div>
        
        <!-- Overdue Invoices Section - wrapped in card border like other sections -->
        <div class="section" style="display: block;">
            <div class="section-heading" style="color: #2b235e; font-size: 14px; font-weight: bold; margin-bottom: 12px;">Overdue Invoices</div>
            <div style="border: 1.5px solid #2b235e; border-radius: 3px; overflow: hidden; background-color: white;">
                <div style="overflow-x: auto;">
                    <table class="invoice-table" role="presentation" style="width: 100%; border-collapse: collapse; margin: 0; border: none;">
                        <thead>
                            <tr>
                                <th style="background-color: #2b235e; color: white; padding: 10px; border: 0.5px solid #e0e0e0; text-align: center; font-weight: bold; font-size: 12px;">Invoice No.</th>
                                <th style="background-color: #2b235e; color: white; padding: 10px; border: 0.5px solid #e0e0e0; text-align: center; font-weight: bold; font-size: 12px;">Date</th>
                                <th style="background-color: #2b235e; color: white; padding: 10px; border: 0.5px solid #e0e0e0; text-align: center; font-weight: bold; font-size: 12px;">Days Overdue</th>
                                <th style="background-color: #2b235e; color: white; padding: 10px; border: 0.5px solid #e0e0e0; text-align: center; font-weight: bold; font-size: 12px;">Amount (Rs.)</th>
                            </tr>
                        </thead>
                        <tbody>
                            {invoice_rows}
                            <tr class="total-row" style="background-color: #e8e5f2; color: #2b235e; font-weight: bold;">
                                <td colspan="3" style="text-align: center; padding: 12px; color: #2b235e; border: 0.5px solid #e0e0e0;">TOTAL:</td>
                                <td style="text-align: center; padding: 12px; color: #2b235e; border: 0.5px solid #e0e0e0;">Rs. {total_amount:,.2f}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <p style="margin: 20px 0; color: #333333;">Please process these payments at your earliest convenience.</p>
        
        <!-- Payment Details Card -->
        <div class="section">
            <div class="section-heading" style="color: #2b235e; font-size: 14px; font-weight: bold; margin-bottom: 12px;">Payment Details</div>
            <div class="card">
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: #e8e5f2;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Bank Name:</span> <span style="color: #333333;">{company_config.get('bank_name', 'Bank Name')}</span></div>
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: white;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Account Name:</span> <span style="color: #333333;">{company_config.get('account_name', 'Account Name')}</span></div>
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: #e8e5f2;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Account Number:</span> <span style="color: #333333;">{company_config.get('account_number', 'Account Number')}</span></div>
                <div class="card-row" style="padding: 12px; background-color: white;"><span class="card-label" style="color: #2b235e; font-weight: bold;">IFSC Code:</span> <span style="color: #333333;">{company_config.get('ifsc_code', 'IFSC Code')}</span></div>
            </div>
        </div>
        
        <!-- Contact Us Card -->
        <div class="section">
            <div class="section-heading" style="color: #2b235e; font-size: 14px; font-weight: bold; margin-bottom: 12px;">Contact Us</div>
            <div class="card">
                <div class="card-row" style="padding: 12px; border-bottom: 0.5px solid #e0e0e0; background-color: #e8e5f2;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Email:</span> <span style="color: #333333;">{company_config.get('company_email', 'Email')}</span></div>
                <div class="card-row" style="padding: 12px; background-color: white;"><span class="card-label" style="color: #2b235e; font-weight: bold;">Phone:</span> <span style="color: #333333;">{company_config.get('company_phone', 'Phone')}</span></div>
            </div>
        </div>
        
        <p style="margin: 25px 0 15px 0; color: #333333;">We appreciate your prompt attention to this matter and thank you for your continued business.</p>
        
        <p style="margin: 15px 0; color: #333333;">Best regards,<br>
        <strong style="color: #333333;">{company_config.get('accountant_name', 'Accounting Team')}</strong><br>
        <span style="color: #333333;">{company_config.get('company_display_name', 'Company Name')}</span></p>
        
        <p style="margin: 20px 0 15px 0; color: #666; font-size: 12px; font-style: italic;">If payment has already been made, please disregard this email.</p>
        
        <!-- Footer -->
        <div class="footer">
            This is an automated email. Please do not reply directly to this message.<br>
            Generated on: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}
        </div>
    </div>
</body>
</html>"""
    
    return subject, body


def _format_email_content(customer_name, invoice_id, amount, currency, due_date, description):
    """
    Format the email subject and body for the reminder (legacy function for backward compatibility).
    
    Args:
        customer_name (str): Name of the customer
        invoice_id (str): Invoice identifier
        amount (float): Invoice amount
        currency (str): Currency code
        due_date (str): Due date of the invoice
        description (str): Description of services/products
        
    Returns:
        tuple: (subject, body) strings for the email
    """
    subject = f"Payment Reminder - Invoice {invoice_id} Due"
    
    body = f"""Dear {customer_name},

We hope this email finds you well. This is a friendly reminder regarding an outstanding invoice that requires your attention.

INVOICE DETAILS
================
Invoice Number: {invoice_id}
Amount Due: {currency} {amount:,.2f}
Due Date: {due_date}
Description: {description}

PAYMENT INSTRUCTIONS
===================
Please process this payment at your earliest convenience to avoid any late fees or service interruptions.

If you have any questions about this invoice or need assistance with payment arrangements, please don't hesitate to contact our billing department.

PAYMENT OPTIONS
===============
• Online payment portal: [Your payment portal URL]
• Bank transfer: [Your bank details]
• Check payment: [Your mailing address]

We appreciate your prompt attention to this matter and thank you for your continued business.

Best regards,
The Billing Team
BusyPayBot Automated Reminder System

---
This is an automated email. Please do not reply directly to this message.
Generated on: {datetime.now().strftime("%Y-%m-%d %H:%M:%S")}"""
    
    return subject, body


def _is_valid_email(email):
    """
    Basic email validation.
    
    Args:
        email (str): Email address to validate
        
    Returns:
        bool: True if email appears valid
    """
    if not email or '@' not in email:
        return False
    
    parts = email.split('@')
    if len(parts) != 2:
        return False
    
    local, domain = parts
    if not local or not domain or '.' not in domain:
        return False
    
    return True


def send_bulk_email(invoices):
    """
    Send email reminders for multiple invoices.
    
    Args:
        invoices (list): List of invoice dictionaries
        
    Returns:
        dict: Results summary with success/failure counts
    """
    results = {
        "total": len(invoices),
        "successful": 0,
        "failed": 0,
        "failed_invoices": []
    }
    
    for invoice in invoices:
        try:
            send_email(invoice)
            results["successful"] += 1
        except Exception as e:
            results["failed"] += 1
            results["failed_invoices"].append({
                "invoice_id": invoice.get('id'),
                "error": str(e)
            })
    
    return results


def send_test_email(test_address="test@example.com"):
    """
    Send a test email to verify email functionality.
    
    Args:
        test_address (str): Email address to send test email to
        
    Returns:
        bool: True if test email was sent successfully
    """
    test_invoice = {
        "id": "TEST-001",
        "customer_name": "Test Customer",
        "customer_email": test_address,
        "amount": 100.00,
        "currency": "USD",
        "due_date": datetime.now().strftime("%Y-%m-%d"),
        "description": "Test Service"
    }
    
    try:
        return send_email(test_invoice)
    except Exception as e:
        print(f"Test email failed: {str(e)}")
        return False 
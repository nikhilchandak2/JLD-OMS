"""
Enhanced WhatsApp sender module with PDF attachment support.
Uses Twilio WhatsApp Business API with approved media template.
Integrates with existing invoice_pdf_generator and S3 upload.
"""

import json
import os
import boto3
import requests
from twilio.rest import Client
from twilio.base.exceptions import TwilioException
from botocore.client import Config
from invoice_pdf_generator import generate_customer_invoice_pdf
from company_config_loader import get_company_config
from url_shortener import shorten_url_with_fallback


def load_config():
    """Load configuration from config.json file."""
    try:
        with open('config.json', 'r') as f:
            return json.load(f)
    except FileNotFoundError:
        print("Error: config.json not found. Please create the configuration file.")
        raise
    except json.JSONDecodeError:
        print("Error: Invalid JSON in config.json file.")
        raise


def upload_pdf_to_s3(pdf_path, bucket="jld-reminders", region="ap-south-1", expire_seconds=86400, aws_access_key_id=None, aws_secret_access_key=None):
    """
    Upload PDF to S3 and generate presigned URL.
    
    Args:
        pdf_path: Local path to PDF file
        bucket: S3 bucket name
        region: AWS region
        expire_seconds: URL expiration time (24 hours default)
        aws_access_key_id: Optional AWS key (from config.json)
        aws_secret_access_key: Optional AWS secret (from config.json)
        
    Returns:
        str: Presigned URL for the PDF
    """
    try:
        # Prefer keys from config.json so WhatsApp works after PC transfer
        # without requiring Windows env vars / ~/.aws/credentials.
        if not aws_access_key_id or not aws_secret_access_key:
            try:
                cfg = load_config()
                aws_access_key_id = aws_access_key_id or cfg.get('AWS_ACCESS_KEY_ID')
                aws_secret_access_key = aws_secret_access_key or cfg.get('AWS_SECRET_ACCESS_KEY')
                bucket = cfg.get('S3_BUCKET', bucket) or bucket
                region = cfg.get('S3_REGION', region) or region
            except Exception:
                pass

        client_kwargs = {
            'service_name': 's3',
            'region_name': region,
            'endpoint_url': f'https://s3.{region}.amazonaws.com',
            'config': Config(
                signature_version='s3v4',
                s3={'addressing_style': 'virtual'}
            ),
        }
        if aws_access_key_id and aws_secret_access_key:
            client_kwargs['aws_access_key_id'] = aws_access_key_id
            client_kwargs['aws_secret_access_key'] = aws_secret_access_key
        else:
            raise ValueError(
                'AWS credentials missing. Set AWS_ACCESS_KEY_ID and '
                'AWS_SECRET_ACCESS_KEY in config.json'
            )

        s3 = boto3.client(**client_kwargs)
        
        file_name = os.path.basename(pdf_path)
        key = f"statements/{file_name}"
        
        s3.upload_file(
            pdf_path,
            bucket,
            key,
            ExtraArgs={"ContentType": "application/pdf"}
        )
        
        url = s3.generate_presigned_url(
            ClientMethod="get_object",
            Params={"Bucket": bucket, "Key": key},
            ExpiresIn=expire_seconds,
            HttpMethod="GET"
        )
        
        return url
    except Exception as e:
        print(f"  ❌ S3 upload failed: {e}")
        raise


def send_whatsapp(customer_data):
    """
    Send WhatsApp reminder with PDF attachment using approved media template.
    This is the main function called by main.py.
    
    Args:
        customer_data (dict): Customer dictionary containing invoices and details
        
    Returns:
        bool: True if message was sent successfully
        
    Raises:
        Exception: If there's an error sending the message
    """
    try:
        # Extract customer details
        customer_name = customer_data.get('customer_name')
        customer_phone = customer_data.get('customer_phone')
        total_amount = customer_data.get('total_amount')
        invoices = customer_data.get('invoices', [])
        invoice_count = len(invoices)
        
        # Validate required fields
        if not all([customer_name, customer_phone, invoices]):
            raise ValueError("Missing required customer fields for WhatsApp message")
        
        # Validate phone number format
        if not validate_phone_number(customer_phone):
            raise ValueError(f"Invalid phone number format: {customer_phone}")
        
        # Load Twilio configuration
        config = load_config()
        account_sid = config.get('TWILIO_ACCOUNT_SID')
        auth_token = config.get('TWILIO_AUTH_TOKEN')
        from_whatsapp = config.get('TWILIO_WHATSAPP_FROM')
        text_template_sid = config.get('TWILIO_WA_TEMPLATE_SID')  # Text template with PDF link
        media_template_sid = config.get('TWILIO_WA_MEDIA_TEMPLATE_SID')  # Media template with PDF attachment
        
        if not all([account_sid, auth_token, from_whatsapp]):
            raise ValueError("Twilio credentials not found in config.json")
        
        # Check if text template with PDF link is configured
        use_pdf_links = config.get('USE_PDF_LINKS', True)
        
        print(f"  📄 Generating PDF for {customer_name}...")
        
        # Generate PDF invoice for customer
        pdf_path = generate_customer_invoice_pdf(customer_data)
        
        if not pdf_path or not os.path.exists(pdf_path):
            print(f"  ❌ PDF generation failed for {customer_name}")
            return False
        
        print(f"  📤 Uploading PDF to S3...")
        
        # Upload PDF to S3 and get presigned URL
        pdf_url = upload_pdf_to_s3(
            pdf_path,
            bucket=config.get('S3_BUCKET', 'jld-reminders'),
            region=config.get('S3_REGION', 'ap-south-1'),
            aws_access_key_id=config.get('AWS_ACCESS_KEY_ID'),
            aws_secret_access_key=config.get('AWS_SECRET_ACCESS_KEY'),
        )
        
        # Shorten the URL for WhatsApp (presigned URLs are very long)
        use_short_url = config.get('SHORTEN_PDF_URLS', True)  # Default: enabled
        if use_short_url:
            print(f"  🔗 Shortening PDF URL...")
            pdf_url = shorten_url_with_fallback(pdf_url)
        
        # Verify PDF URL is accessible
        response = requests.get(pdf_url, timeout=10, stream=True)
        response.close()
        if response.status_code != 200:
            print(f"  ⚠️  PDF URL verification failed (status {response.status_code})")
        
        # Initialize Twilio client
        client = Client(account_sid, auth_token)
        
        # Format phone number for WhatsApp
        to_whatsapp = f"whatsapp:{customer_phone}" if not customer_phone.startswith('whatsapp:') else customer_phone
        
        # Clean customer name (remove any problematic characters)
        clean_customer_name = str(customer_name).strip()
        
        # Load company config for fallback messages
        company_config = get_company_config()
        
        message_instance = None
        
        # Priority 1: Use text template with PDF link variable (if configured)
        if text_template_sid and use_pdf_links:
            print(f"  📱 Sending WhatsApp with text template + PDF link...")
            print(f"    Using template SID: {text_template_sid}")
            
            # Prepare template variables for text template with PDF link
            # Template structure: {{1}} = Customer name, {{2}} = Invoice count, {{3}} = Total amount, {{4}} = PDF link
            template_variables = {
                "1": clean_customer_name,
                "2": str(invoice_count),
                "3": str(int(total_amount)),
                "4": pdf_url  # PDF link as variable
            }
            
            print(f"    Variables: Customer={clean_customer_name[:30]}..., Count={invoice_count}, Amount={int(total_amount)}")
            print(f"    PDF URL length: {len(pdf_url)} chars")
            
            try:
                message_instance = client.messages.create(
                    from_=from_whatsapp,
                    to=to_whatsapp,
                    content_sid=text_template_sid,
                    content_variables=json.dumps(template_variables)
                )
                print(f"    ✅ Sent with text template + PDF link variable")
                print(f"    💡 This works without 24-hour window!")
            except Exception as template_error:
                print(f"    ⚠️  Text template send failed: {str(template_error)[:100]}")
                print(f"    🔄 Falling back to media template or plain text...")
                # Fall through to next priority
        
        # Priority 2: Use media template with PDF attachment (if text template failed or not configured)
        if not message_instance and media_template_sid:
            print(f"  📱 Sending WhatsApp with PDF attachment...")
            print(f"    Using template SID: {media_template_sid}")
            
            # Prepare variables for media template
            variables = {
                "1": clean_customer_name,
                "2": str(invoice_count),
                "3": str(int(total_amount)),
                "4": str(pdf_url)  # Media: PDF document URL
            }
            
            print(f"    Variables: Customer={clean_customer_name[:30]}..., Count={invoice_count}, Amount={int(total_amount)}")
            
            try:
                message_instance = client.messages.create(
                    from_=from_whatsapp,
                    to=to_whatsapp,
                    content_sid=media_template_sid,
                    content_variables=json.dumps(variables)
                )
                print(f"    ✅ Sent with media template (PDF attachment)")
            except Exception as api_error:
                print(f"    ⚠️  Media template failed: {str(api_error)[:100]}")
                # Fall through to plain text fallback
        
        # Priority 3: Fallback to plain text with PDF link (if all templates failed or not configured)
        if not message_instance:
            print(f"    📎 Using plain text with PDF link (fallback mode)")
            message_body = f"""Dear *{clean_customer_name}*,

This is a reminder regarding your outstanding payment.

*Invoice Details:*
• Invoice Count: {invoice_count}
• Total Amount Due: Rs. {int(total_amount)}

Please review your invoice statement by clicking the link below:

{pdf_url}

*Payment Details:*
Bank: {company_config.get('bank_name', 'Bank')}
Account: {company_config.get('account_name', 'Account Name')}
Account No: {company_config.get('account_number', 'Account Number')}
IFSC: {company_config.get('ifsc_code', 'IFSC Code')}

If payment has already been made, please disregard this message.

For queries, contact us at:
📧 {company_config.get('company_email', 'Email')}
📱 {company_config.get('company_phone', 'Phone')}

Best regards,
{company_config.get('accountant_name', 'Accounting Team')}
{company_config.get('company_display_name', 'Company Name')}"""
            
            message_instance = client.messages.create(
                from_=from_whatsapp,
                to=to_whatsapp,
                body=message_body
            )
            print(f"    ✅ Sent with PDF link (no attachment)")
        
        print(f"  ✓ WhatsApp message sent to {customer_name}")
        print(f"    Message SID: {message_instance.sid}")
        print(f"    Status: {message_instance.status}")
        print(f"    PDF: {os.path.basename(pdf_path)}")
        
        # Check for errors
        if hasattr(message_instance, 'error_code') and message_instance.error_code:
            print(f"    ⚠️  Error Code: {message_instance.error_code}")
            print(f"    ⚠️  Error Message: {message_instance.error_message}")
        
        return True
        
    except TwilioException as e:
        print(f"  ✗ Twilio API error for {customer_phone}: {str(e)}")
        raise Exception(f"Twilio API error: {str(e)}")
    except Exception as e:
        print(f"  ✗ Failed to send WhatsApp to {customer_phone}: {str(e)}")
        raise


def send_whatsapp_text_only(customer_data):
    """
    Fallback: Send text-only WhatsApp message (no PDF).
    Used when media template is not configured.
    
    Args:
        customer_data (dict): Customer dictionary containing invoices and details
        
    Returns:
        bool: True if message was sent successfully
    """
    try:
        customer_name = customer_data.get('customer_name')
        customer_phone = customer_data.get('customer_phone')
        total_amount = customer_data.get('total_amount')
        invoices = customer_data.get('invoices', [])
        
        # Format the WhatsApp message
        message = _format_consolidated_whatsapp_message(
            customer_name, invoices, total_amount
        )
        
        # Load Twilio configuration
        config = load_config()
        account_sid = config.get('TWILIO_ACCOUNT_SID')
        auth_token = config.get('TWILIO_AUTH_TOKEN')
        from_whatsapp = config.get('TWILIO_WHATSAPP_FROM')
        
        # Initialize Twilio client
        client = Client(account_sid, auth_token)
        
        # Format phone number for WhatsApp
        to_whatsapp = f"whatsapp:{customer_phone}" if not customer_phone.startswith('whatsapp:') else customer_phone
        
        # Send text-only WhatsApp message
        message_instance = client.messages.create(
            body=message,
            from_=from_whatsapp,
            to=to_whatsapp
        )
        
        print(f"  ✓ Text-only WhatsApp sent to {customer_name}")
        print(f"    Message SID: {message_instance.sid}")
        return True
        
    except Exception as e:
        print(f"  ✗ Failed to send text WhatsApp: {str(e)}")
        raise


def _format_consolidated_whatsapp_message(customer_name, invoices, total_amount):
    """
    Format the consolidated WhatsApp reminder message for multiple overdue invoices.
    
    Args:
        customer_name (str): Name of the customer
        invoices (list): List of overdue invoice dictionaries
        total_amount (float): Total amount across all invoices
        
    Returns:
        str: Formatted WhatsApp message
    """
    # Load company-specific configuration
    company_config = get_company_config()
    company_display_name = company_config.get('company_display_name', 'Company Name')
    
    invoice_count = len(invoices)
    
    # Create invoice list (limit to 5 invoices to keep message concise)
    invoice_list = ""
    display_invoices = invoices[:5]
    
    for i, invoice in enumerate(display_invoices, 1):
        invoice_list += f"\n{i}. Invoice {invoice['id']}: ₹{invoice['amount']:,.2f} ({invoice['days_overdue']} days overdue)"
    
    if len(invoices) > 5:
        remaining = len(invoices) - 5
        invoice_list += f"\n... and {remaining} more invoice(s)"
    
    # Format message
    if invoice_count == 1:
        message = f"""🔔 *Payment Reminder - {company_display_name}*

Hello {customer_name},

You have *1 overdue invoice* that requires your attention:
{invoice_list}

💰 *Total Outstanding: ₹{total_amount:,.2f}*

*Bank Details for Payment:*
Bank: {company_config.get('bank_name', 'Bank Name')}
A/c Name: {company_config.get('account_name', 'Account Name')}
A/c No: {company_config.get('account_number', 'Account Number')}
IFSC: {company_config.get('ifsc_code', 'IFSC Code')}

Please process this payment to avoid late fees.

For queries: accounts@jldminerals.com
📞 +91-9929415700

Thank you! 🙏
_{company_display_name} - Automated Reminder_"""
    else:
        message = f"""🔔 *Payment Reminder - {company_display_name}*

Hello {customer_name},

You have *{invoice_count} overdue invoices* that require your attention:
{invoice_list}

💰 *Total Outstanding: ₹{total_amount:,.2f}*

*Bank Details for Payment:*
Bank: {company_config.get('bank_name', 'Bank Name')}
A/c Name: {company_config.get('account_name', 'Account Name')}
A/c No: {company_config.get('account_number', 'Account Number')}
IFSC: {company_config.get('ifsc_code', 'IFSC Code')}

Please process these payments to avoid late fees.

For queries: accounts@jldminerals.com
📞 +91-9929415700

Thank you! 🙏
_{company_display_name} - Automated Reminder_"""
    
    return message


def validate_phone_number(phone):
    """
    Enhanced validation for Indian phone numbers and international format.
    
    Args:
        phone (str): Phone number to validate
        
    Returns:
        bool: True if phone number appears valid
    """
    if not phone:
        return False
    
    # Remove spaces and common formatting
    cleaned = phone.replace(" ", "").replace("-", "").replace("(", "").replace(")", "")
    
    # Handle Indian numbers
    if cleaned.startswith("+91"):
        return len(cleaned) == 13 and cleaned[3:].isdigit()
    elif cleaned.startswith("91") and len(cleaned) == 12:
        return cleaned.isdigit()
    elif len(cleaned) == 10 and cleaned.isdigit():
        return True
    elif cleaned.startswith("+") and len(cleaned) >= 11 and len(cleaned) <= 16:
        return cleaned[1:].isdigit()
    
    return False


if __name__ == "__main__":
    # Test the enhanced WhatsApp sender
    print("Testing WhatsApp sender with PDF...")
    
    test_customer = {
        'customer_name': 'Test Customer Ltd',
        'customer_email': 'test@example.com',
        'customer_phone': '+918387079292',
        'invoices': [
            {'id': 'INV001', 'invoice_date': '01-01-2024', 'due_date': '31-01-2024', 'amount': 15000, 'days_overdue': 90},
            {'id': 'INV002', 'invoice_date': '15-01-2024', 'due_date': '15-02-2024', 'amount': 25000, 'days_overdue': 75}
        ],
        'total_amount': 40000
    }
    
    try:
        success = send_whatsapp(test_customer)
        if success:
            print("\n✅ Test successful! WhatsApp with PDF sent.")
        else:
            print("\n❌ Test failed!")
    except Exception as e:
        print(f"\n❌ Test error: {e}")


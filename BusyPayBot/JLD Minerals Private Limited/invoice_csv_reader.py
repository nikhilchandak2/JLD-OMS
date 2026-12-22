"""
Invoice CSV Reader Module
Reads invoice data from CSV file and filters for overdue invoices based on credit period.
Replaces the mock API with real CSV data input for offline operation.
Now supports master contact CSV and weekly Busy export matching.
"""

import csv
import json
import os
from datetime import datetime, timedelta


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


def _format_indian_phone_number(phone):
    """
    Auto-format Indian phone numbers by adding +91 prefix to 10-digit numbers.
    
    Args:
        phone (str): Phone number as entered in CSV
        
    Returns:
        str: Properly formatted phone number with +91 prefix
    """
    if not phone:
        return phone
    
    # Remove any spaces, dashes, or other formatting
    cleaned = phone.replace(" ", "").replace("-", "").replace("(", "").replace(")", "")
    
    # If it's a 10-digit number, add +91 prefix
    if len(cleaned) == 10 and cleaned.isdigit():
        return f"+91{cleaned}"
    
    # If it already has +91, keep as is
    if cleaned.startswith("+91") and len(cleaned) == 13:
        return cleaned
    
    # If it has 91 prefix without +, add the +
    if cleaned.startswith("91") and len(cleaned) == 12 and cleaned.isdigit():
        return f"+{cleaned}"
    
    # Return as is for other formats (international numbers, etc.)
    return phone


def load_master_contacts(contact_csv_filename="master_contacts.csv"):
    """
    Load master contact details from CSV file.
    
    Args:
        contact_csv_filename (str): Path to the master contact CSV file
    
    Expected CSV columns:
    - customer_name: Name of the customer
    - email: Customer email address
    - mobile: Customer mobile/WhatsApp number
    - account_name: Alternative name or account name (optional)
    
    Returns:
        dict: Dictionary with customer names as keys and contact details as values
    """
    if not os.path.exists(contact_csv_filename):
        print(f"Error: {contact_csv_filename} not found. Please create the master contact file.")
        return {}
    
    contacts = {}
    
    try:
        with open(contact_csv_filename, 'r', newline='', encoding='utf-8') as file:
            reader = csv.DictReader(file)
            
            # Validate required columns
            required_columns = ['customer_name', 'email', 'mobile']
            if not all(col in reader.fieldnames for col in required_columns):
                missing_cols = [col for col in required_columns if col not in reader.fieldnames]
                print(f"Error: Missing required columns in master contact CSV: {', '.join(missing_cols)}")
                print(f"Found columns: {', '.join(reader.fieldnames)}")
                return {}
            
            for row_num, row in enumerate(reader, start=2):
                try:
                    # Skip empty rows
                    if not any(row.values()):
                        continue
                    
                    customer_name = row['customer_name'].strip()
                    email = row['email'].strip() if row['email'] else ''
                    mobile = row['mobile'].strip() if row['mobile'] else ''
                    
                    # Handle multiple emails separated by comma
                    # Split by comma and clean each email
                    email_list = []
                    if email:
                        # Split by comma, strip whitespace, filter out empty strings
                        email_list = [e.strip() for e in email.split(',') if e.strip()]
                    
                    # Handle multiple mobile numbers separated by comma
                    # Split by comma and clean each mobile number
                    mobile_list = []
                    if mobile:
                        # Split by comma, strip whitespace, filter out empty strings
                        mobile_raw_list = [m.strip() for m in mobile.split(',') if m.strip()]
                        # Auto-format each Indian phone number
                        for mobile_raw in mobile_raw_list:
                            formatted_mobile = _format_indian_phone_number(mobile_raw)
                            if formatted_mobile:
                                mobile_list.append(formatted_mobile)
                    
                    # Use first mobile number for backward compatibility
                    mobile_single = mobile_list[0] if mobile_list else ''
                    
                    # Validate - at least customer name and either email OR phone
                    if not customer_name:
                        print(f"Warning: Missing customer name in master contact row {row_num}")
                        continue
                    
                    if not email and not mobile_list:
                        print(f"Warning: Customer '{customer_name}' has neither email nor phone in row {row_num}")
                        continue
                    
                    # Store contact details with customer name as key
                    contacts[customer_name.upper()] = {
                        'customer_name': customer_name,
                        'email': email,  # Keep original for backward compatibility
                        'email_list': email_list,  # New: list of emails for multiple recipients
                        'mobile': mobile_single,  # Keep first/only number for backward compatibility
                        'mobile_list': mobile_list,  # New: list of mobile numbers for multiple recipients
                        'account_name': row.get('account_name', '').strip()
                    }
                    
                    # Also store with account name if provided (for alternative matching)
                    account_name = row.get('account_name', '').strip()
                    if account_name and account_name.upper() != customer_name.upper():
                        contacts[account_name.upper()] = contacts[customer_name.upper()]
                        
                except Exception as e:
                    print(f"Warning: Error processing master contact row {row_num}: {str(e)}")
                    continue
        
        print(f"Successfully loaded {len(contacts)} customer contacts from master file")
        return contacts
        
    except Exception as e:
        print(f"Error reading master contact CSV file: {str(e)}")
        return {}


def load_busy_export_invoices(receivables_csv_filename, master_contacts):
    """
    Load invoices from Busy export CSV and match with master contact details.
    Also tracks customers who have invoices but no contact information.
    
    Args:
        receivables_csv_filename (str): Path to the weekly Busy export CSV file
        master_contacts (dict): Master contact details from load_master_contacts()
    
    Expected Busy export CSV format:
    - Header rows with company info and report details
    - Column headers row containing: Account, Dated, Type, Ref. No., Ref. Amt., Due Amt., Due Date, Due Days
    - Data rows with invoice information
    
    Returns:
        tuple: (list of invoices, set of unmatched customers)
    """
    unmatched_customers = set()  # Track customers with invoices but no contacts
    config = load_config()
    credit_days = config.get('CREDIT_DAYS', 60)
    
    if not os.path.exists(receivables_csv_filename):
        print(f"Error: {receivables_csv_filename} not found. Please export receivables from Busy.")
        return [], set()
    
    due_invoices = []
    cutoff_date = datetime.now() - timedelta(days=credit_days)
    
    try:
        with open(receivables_csv_filename, 'r', newline='', encoding='utf-8') as file:
            # Read all lines to find the header row
            lines = file.readlines()
            
            # Find the row with column headers
            header_row_index = -1
            for i, line in enumerate(lines):
                # Look for the actual column headers from Busy export
                if 'Account' in line and 'Ref. No.' in line and ('Pending Amt.' in line or 'Due Amt.' in line):
                    header_row_index = i
                    break
            
            if header_row_index == -1:
                print("Error: Could not find column headers in Busy export. Expected columns: Account, Ref. No., Due Amt. (or Pending Amt.)")
                return []
            
            print(f"Found column headers at row {header_row_index + 1}")
            
            # Create a new reader starting from the header row
            file.seek(0)
            for _ in range(header_row_index):
                file.readline()  # Skip header rows
            
            reader = csv.DictReader(file)
            available_columns = reader.fieldnames
            print(f"Found columns in Busy export: {', '.join(available_columns)}")
            
            current_account = None  # Track current customer for rows with empty Account field
            
            for row_num, row in enumerate(reader, start=header_row_index + 2):
                try:
                    # Skip empty rows
                    if not any(row.values()):
                        continue
                    
                    # Handle Account field - it may be empty for subsequent invoices of same customer
                    account_name = row.get('Account', '').strip()
                    
                    if account_name:
                        # New customer found, update current account
                        current_account = account_name
                    elif current_account:
                        # Use the last seen customer name for rows with empty Account field
                        account_name = current_account
                    else:
                        # Skip rows with no Account and no previous customer context
                        continue
                    
                    # Extract required fields
                    ref_no = row.get('Ref. No.', '').strip()
                    # Handle both possible column names for amount
                    pending_amt_str = row.get('Pending Amt.', '').strip() or row.get('Due Amt.', '').strip()
                    dated = row.get('Dated', '').strip()
                    due_date = row.get('Due Date', '').strip()
                    due_days_str = row.get('Due Days', '').strip()
                    
                    # Skip summary/total rows (but don't reset customer context for "Org. Amt." rows)
                    # "Org. Amt." is just a summary line, not a total - keep the customer context
                    if any(keyword in ref_no.lower() for keyword in ['total', 'grand total']):
                        current_account = None  # Reset customer context after total rows
                        continue
                    # Skip "Org. Amt." rows but keep customer context (these are just summary lines)
                    if 'org. amt' in ref_no.lower():
                        continue  # Skip this row but keep current_account for next invoices
                    
                    # Validate required fields
                    if not all([account_name, ref_no, pending_amt_str]):
                        continue  # Skip rows with missing critical data
                    
                    # Parse amount
                    try:
                        # Remove currency symbols and commas
                        amount_str = pending_amt_str.replace(',', '').replace('₹', '').replace('Rs.', '').replace('Rs', '')
                        amount = float(amount_str)
                        if amount <= 0:
                            continue  # Skip zero or negative amounts
                    except ValueError:
                        print(f"Warning: Invalid amount '{pending_amt_str}' in row {row_num}")
                        continue
                    
                    # Parse due days
                    due_days = 0
                    if due_days_str:
                        try:
                            due_days = int(float(due_days_str))
                        except ValueError:
                            pass
                    
                    # Skip if not overdue enough
                    if due_days < credit_days:
                        # Debug: Log skipped invoices for troubleshooting
                        if account_name.upper().startswith('ASCENT'):
                            print(f"  [DEBUG] Skipping {account_name} invoice {ref_no}: due_days={due_days}, required={credit_days}")
                        continue
                    
                    # Parse dates
                    parsed_invoice_date = None
                    parsed_due_date = None
                    
                    if dated:
                        try:
                            # Try different date formats common in Indian software
                            for date_format in ['%d-%m-%Y', '%Y-%m-%d', '%d/%m/%Y', '%m/%d/%Y']:
                                try:
                                    parsed_invoice_date = datetime.strptime(dated, date_format)
                                    break
                                except ValueError:
                                    continue
                        except:
                            pass
                    
                    if due_date and due_date != dated:
                        try:
                            for date_format in ['%d-%m-%Y', '%Y-%m-%d', '%d/%m/%Y', '%m/%d/%Y']:
                                try:
                                    parsed_due_date = datetime.strptime(due_date, date_format)
                                    break
                                except ValueError:
                                    continue
                        except:
                            pass
                    
                    # Match with master contacts (try exact match first, then variations)
                    contact_details = master_contacts.get(account_name.upper())
                    if not contact_details:
                        # Try variations of the name (remove dots, extra spaces, etc.)
                        name_variations = [
                            account_name.upper().replace('.', '').replace(' ', ''),
                            account_name.upper().replace('.', ' '),
                            account_name.upper().replace('  ', ' ').strip(),
                        ]
                        for variation in name_variations:
                            contact_details = master_contacts.get(variation)
                            if contact_details:
                                break
                    
                    if not contact_details:
                        # Track customers with invoices but no contact info
                        unmatched_customers.add(account_name)
                        # Debug: Log unmatched for troubleshooting
                        if account_name.upper().startswith('ASCENT'):
                            print(f"  [DEBUG] No contact match for {account_name} (tried: {account_name.upper()})")
                        continue
                    
                    # Create invoice dictionary
                    invoice = {
                        'id': ref_no,
                        'customer_name': contact_details['customer_name'],
                        'customer_email': contact_details['email'],
                        'customer_phone': contact_details['mobile'],
                        'email_list': contact_details.get('email_list', []),  # Support multiple emails
                        'mobile_list': contact_details.get('mobile_list', []),  # Support multiple mobile numbers
                        'invoice_date': dated or (parsed_invoice_date.strftime('%d-%m-%Y') if parsed_invoice_date else 'N/A'),
                        'amount': amount,
                        'currency': 'INR',
                        'due_date': due_date or (parsed_due_date.strftime('%d-%m-%Y') if parsed_due_date else dated),
                        'description': 'Services/Products',
                        'days_overdue': due_days,
                        'account_name': account_name
                    }
                    
                    due_invoices.append(invoice)
                    
                    # Debug: Log processed invoices for troubleshooting
                    if account_name.upper().startswith('ASCENT'):
                        print(f"  [DEBUG] Added invoice {ref_no} for {account_name}: amount={amount}, due_days={due_days}")
                    
                except Exception as e:
                    print(f"Warning: Error processing Busy export row {row_num}: {str(e)}")
                    continue
        
        print(f"Successfully loaded {len(due_invoices)} overdue invoices from Busy export")
        
        if due_invoices:
            # Show summary of loaded invoices
            total_amount = sum(inv['amount'] for inv in due_invoices)
            oldest_days = max(inv['days_overdue'] for inv in due_invoices) if due_invoices else 0
            print(f"Total overdue amount: ₹{total_amount:,.2f}")
            print(f"Oldest overdue invoice: {oldest_days} days")
        
        # Report unmatched customers
        if unmatched_customers:
            print(f"\n⚠️  Customers with invoices but NO contact info: {len(unmatched_customers)}")
            for customer in sorted(unmatched_customers):
                print(f"   - {customer}")
        
        return due_invoices, unmatched_customers
        
    except Exception as e:
        print(f"Error reading Busy export CSV file: {str(e)}")
        return [], set()


def load_invoices(csv_filename):
    """
    Load invoices from the specified CSV file and return those that are overdue and unpaid.
    Only considers invoices older than CREDIT_DAYS and not marked as paid.
    
    Args:
        csv_filename (str): Path to the CSV file containing invoice data
    
    Expected CSV columns:
    - invoice_id: Unique identifier for the invoice
    - customer_name: Name of the customer
    - email: Customer email address
    - mobile: Customer mobile number
    - invoice_date: Invoice date in YYYY-MM-DD format
    - amount: Invoice amount
    - is_paid: TRUE/FALSE indicating payment status
    
    Returns:
        list: List of overdue invoice dictionaries
    """
    config = load_config()
    credit_days = config.get('CREDIT_DAYS', 60)
    
    csv_file = csv_filename
    
    if not os.path.exists(csv_file):
        print(f"Error: {csv_file} not found. Please create the CSV file with invoice data.")
        return []
    
    due_invoices = []
    cutoff_date = datetime.now() - timedelta(days=credit_days)
    
    try:
        with open(csv_file, 'r', newline='', encoding='utf-8') as file:
            reader = csv.DictReader(file)
            
            # Validate required columns
            required_columns = ['invoice_id', 'customer_name', 'email', 'mobile', 'invoice_date', 'amount', 'is_paid']
            if not all(col in reader.fieldnames for col in required_columns):
                missing_cols = [col for col in required_columns if col not in reader.fieldnames]
                print(f"Error: Missing required columns in CSV: {', '.join(missing_cols)}")
                print(f"Found columns: {', '.join(reader.fieldnames)}")
                return []
            
            for row_num, row in enumerate(reader, start=2):  # Start at 2 because header is row 1
                try:
                    # Skip empty rows
                    if not any(row.values()):
                        continue
                    
                    # Parse invoice date
                    try:
                        invoice_date = datetime.strptime(row['invoice_date'].strip(), '%Y-%m-%d')
                    except ValueError:
                        print(f"Warning: Invalid date format in row {row_num}: {row['invoice_date']}. Expected YYYY-MM-DD")
                        continue
                    
                    # Check if invoice is overdue (older than credit period)
                    if invoice_date > cutoff_date:
                        continue  # Invoice is still within credit period
                    
                    # Check if invoice is already paid
                    is_paid = row['is_paid'].strip().upper()
                    if is_paid == 'TRUE':
                        continue  # Invoice is already paid
                    
                    # Validate amount
                    try:
                        amount = float(row['amount'].strip())
                    except ValueError:
                        print(f"Warning: Invalid amount in row {row_num}: {row['amount']}")
                        continue
                    
                    # Create invoice dictionary
                    invoice = {
                        'id': row['invoice_id'].strip(),
                        'customer_name': row['customer_name'].strip(),
                        'customer_email': row['email'].strip(),
                        'customer_phone': row['mobile'].strip(),
                        'invoice_date': row['invoice_date'].strip(),
                        'amount': amount,
                        'currency': 'INR',  # Indian Rupees for JLD Minerals
                        'due_date': invoice_date.strftime('%Y-%m-%d'),
                        'description': 'Services/Products',
                        'days_overdue': (datetime.now() - invoice_date).days
                    }
                    
                    # Validate required fields
                    if not all([invoice['id'], invoice['customer_name'], invoice['customer_email']]):
                        print(f"Warning: Missing required data in row {row_num}")
                        continue
                    
                    due_invoices.append(invoice)
                    
                except Exception as e:
                    print(f"Warning: Error processing row {row_num}: {str(e)}")
                    continue
        
        print(f"Successfully loaded {len(due_invoices)} overdue invoices from CSV")
        
        if due_invoices:
            # Show summary of loaded invoices
            total_amount = sum(inv['amount'] for inv in due_invoices)
            oldest_days = max(inv['days_overdue'] for inv in due_invoices)
            print(f"Total overdue amount: ${total_amount:,.2f}")
            print(f"Oldest overdue invoice: {oldest_days} days")
        
        return due_invoices
        
    except Exception as e:
        print(f"Error reading CSV file: {str(e)}")
        return []


def get_due_invoices():
    """
    Read invoices from CSV file and return those that are overdue and unpaid.
    Only considers invoices older than CREDIT_DAYS and not marked as paid.
    
    Expected CSV columns:
    - invoice_id: Unique identifier for the invoice
    - customer_name: Name of the customer
    - email: Customer email address
    - mobile: Customer mobile number
    - invoice_date: Invoice date in YYYY-MM-DD format
    - amount: Invoice amount
    - is_paid: TRUE/FALSE indicating payment status
    
    Returns:
        list: List of overdue invoice dictionaries
    """
    config = load_config()
    credit_days = config.get('CREDIT_DAYS', 60)
    
    csv_file = 'invoice_data.csv'
    
    if not os.path.exists(csv_file):
        print(f"Error: {csv_file} not found. Please create the CSV file with invoice data.")
        return []
    
    due_invoices = []
    cutoff_date = datetime.now() - timedelta(days=credit_days)
    
    try:
        with open(csv_file, 'r', newline='', encoding='utf-8') as file:
            reader = csv.DictReader(file)
            
            # Validate required columns
            required_columns = ['invoice_id', 'customer_name', 'email', 'mobile', 'invoice_date', 'amount', 'is_paid']
            if not all(col in reader.fieldnames for col in required_columns):
                missing_cols = [col for col in required_columns if col not in reader.fieldnames]
                print(f"Error: Missing required columns in CSV: {', '.join(missing_cols)}")
                print(f"Found columns: {', '.join(reader.fieldnames)}")
                return []
            
            for row_num, row in enumerate(reader, start=2):  # Start at 2 because header is row 1
                try:
                    # Skip empty rows
                    if not any(row.values()):
                        continue
                    
                    # Parse invoice date
                    try:
                        invoice_date = datetime.strptime(row['invoice_date'].strip(), '%Y-%m-%d')
                    except ValueError:
                        print(f"Warning: Invalid date format in row {row_num}: {row['invoice_date']}. Expected YYYY-MM-DD")
                        continue
                    
                    # Check if invoice is overdue (older than credit period)
                    if invoice_date > cutoff_date:
                        continue  # Invoice is still within credit period
                    
                    # Check if invoice is already paid
                    is_paid = row['is_paid'].strip().upper()
                    if is_paid == 'TRUE':
                        continue  # Invoice is already paid
                    
                    # Validate amount
                    try:
                        amount = float(row['amount'].strip())
                    except ValueError:
                        print(f"Warning: Invalid amount in row {row_num}: {row['amount']}")
                        continue
                    
                    # Create invoice dictionary
                    invoice = {
                        'id': row['invoice_id'].strip(),
                        'customer_name': row['customer_name'].strip(),
                        'customer_email': row['email'].strip(),
                        'customer_phone': row['mobile'].strip(),
                        'invoice_date': row['invoice_date'].strip(),
                        'amount': amount,
                        'currency': 'INR',  # Indian Rupees for JLD Minerals
                        'due_date': invoice_date.strftime('%Y-%m-%d'),
                        'description': 'Services/Products',
                        'days_overdue': (datetime.now() - invoice_date).days
                    }
                    
                    # Validate required fields
                    if not all([invoice['id'], invoice['customer_name'], invoice['customer_email']]):
                        print(f"Warning: Missing required data in row {row_num}")
                        continue
                    
                    due_invoices.append(invoice)
                    
                except Exception as e:
                    print(f"Warning: Error processing row {row_num}: {str(e)}")
                    continue
        
        print(f"Successfully loaded {len(due_invoices)} overdue invoices from CSV")
        
        if due_invoices:
            # Show summary of loaded invoices
            total_amount = sum(inv['amount'] for inv in due_invoices)
            oldest_days = max(inv['days_overdue'] for inv in due_invoices)
            print(f"Total overdue amount: ${total_amount:,.2f}")
            print(f"Oldest overdue invoice: {oldest_days} days")
        
        return due_invoices
        
    except Exception as e:
        print(f"Error reading CSV file: {str(e)}")
        return []


def create_sample_csv():
    """
    Create a sample invoice_data.csv file for testing.
    This is useful for initial setup and testing.
    """
    sample_data = [
        {
            'invoice_id': 'INV-2024-001',
            'customer_name': 'ABC Corporation',
            'email': 'billing@abccorp.com',
            'mobile': '+1234567890',
            'invoice_date': '2023-10-01',  # Old enough to be overdue
            'amount': '1250.00',
            'is_paid': 'FALSE'
        },
        {
            'invoice_id': 'INV-2024-002',
            'customer_name': 'XYZ Limited',
            'email': 'accounts@xyzltd.com',
            'mobile': '+1987654321',
            'invoice_date': '2023-09-15',  # Old enough to be overdue
            'amount': '850.50',
            'is_paid': 'FALSE'
        },
        {
            'invoice_id': 'INV-2024-003',
            'customer_name': 'Tech Solutions Inc',
            'email': 'finance@techsol.com',
            'mobile': '+1555123456',
            'invoice_date': '2023-11-01',  # Old enough to be overdue
            'amount': '2100.00',
            'is_paid': 'TRUE'  # This should be skipped
        },
        {
            'invoice_id': 'INV-2024-004',
            'customer_name': 'Global Services Ltd',
            'email': 'billing@globalserv.com',
            'mobile': '+1444987654',
            'invoice_date': datetime.now().strftime('%Y-%m-%d'),  # Recent, should be skipped
            'amount': '500.00',
            'is_paid': 'FALSE'
        }
    ]
    
    csv_file = 'invoice_data.csv'
    
    try:
        with open(csv_file, 'w', newline='', encoding='utf-8') as file:
            fieldnames = ['invoice_id', 'customer_name', 'email', 'mobile', 'invoice_date', 'amount', 'is_paid']
            writer = csv.DictWriter(file, fieldnames=fieldnames)
            
            writer.writeheader()
            writer.writerows(sample_data)
        
        print(f"Sample CSV file '{csv_file}' created successfully!")
        print("You can now modify this file with your actual invoice data.")
        
    except Exception as e:
        print(f"Error creating sample CSV: {str(e)}")


def create_sample_master_contacts():
    """
    Create a sample master_contacts.csv file for customer contact information.
    This file should be created once and maintained with all customer contact details.
    """
    sample_data = [
        {
            'customer_name': 'Nikhil Traders',
            'email': 'nikhilchandak210@gmail.com',
            'mobile': '+919999999999',
            'account_name': 'Nikhil Traders'
        },
        {
            'customer_name': 'JLD Minerals',
            'email': 'jldminerals@gmail.com',
            'mobile': '+918888888888',
            'account_name': 'JLD Minerals Pvt Ltd'
        },
        {
            'customer_name': 'Dinesh Enterprises',
            'email': 'jlddinesh1984@gmail.com',
            'mobile': '+917777777777',
            'account_name': 'Dinesh Enterprises Ltd'
        },
        {
            'customer_name': 'Bhawani Purohit',
            'email': 'jldbhawani.purohit@gmail.com',
            'mobile': '+916666666666',
            'account_name': 'Bhawani Purohit & Associates'
        }
    ]
    
    csv_file = 'master_contacts.csv'
    
    try:
        with open(csv_file, 'w', newline='', encoding='utf-8') as file:
            fieldnames = ['customer_name', 'email', 'mobile', 'account_name']
            writer = csv.DictWriter(file, fieldnames=fieldnames)
            
            writer.writeheader()
            writer.writerows(sample_data)
        
        print(f"Sample master contact file '{csv_file}' created successfully!")
        print("This file contains all customer contact details (emails and WhatsApp numbers).")
        print("Update this file with your actual customer contact information.")
        print("This file needs to be created only once and maintained regularly.")
        
    except Exception as e:
        print(f"Error creating sample master contact CSV: {str(e)}")


def create_sample_busy_export():
    """
    Create a sample receivables export file showing the expected format from Busy.
    This represents what should be exported weekly from Busy software.
    """
    sample_data = [
        {
            'Ref. No.': 'INV-001',
            'Dated': '2023-10-01',
            'Due Date': '2023-11-01',
            'Due Days': '85',
            'Pending Amt.': '12000.00',
            'Account Name': 'Nikhil Traders'
        },
        {
            'Ref. No.': 'INV-002',
            'Dated': '2023-09-15',
            'Due Date': '2023-10-15',
            'Due Days': '102',
            'Pending Amt.': '8500.50',
            'Account Name': 'JLD Minerals Pvt Ltd'
        },
        {
            'Ref. No.': 'INV-003',
            'Dated': '2023-11-01',
            'Due Date': '2023-12-01',
            'Due Days': '55',
            'Pending Amt.': '9600.75',
            'Account Name': 'Dinesh Enterprises Ltd'
        }
    ]
    
    csv_file = 'sample_busy_export.csv'
    
    try:
        with open(csv_file, 'w', newline='', encoding='utf-8') as file:
            fieldnames = ['Ref. No.', 'Dated', 'Due Date', 'Due Days', 'Pending Amt.', 'Account Name']
            writer = csv.DictWriter(file, fieldnames=fieldnames)
            
            writer.writeheader()
            writer.writerows(sample_data)
        
        print(f"Sample Busy export file '{csv_file}' created successfully!")
        print("This shows the expected format when exporting receivables from Busy.")
        print("Replace this with your actual weekly export from Busy software.")
        
    except Exception as e:
        print(f"Error creating sample Busy export CSV: {str(e)}")


if __name__ == "__main__":
    # Create sample CSV if it doesn't exist
    if not os.path.exists('invoice_data.csv'):
        print("invoice_data.csv not found. Creating sample file...")
        create_sample_csv()
    
    # Create sample master contacts if it doesn't exist
    if not os.path.exists('master_contacts.csv'):
        print("master_contacts.csv not found. Creating sample file...")
        create_sample_master_contacts()
    
    # Create sample busy export if it doesn't exist
    if not os.path.exists('sample_busy_export.csv'):
        print("sample_busy_export.csv not found. Creating sample file...")
        create_sample_busy_export()
    
    # Test the reader
    invoices = load_invoices("invoice_data.csv")
    print(f"\nFound {len(invoices)} overdue invoices:")
    for inv in invoices:
        print(f"  {inv['id']} - {inv['customer_name']} - ${inv['amount']} ({inv['days_overdue']} days overdue)") 
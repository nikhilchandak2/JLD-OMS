#!/usr/bin/env python3
"""
Mark Invoice as Paid - Offline Windows PC Tool
This script allows accountants to manually mark invoices as paid in the CSV file.
This will stop future reminders for those invoices.
"""

import csv
import sys
import os
from datetime import datetime


def mark_invoice_paid(invoice_id):
    """
    Mark an invoice as paid by updating the CSV file.
    
    Args:
        invoice_id (str): The invoice ID to mark as paid
        
    Returns:
        bool: True if successful, False otherwise
    """
    csv_file = 'invoice_data.csv'
    
    if not os.path.exists(csv_file):
        print(f"Error: {csv_file} not found. Please ensure the CSV file exists.")
        return False
    
    # Read current CSV data
    rows = []
    invoice_found = False
    
    try:
        with open(csv_file, 'r', newline='', encoding='utf-8') as file:
            reader = csv.DictReader(file)
            fieldnames = reader.fieldnames
            
            if 'is_paid' not in fieldnames:
                print("Error: 'is_paid' column not found in CSV file.")
                return False
            
            for row in reader:
                if row['invoice_id'].strip() == invoice_id:
                    if row['is_paid'].strip().upper() == 'TRUE':
                        print(f"Invoice {invoice_id} is already marked as paid.")
                        return True
                    else:
                        row['is_paid'] = 'TRUE'
                        invoice_found = True
                        print(f"Marking invoice {invoice_id} as paid...")
                
                rows.append(row)
        
        if not invoice_found:
            print(f"Error: Invoice {invoice_id} not found in CSV file.")
            return False
        
        # Write updated data back to CSV
        with open(csv_file, 'w', newline='', encoding='utf-8') as file:
            writer = csv.DictWriter(file, fieldnames=fieldnames)
            writer.writeheader()
            writer.writerows(rows)
        
        print(f"✓ Successfully marked invoice {invoice_id} as paid!")
        print(f"  No more reminders will be sent for this invoice.")
        
        return True
        
    except Exception as e:
        print(f"Error updating CSV file: {str(e)}")
        return False


def list_unpaid_invoices():
    """List all unpaid invoices from the CSV file."""
    csv_file = 'invoice_data.csv'
    
    if not os.path.exists(csv_file):
        print(f"Error: {csv_file} not found.")
        return
    
    try:
        with open(csv_file, 'r', newline='', encoding='utf-8') as file:
            reader = csv.DictReader(file)
            
            unpaid_invoices = []
            for row in reader:
                if row['is_paid'].strip().upper() != 'TRUE':
                    unpaid_invoices.append({
                        'id': row['invoice_id'].strip(),
                        'customer': row['customer_name'].strip(),
                        'amount': row['amount'].strip(),
                        'date': row['invoice_date'].strip()
                    })
            
            if unpaid_invoices:
                print(f"\nUnpaid Invoices ({len(unpaid_invoices)} found):")
                print("-" * 70)
                print(f"{'Invoice ID':<15} {'Customer':<25} {'Amount':<12} {'Date':<12}")
                print("-" * 70)
                
                for inv in unpaid_invoices:
                    print(f"{inv['id']:<15} {inv['customer'][:24]:<25} ${float(inv['amount']):>10.2f} {inv['date']:<12}")
            else:
                print("No unpaid invoices found.")
                
    except Exception as e:
        print(f"Error reading CSV file: {str(e)}")


def main():
    """Main function for the mark paid utility."""
    print("BusyPayBot - Mark Invoice as Paid Utility")
    print("=" * 50)
    
    if len(sys.argv) < 2:
        print("Usage:")
        print("  python mark_paid.py <invoice_id>     # Mark specific invoice as paid")
        print("  python mark_paid.py list             # List all unpaid invoices")
        print()
        print("Examples:")
        print("  python mark_paid.py INV-2024-001")
        print("  python mark_paid.py list")
        return
    
    command = sys.argv[1].strip()
    
    if command.lower() == 'list':
        list_unpaid_invoices()
    else:
        # Treat as invoice ID
        invoice_id = command
        if mark_invoice_paid(invoice_id):
            print()
            print("Next steps:")
            print("  1. Run the reminder system again to see updated results")
            print("  2. This invoice will be skipped in future reminder runs")
        else:
            print()
            print("Please check the invoice ID and try again.")


if __name__ == "__main__":
    main() 
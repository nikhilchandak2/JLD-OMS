#!/usr/bin/env python3
"""
PDF Report Generator for BusyPayBot
Generates comprehensive summary reports after sending reminders
"""

import os
import json
from datetime import datetime
from reportlab.lib import colors
from reportlab.lib.pagesizes import letter, A4
from reportlab.platypus import SimpleDocTemplate, Table, TableStyle, Paragraph, Spacer, PageBreak
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.units import inch
from reportlab.lib.enums import TA_CENTER, TA_LEFT, TA_RIGHT
from reminder_log import get_reminder_history


def load_config():
    """Load configuration from config.json file."""
    try:
        with open('config.json', 'r') as f:
            return json.load(f)
    except FileNotFoundError:
        print("Error: config.json not found.")
        return {}
    except json.JSONDecodeError:
        print("Error: Invalid JSON in config.json file.")
        return {}


def format_currency(amount):
    """Format amount as Indian currency."""
    return f"₹{amount:,.2f}"


def generate_reminder_report(customers_processed, processed_count, skipped_count, error_count):
    """
    Generate a comprehensive PDF report of reminder activities.
    
    Args:
        customers_processed (dict): Dictionary of customer data that was processed
        processed_count (int): Number of customers who received reminders
        skipped_count (int): Number of customers skipped
        error_count (int): Number of customers with errors
    """
    
    # Create output directory if it doesn't exist
    output_dir = "output"
    if not os.path.exists(output_dir):
        os.makedirs(output_dir)
    
    # Generate filename with timestamp
    timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
    filename = f"{output_dir}/reminder_report_{timestamp}.pdf"
    
    # Create PDF document
    doc = SimpleDocTemplate(filename, pagesize=A4, rightMargin=72, leftMargin=72, 
                          topMargin=72, bottomMargin=18)
    
    # Container for the 'Flowable' objects
    elements = []
    
    # Define enhanced styles
    styles = getSampleStyleSheet()
    
    title_style = ParagraphStyle(
        'CustomTitle',
        parent=styles['Heading1'],
        fontSize=28,
        spaceAfter=20,
        spaceBefore=10,
        alignment=TA_CENTER,
        textColor=colors.HexColor('#1f4e79'),  # Professional dark blue
        fontName='Helvetica-Bold'
    )
    
    subtitle_style = ParagraphStyle(
        'CustomSubtitle',
        parent=styles['Normal'],
        fontSize=14,
        spaceAfter=30,
        alignment=TA_CENTER,
        textColor=colors.HexColor('#5b9bd5'),  # Light blue
        fontName='Helvetica-Oblique'
    )
    
    heading_style = ParagraphStyle(
        'CustomHeading',
        parent=styles['Heading2'],
        fontSize=18,
        spaceAfter=15,
        spaceBefore=20,
        textColor=colors.HexColor('#1f4e79'),
        fontName='Helvetica-Bold',
        borderWidth=1,
        borderColor=colors.HexColor('#5b9bd5'),
        borderPadding=8,
        backColor=colors.HexColor('#f2f8ff')  # Very light blue background
    )
    
    subheading_style = ParagraphStyle(
        'CustomSubheading',
        parent=styles['Heading3'],
        fontSize=14,
        spaceAfter=10,
        spaceBefore=15,
        textColor=colors.HexColor('#2e75b6'),
        fontName='Helvetica-Bold'
    )
    
    normal_style = ParagraphStyle(
        'CustomNormal',
        parent=styles['Normal'],
        fontSize=11,
        spaceAfter=6,
        textColor=colors.HexColor('#333333'),
        fontName='Helvetica'
    )
    
    metadata_style = ParagraphStyle(
        'MetadataStyle',
        parent=styles['Normal'],
        fontSize=10,
        spaceAfter=4,
        textColor=colors.HexColor('#666666'),
        fontName='Helvetica',
        leftIndent=20
    )
    
    # Title and Subtitle
    title = Paragraph("BusyPayBot - Reminder Summary Report", title_style)
    elements.append(title)
    
    subtitle = Paragraph("Automated Invoice Reminder System - Activity Report", subtitle_style)
    elements.append(subtitle)
    
    # Add a decorative line
    from reportlab.platypus import HRFlowable
    line = HRFlowable(width="100%", thickness=2, color=colors.HexColor('#5b9bd5'), 
                      spaceBefore=10, spaceAfter=20)
    elements.append(line)
    
    # Report metadata in a styled box
    config = load_config()
    company_name = config.get('COMPANY_NAME', 'Your Company')
    report_date = datetime.now().strftime("%d %B %Y, %I:%M %p")
    
    # Create metadata table for better layout
    metadata_data = [
        ['Company:', company_name],
        ['Report Generated:', report_date],
        ['Credit Period:', f"{config.get('CREDIT_DAYS', 60)} days"],
        ['Reminder Interval:', f"{config.get('REMINDER_INTERVAL_DAYS', 7)} days"]
    ]
    
    metadata_table = Table(metadata_data, colWidths=[1.5*inch, 4*inch])
    metadata_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.HexColor('#f8f9fa')),
        ('TEXTCOLOR', (0, 0), (0, -1), colors.HexColor('#1f4e79')),  # Labels in dark blue
        ('TEXTCOLOR', (1, 0), (1, -1), colors.HexColor('#333333')),  # Values in dark gray
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica'),
        ('FONTSIZE', (0, 0), (-1, -1), 10),
        ('ALIGN', (0, 0), (-1, -1), 'LEFT'),
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('LEFTPADDING', (0, 0), (-1, -1), 12),
        ('RIGHTPADDING', (0, 0), (-1, -1), 12),
        ('TOPPADDING', (0, 0), (-1, -1), 8),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 8),
        ('GRID', (0, 0), (-1, -1), 1, colors.HexColor('#dee2e6')),
    ]))
    
    elements.append(metadata_table)
    elements.append(Spacer(1, 25))
    
    # Executive Summary
    elements.append(Paragraph("Executive Summary", heading_style))
    
    total_customers = len(customers_processed)
    total_invoices = sum(len(customer['invoices']) for customer in customers_processed.values())
    total_amount = sum(customer['total_amount'] for customer in customers_processed.values())
    
    summary_data = [
        ['Metric', 'Count', 'Details'],
        ['Total Customers Processed', str(total_customers), 'Customers with contact details'],
        ['Reminders Sent Successfully', str(processed_count), 'Customers who received reminders'],
        ['Customers Skipped', str(skipped_count), 'Due to reminder interval/limits'],
        ['Customers with Errors', str(error_count), 'Failed to send reminders'],
        ['Total Overdue Invoices', str(total_invoices), 'All invoices in scope'],
        ['Total Outstanding Amount', format_currency(total_amount), 'Sum of all overdue amounts']
    ]
    
    summary_table = Table(summary_data, colWidths=[2.8*inch, 1.2*inch, 2.2*inch])
    summary_table.setStyle(TableStyle([
        # Header row styling
        ('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#1f4e79')),
        ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
        ('ALIGN', (0, 0), (-1, -1), 'LEFT'),
        ('ALIGN', (1, 1), (1, -1), 'CENTER'),  # Center align counts
        ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, 0), 12),
        ('TOPPADDING', (0, 0), (-1, 0), 12),
        ('BOTTOMPADDING', (0, 0), (-1, 0), 12),
        ('LEFTPADDING', (0, 0), (-1, -1), 15),
        ('RIGHTPADDING', (0, 0), (-1, -1), 15),
        
        # Data rows styling
        ('BACKGROUND', (0, 1), (-1, -1), colors.white),
        ('ROWBACKGROUNDS', (0, 1), (-1, -1), [colors.HexColor('#f8f9fa'), colors.white]),
        ('TEXTCOLOR', (0, 1), (-1, -1), colors.HexColor('#333333')),
        ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
        ('FONTSIZE', (0, 1), (-1, -1), 10),
        ('TOPPADDING', (0, 1), (-1, -1), 10),
        ('BOTTOMPADDING', (0, 1), (-1, -1), 10),
        
        # Borders
        ('LINEBELOW', (0, 0), (-1, 0), 2, colors.HexColor('#1f4e79')),
        ('GRID', (0, 0), (-1, -1), 0.5, colors.HexColor('#dee2e6')),
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        
        # Highlight important rows
        ('BACKGROUND', (0, -1), (-1, -1), colors.HexColor('#e3f2fd')),  # Total amount row
        ('FONTNAME', (0, -1), (-1, -1), 'Helvetica-Bold'),
        ('TEXTCOLOR', (0, -1), (-1, -1), colors.HexColor('#1f4e79')),
    ]))
    
    elements.append(summary_table)
    elements.append(Spacer(1, 20))
    
    # Customer Details Section
    elements.append(Paragraph("Customer Reminder Details", heading_style))
    
    if customers_processed:
        # Get reminder history for status
        reminder_history = get_reminder_history()
        
        customer_data = []
        customer_data.append(['Customer Name', 'Email', 'Invoices', 'Amount', 'Oldest (Days)', 'Reminders Sent', 'Status'])
        
        for customer_name, customer_info in customers_processed.items():
            email = customer_info['customer_email']
            invoice_count = len(customer_info['invoices'])
            amount = format_currency(customer_info['total_amount'])
            oldest_days = max(inv['days_overdue'] for inv in customer_info['invoices'])
            
            # Get reminder count from history (handle both old email-only and new customer|email format)
            reminder_key = f"{customer_name}|{email}"
            reminder_count = reminder_history.get(reminder_key, {}).get('count', 0)
            
            # Fallback to old email-only format for backward compatibility
            if reminder_count == 0:
                reminder_count = reminder_history.get(email, {}).get('count', 0)
            
            # Determine status
            if reminder_count > 0:
                status = f"✓ Sent ({reminder_count})"
                status_color = colors.darkgreen
            else:
                status = "⏭ Skipped"
                status_color = colors.orange
            
            customer_data.append([
                customer_name,
                email,
                str(invoice_count),
                amount,
                str(oldest_days),
                str(reminder_count),
                status
            ])
        
        # Create customer table with better styling
        customer_table = Table(customer_data, colWidths=[1.9*inch, 1.4*inch, 0.6*inch, 0.8*inch, 0.7*inch, 0.7*inch, 0.9*inch])
        customer_table.setStyle(TableStyle([
            # Header row styling
            ('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#1f4e79')),
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 10),
            ('TOPPADDING', (0, 0), (-1, 0), 12),
            ('BOTTOMPADDING', (0, 0), (-1, 0), 12),
            ('LEFTPADDING', (0, 0), (-1, -1), 8),
            ('RIGHTPADDING', (0, 0), (-1, -1), 8),
            
            # Alignment
            ('ALIGN', (0, 0), (-1, -1), 'CENTER'),
            ('ALIGN', (0, 1), (1, -1), 'LEFT'),  # Left align customer name and email
            ('ALIGN', (-1, 1), (-1, -1), 'CENTER'),  # Center align status
            
            # Data rows styling
            ('BACKGROUND', (0, 1), (-1, -1), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -1), [colors.HexColor('#f8f9fa'), colors.white]),
            ('TEXTCOLOR', (0, 1), (-1, -1), colors.HexColor('#333333')),
            ('FONTNAME', (0, 1), (-1, -1), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -1), 9),
            ('TOPPADDING', (0, 1), (-1, -1), 8),
            ('BOTTOMPADDING', (0, 1), (-1, -1), 8),
            
            # Borders and lines
            ('LINEBELOW', (0, 0), (-1, 0), 2, colors.HexColor('#1f4e79')),
            ('GRID', (0, 0), (-1, -1), 0.5, colors.HexColor('#dee2e6')),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
            
            # Status column conditional formatting would go here if we had access to individual cells
            # For now, we'll use a general approach
        ]))
        
        elements.append(customer_table)
    else:
        elements.append(Paragraph("No customers were processed in this run.", normal_style))
    
    elements.append(Spacer(1, 20))
    
    # Add page break for detailed invoice breakdown
    elements.append(PageBreak())
    
    # Detailed Invoice Breakdown
    elements.append(Paragraph("Detailed Invoice Breakdown", heading_style))
    
    for customer_name, customer_info in customers_processed.items():
        # Customer header with enhanced styling
        customer_header = f"<b>{customer_name}</b><br/><font size=10 color='#666666'>{customer_info['customer_email']}</font>"
        elements.append(Paragraph(customer_header, subheading_style))
        
        # Invoice details table with enhanced styling
        invoice_data = [['Invoice No.', 'Invoice Date', 'Due Date', 'Amount', 'Days Overdue']]
        
        for invoice in customer_info['invoices']:
            # Color code overdue days
            days_overdue = invoice['days_overdue']
            if days_overdue > 90:
                overdue_color = '#d32f2f'  # Red for very overdue
            elif days_overdue > 60:
                overdue_color = '#f57c00'  # Orange for moderately overdue
            else:
                overdue_color = '#333333'  # Normal color
                
            invoice_data.append([
                invoice['id'],
                invoice['invoice_date'],
                invoice['due_date'],
                format_currency(invoice['amount']),
                f"<font color='{overdue_color}'><b>{str(invoice['days_overdue'])}</b></font>"
            ])
        
        # Add total row
        total_amount = sum(inv['amount'] for inv in customer_info['invoices'])
        invoice_data.append([
            '<b>TOTAL</b>',
            '',
            '',
            f'<b>{format_currency(total_amount)}</b>',
            ''
        ])
        
        invoice_table = Table(invoice_data, colWidths=[1.3*inch, 1.1*inch, 1.1*inch, 1.1*inch, 1*inch])
        invoice_table.setStyle(TableStyle([
            # Header row styling
            ('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#2e75b6')),
            ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
            ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE', (0, 0), (-1, 0), 9),
            ('TOPPADDING', (0, 0), (-1, 0), 10),
            ('BOTTOMPADDING', (0, 0), (-1, 0), 10),
            ('LEFTPADDING', (0, 0), (-1, -1), 8),
            ('RIGHTPADDING', (0, 0), (-1, -1), 8),
            
            # Alignment
            ('ALIGN', (0, 0), (-1, -1), 'CENTER'),
            ('ALIGN', (0, 1), (0, -2), 'LEFT'),  # Left align invoice numbers
            ('ALIGN', (3, 1), (3, -1), 'RIGHT'),  # Right align amounts
            
            # Data rows styling
            ('BACKGROUND', (0, 1), (-1, -2), colors.white),
            ('ROWBACKGROUNDS', (0, 1), (-1, -2), [colors.HexColor('#fafafa'), colors.white]),
            ('TEXTCOLOR', (0, 1), (-1, -2), colors.HexColor('#333333')),
            ('FONTNAME', (0, 1), (-1, -2), 'Helvetica'),
            ('FONTSIZE', (0, 1), (-1, -2), 8),
            ('TOPPADDING', (0, 1), (-1, -2), 6),
            ('BOTTOMPADDING', (0, 1), (-1, -2), 6),
            
            # Total row styling
            ('BACKGROUND', (0, -1), (-1, -1), colors.HexColor('#e3f2fd')),
            ('TEXTCOLOR', (0, -1), (-1, -1), colors.HexColor('#1f4e79')),
            ('FONTNAME', (0, -1), (-1, -1), 'Helvetica-Bold'),
            ('FONTSIZE', (0, -1), (-1, -1), 9),
            ('TOPPADDING', (0, -1), (-1, -1), 8),
            ('BOTTOMPADDING', (0, -1), (-1, -1), 8),
            
            # Borders
            ('LINEBELOW', (0, 0), (-1, 0), 1.5, colors.HexColor('#2e75b6')),
            ('LINEABOVE', (0, -1), (-1, -1), 1, colors.HexColor('#2e75b6')),
            ('GRID', (0, 0), (-1, -1), 0.5, colors.HexColor('#dee2e6')),
            ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ]))
        
        elements.append(invoice_table)
        elements.append(Spacer(1, 20))
    
    # Footer with enhanced styling
    elements.append(Spacer(1, 30))
    
    # Add a decorative line above footer
    footer_line = HRFlowable(width="100%", thickness=1, color=colors.HexColor('#dee2e6'), 
                           spaceBefore=10, spaceAfter=15)
    elements.append(footer_line)
    
    footer_style = ParagraphStyle(
        'CustomFooter',
        parent=normal_style,
        fontSize=9,
        alignment=TA_CENTER,
        textColor=colors.HexColor('#666666'),
        fontName='Helvetica-Oblique',
        spaceAfter=10
    )
    
    footer_text = f"📊 Report generated by <b>BusyPayBot v1.0</b> | {datetime.now().strftime('%d %B %Y at %I:%M %p')}"
    footer = Paragraph(footer_text, footer_style)
    elements.append(footer)
    
    # Add company info if available
    config = load_config()
    if config.get('COMPANY_NAME'):
        company_footer = Paragraph(f"<i>{config.get('COMPANY_NAME')}</i>", footer_style)
        elements.append(company_footer)
    
    # Build PDF
    try:
        doc.build(elements)
        print(f"✅ PDF report generated successfully: {filename}")
        return filename
    except Exception as e:
        print(f"❌ Error generating PDF report: {str(e)}")
        return None


def generate_quick_summary(customers_processed, processed_count, skipped_count, error_count):
    """Generate a quick text summary for console output."""
    total_customers = len(customers_processed)
    total_invoices = sum(len(customer['invoices']) for customer in customers_processed.values())
    total_amount = sum(customer['total_amount'] for customer in customers_processed.values())
    
    print("\n" + "="*60)
    print("REMINDER SUMMARY REPORT")
    print("="*60)
    print(f"📊 Total Customers Processed: {total_customers}")
    print(f"✅ Reminders Sent: {processed_count}")
    print(f"⏭️  Customers Skipped: {skipped_count}")
    print(f"❌ Errors: {error_count}")
    print(f"📄 Total Invoices: {total_invoices}")
    print(f"💰 Total Outstanding: ₹{total_amount:,.2f}")
    print("="*60)


if __name__ == "__main__":
    # Test the report generator
    print("Testing PDF Report Generator...")
    
    # Sample data for testing
    test_customers = {
        "Test Customer 1": {
            "customer_email": "test1@example.com",
            "invoices": [
                {"id": "INV001", "invoice_date": "01-01-2024", "due_date": "31-01-2024", "amount": 1000, "days_overdue": 30},
                {"id": "INV002", "invoice_date": "15-01-2024", "due_date": "15-02-2024", "amount": 1500, "days_overdue": 15}
            ],
            "total_amount": 2500
        }
    }
    
    filename = generate_reminder_report(test_customers, 1, 0, 0)
    if filename:
        print(f"Test report generated: {filename}")
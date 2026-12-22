#!/usr/bin/env python3
"""
JLD Minerals Custom Invoice PDF Generator
Brand colors and logo placement as per specifications
"""

import os
import json
from datetime import datetime
from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.platypus import SimpleDocTemplate, Table, TableStyle, Paragraph, Spacer, Image, KeepTogether
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.units import inch
from reportlab.lib.enums import TA_CENTER, TA_LEFT, TA_RIGHT
from company_config_loader import get_company_config

# ========================== BRAND COLORS ==========================
# Default brand colors (can be overridden by company config)
DEFAULT_BRAND_COLOR = colors.HexColor('#2b235e')
DEFAULT_CONTRAST_COLOR = colors.HexColor('#e8e5f2')

# RUPEE SYMBOL - Using Rs. because ₹ shows as box in standard fonts
RUPEE_SYMBOL = "Rs."  # Works universally without encoding issues

# FONT SETTINGS
TITLE_FONT_SIZE = 18
HEADING_FONT_SIZE = 13
NORMAL_FONT_SIZE = 10
TABLE_FONT_SIZE = 9


def load_config():
    """Load configuration from config.json file."""
    try:
        with open('config.json', 'r') as f:
            return json.load(f)
    except:
        return {}


def generate_customer_invoice_pdf(customer_data, output_dir="output/pdfs"):
    """
    Generate customized PDF invoice for a customer with company branding.
    
    Args:
        customer_data (dict): Customer information with invoices
        output_dir (str): Directory to save PDF
        
    Returns:
        str: Path to generated PDF file
    """
    # Load company-specific configuration
    company_config = get_company_config()
    
    # Extract company settings
    COMPANY_NAME = company_config.get('company_name', 'Company Name')
    BRAND_COLOR = colors.HexColor(company_config.get('brand_color', '#2b235e'))
    CONTRAST_COLOR = colors.HexColor(company_config.get('contrast_color', '#e8e5f2'))
    TEXT_COLOR = colors.HexColor('#333333')
    
    # Create output directory if it doesn't exist
    if not os.path.exists(output_dir):
        os.makedirs(output_dir)
    
    # Generate filename
    customer_name = customer_data['customer_name']
    safe_name = "".join(c for c in customer_name if c.isalnum() or c in (' ', '-', '_')).strip()
    safe_name = safe_name.replace(' ', '_')
    timestamp = datetime.now().strftime("%Y%m%d")
    filename = f"{output_dir}/{safe_name}_{timestamp}.pdf"
    
    # Create PDF document - reduced top margin to shift content upwards
    doc = SimpleDocTemplate(filename, pagesize=A4, rightMargin=50, leftMargin=50, 
                          topMargin=30, bottomMargin=30)
    
    elements = []
    styles = getSampleStyleSheet()
    
    # Custom styles with brand colors and cleaner fonts
    title_style = ParagraphStyle(
        'BrandTitle',
        parent=styles['Heading1'],
        fontSize=TITLE_FONT_SIZE,
        textColor=BRAND_COLOR,
        spaceAfter=5,
        alignment=TA_CENTER,  # Centered
        fontName='Helvetica'  # Clean, minimal font
    )
    
    heading_style = ParagraphStyle(
        'BrandHeading',
        parent=styles['Heading2'],
        fontSize=HEADING_FONT_SIZE,
        textColor=BRAND_COLOR,
        spaceAfter=10,  # Restored better spacing
        spaceBefore=15, # Restored better spacing
        fontName='Helvetica'  # Clean, minimal font
    )
    
    normal_style = ParagraphStyle(
        'BrandNormal',
        parent=styles['Normal'],
        fontSize=NORMAL_FONT_SIZE,
        textColor=TEXT_COLOR,
        fontName='Helvetica'  # Clean, minimal font
    )
    
    date_style = ParagraphStyle(
        'DateStyle',
        parent=styles['Normal'],
        fontSize=10,
        textColor=BRAND_COLOR,  # Same brand color
        alignment=TA_CENTER,    # Centered
        spaceAfter=20          # Less space
    )
    
    # Logo removed as per request - no spacing needed
    
    # Company name at the top
    company_name_style = ParagraphStyle(
        'CompanyName',
        parent=styles['Heading1'],
        fontSize=16,
        textColor=BRAND_COLOR,
        spaceAfter=10,
        alignment=TA_CENTER,
        fontName='Helvetica-Bold'
    )
    company_para = Paragraph(f"<b>{COMPANY_NAME}</b>", company_name_style)
    elements.append(company_para)
    
    # Centered title
    title_para = Paragraph("Payment Reminder Statement", title_style)
    elements.append(title_para)
    
    # Centered date below title with consistent spacing
    date_para = Paragraph(f"{datetime.now().strftime('%d %B %Y')}", date_style)
    elements.append(date_para)
    elements.append(Spacer(1, 20))  # Restored better spacing
    
    # Customer Details Card - same width as other sections
    customer_info_data = [
        ['Customer Name:', customer_data['customer_name']],
        ['Email:', customer_data['customer_email']],
        ['Phone:', customer_data['customer_phone']],
        ['Total Outstanding:', f"{RUPEE_SYMBOL} {customer_data['total_amount']:,.2f}"]
    ]
    
    customer_table = Table(customer_info_data, colWidths=[2*inch, 4.5*inch])
    customer_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.white),
        ('TEXTCOLOR', (0, 0), (0, -1), BRAND_COLOR),
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica'),
        ('FONTSIZE', (0, 0), (-1, -1), NORMAL_FONT_SIZE),
        ('ALIGN', (0, 0), (0, -1), 'LEFT'),
        ('ALIGN', (1, 0), (1, -1), 'LEFT'),
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('LEFTPADDING', (0, 0), (-1, -1), 12),
        ('RIGHTPADDING', (0, 0), (-1, -1), 12),
        ('TOPPADDING', (0, 0), (-1, -1), 10),  # Restored original padding
        ('BOTTOMPADDING', (0, 0), (-1, -1), 10),  # Restored original padding
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),  # Thinner borders
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),  # Thinner card border
        ('ROWBACKGROUNDS', (0, 0), (-1, -1), [CONTRAST_COLOR, colors.white]),
    ]))
    
    # Wrap customer table in KeepTogether to prevent page breaks
    customer_section = KeepTogether([customer_table])
    elements.append(customer_section)
    elements.append(Spacer(1, 20))  # Restored better spacing
    
    # Overdue Invoices Card - heading will be kept with table below
    
    # Invoice table - removed Due Date column
    invoice_data = [['Invoice No.', 'Date', 'Days Overdue', f'Amount ({RUPEE_SYMBOL})']]
    
    for invoice in customer_data['invoices']:
        invoice_data.append([
            invoice['id'],
            invoice['invoice_date'],
            str(invoice['days_overdue']),
            f"{RUPEE_SYMBOL} {invoice['amount']:,.2f}"
        ])
    
    # Add total row
    total_amount = customer_data['total_amount']
    invoice_data.append([
        '', '', 'TOTAL:', f"{RUPEE_SYMBOL} {total_amount:,.2f}"
    ])
    
    # Match card width (6.5 inches total like other cards)
    invoice_table = Table(invoice_data, colWidths=[1.6*inch, 1.3*inch, 1.6*inch, 2*inch])
    invoice_table.setStyle(TableStyle([
        # Header
        ('BACKGROUND', (0, 0), (-1, 0), BRAND_COLOR),
        ('TEXTCOLOR', (0, 0), (-1, 0), colors.white),
        ('FONTNAME', (0, 0), (-1, 0), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, 0), TABLE_FONT_SIZE + 1),
        ('ALIGN', (0, 0), (-1, 0), 'CENTER'),
        
        # Data rows
        ('BACKGROUND', (0, 1), (-1, -2), colors.white),
        ('ROWBACKGROUNDS', (0, 1), (-1, -2), [CONTRAST_COLOR, colors.white]),
        ('FONTNAME', (0, 1), (-1, -2), 'Helvetica'),
        ('FONTSIZE', (0, 1), (-1, -2), TABLE_FONT_SIZE),
        ('ALIGN', (0, 1), (-1, -2), 'CENTER'),
        ('ALIGN', (3, 1), (3, -2), 'CENTER'),  # Center align amount column
        
        # Total row
        ('BACKGROUND', (0, -1), (-1, -1), CONTRAST_COLOR),
        ('TEXTCOLOR', (0, -1), (-1, -1), BRAND_COLOR),
        ('FONTNAME', (0, -1), (-1, -1), 'Helvetica-Bold'),
        ('FONTSIZE', (0, -1), (-1, -1), NORMAL_FONT_SIZE + 1),
        ('ALIGN', (0, -1), (2, -1), 'CENTER'),  # Center align "TOTAL:" text
        ('ALIGN', (3, -1), (3, -1), 'CENTER'),  # Center align total amount
        
        # Card styling - thinner borders
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),  # Thinner internal lines
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),  # Thinner card border
        ('LINEBELOW', (0, 0), (-1, 0), 1.5, BRAND_COLOR),  # Thinner header line
        ('LINEABOVE', (0, -1), (-1, -1), 1, BRAND_COLOR),  # Thinner total line
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('TOPPADDING', (0, 0), (-1, -1), 8),  # Restored original padding
        ('BOTTOMPADDING', (0, 0), (-1, -1), 8),  # Restored original padding
    ]))
    
    # Wrap heading + table together to prevent splits
    invoice_header = Paragraph("Overdue Invoices", heading_style)
    invoice_section = KeepTogether([invoice_header, Spacer(1, 10), invoice_table])
    elements.append(invoice_section)
    elements.append(Spacer(1, 20))  # Restored better spacing
    
    # Get bank details from company config
    BANK_NAME = company_config.get('bank_name', 'Bank Name')
    ACCOUNT_NAME = company_config.get('account_name', 'Account Name')
    ACCOUNT_NUMBER = company_config.get('account_number', 'Account Number')
    IFSC_CODE = company_config.get('ifsc_code', 'IFSC Code')
    
    payment_data = [
        ['Bank Name:', BANK_NAME],
        ['Account Name:', ACCOUNT_NAME],
        ['Account Number:', ACCOUNT_NUMBER],
        ['IFSC Code:', IFSC_CODE],
    ]
    
    payment_table = Table(payment_data, colWidths=[2*inch, 4.5*inch])
    payment_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.white),
        ('TEXTCOLOR', (0, 0), (0, -1), BRAND_COLOR),
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica-Bold'),
        ('FONTSIZE', (0, 0), (-1, -1), NORMAL_FONT_SIZE),
        ('ALIGN', (0, 0), (0, -1), 'LEFT'),
        ('ALIGN', (1, 0), (1, -1), 'LEFT'),
        ('LEFTPADDING', (0, 0), (-1, -1), 12),
        ('RIGHTPADDING', (0, 0), (-1, -1), 12),
        ('TOPPADDING', (0, 0), (-1, -1), 10),  # Restored original padding
        ('BOTTOMPADDING', (0, 0), (-1, -1), 10),  # Restored original padding
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),  # Thinner borders
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),  # Thinner card border
        ('ROWBACKGROUNDS', (0, 0), (-1, -1), [CONTRAST_COLOR, colors.white]),
    ]))
    
    # Wrap heading + table together to prevent splits
    payment_header = Paragraph("Payment Details", heading_style)
    payment_section = KeepTogether([payment_header, Spacer(1, 10), payment_table])
    elements.append(payment_section)
    elements.append(Spacer(1, 20))  # Restored better spacing
    
    # Get contact details from company config
    COMPANY_EMAIL = company_config.get('company_email', 'Email')
    COMPANY_PHONE = company_config.get('company_phone', 'Phone')
    
    contact_data = [
        ['Email:', COMPANY_EMAIL],
        ['Phone:', COMPANY_PHONE],
    ]
    
    contact_table = Table(contact_data, colWidths=[2*inch, 4.5*inch])
    contact_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), colors.white),
        ('TEXTCOLOR', (0, 0), (0, -1), BRAND_COLOR),
        ('FONTNAME', (0, 0), (0, -1), 'Helvetica-Bold'),
        ('FONTNAME', (1, 0), (1, -1), 'Helvetica'),
        ('FONTSIZE', (0, 0), (-1, -1), NORMAL_FONT_SIZE),
        ('ALIGN', (0, 0), (0, -1), 'LEFT'),
        ('ALIGN', (1, 0), (1, -1), 'LEFT'),
        ('LEFTPADDING', (0, 0), (-1, -1), 12),
        ('RIGHTPADDING', (0, 0), (-1, -1), 12),
        ('TOPPADDING', (0, 0), (-1, -1), 10),  # Restored original padding
        ('BOTTOMPADDING', (0, 0), (-1, -1), 10),  # Restored original padding
        ('GRID', (0, 0), (-1, -1), 0.3, colors.HexColor('#e0e0e0')),  # Thinner borders
        ('BOX', (0, 0), (-1, -1), 1.5, BRAND_COLOR),  # Thinner card border
        ('ROWBACKGROUNDS', (0, 0), (-1, -1), [CONTRAST_COLOR, colors.white]),
    ]))
    
    # Wrap heading + table together to prevent splits
    contact_header = Paragraph("Contact Us", heading_style)
    contact_section = KeepTogether([contact_header, Spacer(1, 10), contact_table])
    elements.append(contact_section)
    elements.append(Spacer(1, 25))  # Restored better spacing before footer
    
    # Footer with brand color line - restored original text
    footer_line = Table([['']], colWidths=[6.5*inch])
    footer_line.setStyle(TableStyle([
        ('LINEABOVE', (0, 0), (-1, 0), 1.5, BRAND_COLOR),  # Thinner line
    ]))
    elements.append(footer_line)
    elements.append(Spacer(1, 10))  # Restored better spacing
    
    footer = Paragraph(
        f"<i>This statement was generated on {datetime.now().strftime('%d %B %Y at %I:%M %p')}</i><br/>" +
        "<i>Please ignore if payment has already been made. For any discrepancies, contact us immediately.</i>",
        ParagraphStyle('Footer', parent=normal_style, fontSize=8, textColor=colors.grey, alignment=TA_CENTER)
    )
    elements.append(footer)
    
    # Build PDF
    try:
        doc.build(elements)
        print(f"  ✅ PDF generated: {filename}")
        return filename
    except Exception as e:
        print(f"  ❌ Error generating PDF: {str(e)}")
        return None


def generate_all_customer_pdfs(customers_dict):
    """Generate individual PDF invoices for all customers."""
    pdf_files = {}
    
    print("\n" + "="*60)
    print("Generating Individual Customer Invoice PDFs")
    print("="*60)
    
    for customer_name, customer_data in customers_dict.items():
        print(f"\n📄 Generating PDF for {customer_name}...")
        pdf_path = generate_customer_invoice_pdf(customer_data)
        
        if pdf_path:
            pdf_files[customer_name] = pdf_path
    
    print(f"\n✅ Generated {len(pdf_files)} customer PDFs")
    print(f"📁 PDFs saved in: output/pdfs/")
    
    return pdf_files


if __name__ == "__main__":
    print("🎨 JLD Minerals Custom PDF Generator")
    print("=" * 70)
    print(f"\n📝 Brand Settings:")
    print(f"  Brand Color: #2b235e")
    print(f"  Contrast Color: #e8e5f2 (light lavender)")
    print(f"  Logo: {LOGO_PATH} (top right)")
    print(f"  Rupee Symbol: {RUPEE_SYMBOL}")
    print("\n" + "=" * 70)
    
    # Test PDF generation
    test_customer = {
        'customer_name': 'Multistone Granito Pvt Ltd',
        'customer_email': 'contact@multistone.com',
        'customer_phone': '+919876543210',
        'invoices': [
            {'id': 'INV-2534', 'invoice_date': '20-06-2025', 'due_date': '20-06-2025', 'amount': 38771, 'days_overdue': 81},
            {'id': 'INV-2542', 'invoice_date': '21-06-2025', 'due_date': '21-06-2025', 'amount': 38588, 'days_overdue': 80},
            {'id': 'INV-2598', 'invoice_date': '23-06-2025', 'due_date': '23-06-2025', 'amount': 39231, 'days_overdue': 78}
        ],
        'total_amount': 116590
    }
    
    print("\n🧪 Generating test PDF...")
    pdf_path = generate_customer_invoice_pdf(test_customer)
    
    if pdf_path:
        print(f"\n✅ Test successful! PDF created at: {pdf_path}")
        print("📂 Check the output/pdfs/ folder")
        print(f"\n✨ Your custom design:")
        print(f"   • Brand color #2b235e applied")
        print(f"   • Logo positioned top right")
        print(f"   • Clean layout without extra text")
    else:
        print("\n❌ Test failed!")


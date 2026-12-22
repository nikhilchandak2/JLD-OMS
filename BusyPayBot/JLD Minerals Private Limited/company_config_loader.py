"""
Company Configuration Loader
Loads company-specific settings from JSON files named after company names.
"""
import os
import json


def load_company_config(company_name=None):
    """
    Load company-specific configuration from JSON file.
    
    Args:
        company_name (str): Company name. If None, tries to detect from company.txt or environment variable.
        
    Returns:
        dict: Company configuration with defaults if not found
    """
    # Default company config (fallback)
    default_config = {
        "company_name": "JLD Minerals Private Limited",
        "company_display_name": "JLD Minerals",
        "company_email": "accounts@jldminerals.com",
        "company_phone": "+91-9929415700",
        "accountant_name": "Accounting Team",
        "bank_name": "ICICI Bank",
        "account_name": "JLD Minerals Private Limited",
        "account_number": "670051200131",
        "ifsc_code": "ICIC0006700",
        "brand_color": "#2b235e",
        "contrast_color": "#e8e5f2",
        "logo_path": "jld-logo.webp"
    }
    
    # Detect company name if not provided
    if not company_name:
        company_name = detect_company_name()
    
    if not company_name:
        print("⚠️  No company name detected. Using default configuration.")
        return default_config
    
    # Load company config file
    config_dir = "company_configs"
    if not os.path.exists(config_dir):
        os.makedirs(config_dir)
        print(f"📁 Created {config_dir} directory")
    
    # JSON file name is exactly the company name
    config_file = os.path.join(config_dir, f"{company_name}.json")
    
    if not os.path.exists(config_file):
        print(f"⚠️  Company config not found: {config_file}")
        print(f"   Using default configuration for: {company_name}")
        # Create a template file for the company
        create_template_config(config_file, company_name, default_config)
        return default_config
    
    try:
        with open(config_file, 'r', encoding='utf-8') as f:
            config = json.load(f)
        
        # Merge with defaults to ensure all keys exist
        merged_config = {**default_config, **config}
        print(f"✅ Loaded company config: {company_name}")
        return merged_config
        
    except json.JSONDecodeError as e:
        print(f"❌ Error reading company config {config_file}: {e}")
        print(f"   Using default configuration")
        return default_config
    except Exception as e:
        print(f"❌ Error loading company config: {e}")
        return default_config


def detect_company_name():
    """
    Detect company name from various sources.
    
    Returns:
        str: Company name or None
    """
    # Method 1: Check company.txt file
    if os.path.exists("company.txt"):
        try:
            with open("company.txt", 'r', encoding='utf-8') as f:
                company_name = f.read().strip()
                if company_name:
                    return company_name
        except Exception as e:
            print(f"⚠️  Error reading company.txt: {e}")
    
    # Method 2: Check environment variable
    company_name = os.getenv("COMPANY_NAME")
    if company_name:
        return company_name
    
    # Method 3: Check config.json for company name
    try:
        with open("config.json", 'r', encoding='utf-8') as f:
            config = json.load(f)
            company_name = config.get("COMPANY_NAME")
            if company_name:
                return company_name
    except Exception:
        pass
    
    return None


def create_template_config(config_file, company_name, default_config):
    """
    Create a template config file for a company.
    
    Args:
        config_file (str): Path to config file
        company_name (str): Company name
        default_config (dict): Default configuration
    """
    try:
        template_config = {
            "company_name": company_name,
            "company_display_name": company_name,
            "company_email": default_config["company_email"],
            "company_phone": default_config["company_phone"],
            "accountant_name": default_config["accountant_name"],
            "bank_name": "ICICI Bank",
            "account_name": company_name,
            "account_number": "YOUR_ACCOUNT_NUMBER",
            "ifsc_code": "YOUR_IFSC_CODE",
            "brand_color": default_config["brand_color"],
            "contrast_color": default_config["contrast_color"],
            "logo_path": default_config.get("logo_path", "")
        }
        
        with open(config_file, 'w', encoding='utf-8') as f:
            json.dump(template_config, f, indent=2, ensure_ascii=False)
        
        print(f"📝 Created template config file: {config_file}")
        print(f"   Please update it with your company-specific details")
        
    except Exception as e:
        print(f"⚠️  Could not create template config: {e}")


def get_company_config(company_name=None):
    """
    Convenience function to get current company config.
    Used throughout the codebase.
    
    Args:
        company_name (str, optional): Company name. If None, auto-detects.
    
    Returns:
        dict: Company configuration
    """
    return load_company_config(company_name)


"""
Offline Reminder Tracking Module for Windows PC
Tracks reminder history for overdue invoices with configurable intervals.
Uses reminder_history.json for persistence and config.json for settings.
"""

import json
import os
from datetime import datetime, timedelta


# File to store reminder history data
LOG_FILE = "reminder_history.json"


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


def _load_reminder_log():
    """
    Load the reminder log from file.
    
    Returns:
        dict: Dictionary containing reminder log data
    """
    if not os.path.exists(LOG_FILE):
        return {}
    
    try:
        with open(LOG_FILE, 'r') as f:
            return json.load(f)
    except (json.JSONDecodeError, FileNotFoundError):
        print(f"Warning: Could not read {LOG_FILE}. Starting with empty log.")
        return {}


def _save_reminder_log(log_data):
    """
    Save the reminder log to file.
    
    Args:
        log_data (dict): Dictionary containing reminder log data
    """
    try:
        with open(LOG_FILE, 'w') as f:
            json.dump(log_data, f, indent=2)
    except Exception as e:
        print(f"Error saving reminder log: {str(e)}")


def should_send_reminder(customer_email):
    """
    Check if a reminder should be sent for the given customer.
    Considers time elapsed since last reminder (no limit on total reminders).
    
    Args:
        customer_email (str): The customer email to check
        
    Returns:
        tuple: (should_send: bool, reason: str)
    """
    config = load_config()
    reminder_interval = config.get('REMINDER_INTERVAL_DAYS', 7)
    
    log_data = _load_reminder_log()
    
    # If customer not in log, send first reminder
    if customer_email not in log_data:
        return True, "First reminder"
    
    customer_data = log_data[customer_email]
    
    # Get reminder count for display (no limit check)
    reminders_sent = customer_data.get("count", 0)
    
    # Check if enough time has passed since last reminder
    last_sent = customer_data.get("last_sent")
    if last_sent:
        try:
            last_sent_date = datetime.fromisoformat(last_sent)
            days_since_last = (datetime.now() - last_sent_date).days
            
            if days_since_last < reminder_interval:
                return False, f"Too soon (last sent {days_since_last} days ago, need {reminder_interval})"
        except ValueError:
            # If date parsing fails, allow sending
            pass
    
    return True, f"Reminder #{reminders_sent + 1}"


def log_reminder(customer_email):
    """
    Log that a reminder has been sent for the given customer.
    Updates reminder count and last sent timestamp.
    
    Args:
        customer_email (str): The customer email to log
    """
    log_data = _load_reminder_log()
    
    # Initialize or update entry
    if customer_email not in log_data:
        log_data[customer_email] = {
            "count": 0,
            "last_sent": None
        }
    
    # Update reminder data
    log_data[customer_email]["count"] += 1
    log_data[customer_email]["last_sent"] = datetime.now().isoformat()
    
    _save_reminder_log(log_data)
    
    count = log_data[customer_email]["count"]
    print(f"  → Logged reminder #{count} for customer {customer_email}")


def get_reminder_history():
    """
    Get the complete reminder history.
    
    Returns:
        dict: Dictionary containing all reminder log entries
    """
    return _load_reminder_log()


def clear_reminder_log():
    """
    Clear all entries from the reminder log.
    Use with caution - this will allow reminders to be sent again for all invoices.
    """
    if os.path.exists(LOG_FILE):
        os.remove(LOG_FILE)
        print("Reminder log cleared")
    else:
        print("No reminder log file found")


def get_reminder_stats():
    """
    Get statistics about reminders sent.
    
    Returns:
        dict: Statistics about reminders
    """
    log_data = _load_reminder_log()
    
    stats = {
        "total_invoices_tracked": len(log_data),  # Keep same key name for backward compatibility
        "total_reminders_sent": 0,
        "average_reminders": 0
    }
    
    for customer_email, data in log_data.items():
        reminders_sent = data.get("count", 0)
        stats["total_reminders_sent"] += reminders_sent
    
    if len(log_data) > 0:
        stats["average_reminders"] = round(stats["total_reminders_sent"] / len(log_data), 1)
    
    return stats


def reset_customer_reminders(customer_email):
    """
    Reset reminder count for a specific customer.
    
    Args:
        customer_email (str): The customer email to reset
    """
    log_data = _load_reminder_log()
    
    if customer_email in log_data:
        log_data[customer_email]["count"] = 0
        log_data[customer_email]["last_sent"] = None
        _save_reminder_log(log_data)
        print(f"Reset reminders for customer {customer_email}")
    else:
        print(f"No reminder entry found for customer {customer_email}")


def remove_reminder_entry(customer_email):
    """
    Remove a specific customer from the reminder log completely.
    This will allow a reminder to be sent again for this customer.
    
    Args:
        customer_email (str): The customer email to remove from the log
    """
    log_data = _load_reminder_log()
    
    if customer_email in log_data:
        del log_data[customer_email]
        _save_reminder_log(log_data)
        print(f"Removed reminder entry for customer {customer_email}")
    else:
        print(f"No reminder entry found for customer {customer_email}") 
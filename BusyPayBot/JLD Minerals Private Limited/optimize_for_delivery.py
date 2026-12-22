"""Optimize config.json settings to reduce Error 63049"""
import json
import os

def optimize_config():
    """Update config.json with optimized settings for better delivery"""
    
    config_path = 'config.json'
    
    if not os.path.exists(config_path):
        print("❌ config.json not found!")
        return
    
    # Read current config
    with open(config_path, 'r') as f:
        config = json.load(f)
    
    print("=" * 70)
    print("OPTIMIZING CONFIG FOR BETTER WHATSAPP DELIVERY")
    print("=" * 70)
    
    print("\n📊 Current Settings:")
    print(f"   WHATSAPP_DELAY_SECONDS: {config.get('WHATSAPP_DELAY_SECONDS', 60)}")
    print(f"   MAX_WHATSAPP_PER_DAY: {config.get('MAX_WHATSAPP_PER_DAY', 50)}")
    print(f"   BATCH_SIZE: {config.get('BATCH_SIZE', 20)}")
    print(f"   REMINDER_INTERVAL_DAYS: {config.get('REMINDER_INTERVAL_DAYS', 0)}")
    
    # Recommended optimizations
    optimizations = {
        'WHATSAPP_DELAY_SECONDS': 120,  # 2 minutes between messages
        'MAX_WHATSAPP_PER_DAY': 20,      # Max 20 per day
        'BATCH_SIZE': 8,                 # Smaller batches
        'REMINDER_INTERVAL_DAYS': 2      # Spread over 2 days
    }
    
    print("\n✅ Recommended Optimizations:")
    changes_made = False
    
    for key, recommended_value in optimizations.items():
        current_value = config.get(key, None)
        if current_value != recommended_value:
            print(f"   {key}: {current_value} → {recommended_value}")
            config[key] = recommended_value
            changes_made = True
        else:
            print(f"   {key}: {current_value} ✓ (already optimized)")
    
    if changes_made:
        # Backup original
        backup_path = 'config.json.backup'
        with open(backup_path, 'w') as f:
            json.dump(config, f, indent=2)
        print(f"\n💾 Backup saved: {backup_path}")
        
        # Save optimized config
        with open(config_path, 'w') as f:
            json.dump(config, f, indent=2)
        
        print(f"\n✅ Config optimized! Changes saved to {config_path}")
        print("\n📋 New Settings:")
        for key, value in optimizations.items():
            print(f"   {key}: {value}")
    else:
        print("\n✅ Config is already optimized!")
    
    print("\n" + "=" * 70)
    print("💡 Additional Tips:")
    print("   1. Check Meta Business Manager for quality rating")
    print("   2. Ask customers to reply to improve engagement")
    print("   3. Wait 24-48 hours before retrying failed numbers")
    print("   4. Send to different customer groups on different days")
    print("=" * 70)

if __name__ == "__main__":
    optimize_config()





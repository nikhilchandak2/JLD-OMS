"""
URL Shortener for S3 Presigned URLs
Uses TinyURL API (free, no API key required) to shorten long S3 URLs
"""
import requests
import json

def shorten_url(long_url, service='tinyurl'):
    """
    Shorten a long URL using a URL shortening service.
    
    Args:
        long_url (str): The long URL to shorten
        service (str): Service to use ('tinyurl', 'is.gd', or 'custom')
        
    Returns:
        str: Shortened URL, or original URL if shortening fails
    """
    if not long_url:
        return long_url
    
    try:
        if service == 'tinyurl':
            # TinyURL API (free, no API key)
            api_url = "https://tinyurl.com/api-create.php"
            params = {'url': long_url}
            response = requests.get(api_url, params=params, timeout=10)
            
            if response.status_code == 200 and response.text.startswith('http'):
                short_url = response.text.strip()
                print(f"    🔗 URL shortened: {len(long_url)} → {len(short_url)} chars")
                return short_url
            else:
                print(f"    ⚠️  TinyURL failed, using original URL")
                return long_url
                
        elif service == 'is.gd':
            # is.gd API (free, no API key)
            api_url = "https://is.gd/create.php"
            params = {'format': 'json', 'url': long_url}
            response = requests.get(api_url, params=params, timeout=10)
            
            if response.status_code == 200:
                data = response.json()
                if 'shorturl' in data:
                    short_url = data['shorturl']
                    print(f"    🔗 URL shortened: {len(long_url)} → {len(short_url)} chars")
                    return short_url
            
            print(f"    ⚠️  is.gd failed, using original URL")
            return long_url
            
        else:
            # No shortening, return original
            return long_url
            
    except Exception as e:
        print(f"    ⚠️  URL shortening failed: {str(e)[:50]}, using original URL")
        return long_url


def shorten_url_with_fallback(long_url):
    """
    Try to shorten URL with fallback to original if it fails.
    Tries multiple services in order.
    
    Args:
        long_url (str): The long URL to shorten
        
    Returns:
        str: Shortened URL or original if all services fail
    """
    # Try TinyURL first
    short_url = shorten_url(long_url, service='tinyurl')
    
    # If it didn't shorten (returned original), try is.gd
    if short_url == long_url:
        short_url = shorten_url(long_url, service='is.gd')
    
    return short_url


if __name__ == "__main__":
    # Test the URL shortener
    test_url = "https://jld-reminders.s3.ap-south-1.amazonaws.com/statements/test.pdf?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIAWD4KNNMFGJVLNJ4B%2F20251229%2Fap-south-1%2Fs3%2Faws4_request&X-Amz-Date=20251229T120000Z&X-Amz-Expires=86400&X-Amz-SignedHeaders=host&X-Amz-Signature=abc123def456"
    
    print("Testing URL Shortener:")
    print(f"Original URL length: {len(test_url)}")
    print(f"Original URL: {test_url[:100]}...")
    
    short = shorten_url_with_fallback(test_url)
    print(f"\nShortened URL length: {len(short)}")
    print(f"Shortened URL: {short}")





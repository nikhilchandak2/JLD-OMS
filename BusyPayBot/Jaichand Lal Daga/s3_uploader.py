import os
import boto3
import requests
from botocore.client import Config
from datetime import datetime

def s3_presigned_pdf(local_path: str,
                     bucket: str = "jld-reminders",
                     region: str = "ap-south-1",
                     expire_seconds: int = 86400,
                     keep_history: bool = False) -> str:
    """
    Securely uploads a PDF to a private S3 bucket and returns a presigned URL that
    WhatsApp/Twilio can access for a short time. Works even if ACLs and public access
    are completely disabled (Bucket owner enforced).
    """

    s3 = boto3.client(
        "s3",
        region_name=region,
        endpoint_url=f"https://s3.{region}.amazonaws.com",
        config=Config(
            signature_version="s3v4",
            s3={"addressing_style": "virtual"}
        )
    )

    file_name = os.path.basename(local_path)
    if keep_history:
        base, ext = os.path.splitext(file_name)
        key = f"statements/{base}_{datetime.today().strftime('%Y-%m-%d')}{ext}"
    else:
        key = f"statements/{file_name}"

    # Upload the file privately (no ACL, no public-read)
    s3.upload_file(
        local_path,
        bucket,
        key,
        ExtraArgs={"ContentType": "application/pdf"}
    )

    # Create a true signed GET URL (valid temporarily)
    url = s3.generate_presigned_url(
        ClientMethod="get_object",
        Params={"Bucket": bucket, "Key": key},
        ExpiresIn=expire_seconds,
        HttpMethod="GET"
    )
    print("✅ Presigned URL generated (private):", url)
    return url


def presign_pdf_fresh(local_path: str,
                      bucket: str = "jld-reminders",
                      region: str = "ap-south-1",
                      expire_seconds: int = 3600,
                      keep_history: bool = False) -> str:
    """
    Uploads a PDF file and generates a fresh presigned GET URL with shorter expiration.
    Ideal for WhatsApp/Twilio scenarios where the URL needs to be fetched immediately.
    """
    s3 = boto3.client(
        "s3",
        region_name=region,
        endpoint_url=f"https://s3.{region}.amazonaws.com",
        config=Config(
            signature_version="s3v4",
            s3={"addressing_style": "virtual"}
        )
    )

    file_name = os.path.basename(local_path)
    if keep_history:
        base, ext = os.path.splitext(file_name)
        key = f"statements/{base}_{datetime.today().strftime('%Y-%m-%d')}{ext}"
    else:
        key = f"statements/{file_name}"

    # Upload the file privately
    s3.upload_file(
        local_path,
        bucket,
        key,
        ExtraArgs={"ContentType": "application/pdf"}
    )

    # Generate presigned URL with GET method
    url = s3.generate_presigned_url(
        ClientMethod="get_object",
        Params={"Bucket": bucket, "Key": key},
        ExpiresIn=expire_seconds,
        HttpMethod="GET"
    )
    return url


def is_url_head_ok(url: str) -> tuple[bool, int, str]:
    """
    Returns (ok, status_code, content_type) by verifying the URL.
    Uses GET request with stream=True to avoid downloading the entire file.
    Some S3 buckets block HEAD requests on presigned URLs.
    """
    try:
        # Use GET with stream=True to check without downloading full file
        response = requests.get(url, timeout=10, stream=True)
        content_type = response.headers.get("Content-Type", "")
        status_code = response.status_code
        
        # Close the connection immediately without reading the body
        response.close()
        
        return (response.status_code == 200, status_code, content_type)
    except Exception as e:
        print(f"❌ URL verification failed: {e}")
        return (False, 0, "")


if __name__ == "__main__":
    test_pdf = "output/pdfs/Test_Customer_Ltd_20251015.pdf"
    if os.path.exists(test_pdf):
        url = s3_presigned_pdf(test_pdf)
        print("✅ Uploaded and got presigned URL:", url)
    else:
        print("No sample.pdf found to upload.")

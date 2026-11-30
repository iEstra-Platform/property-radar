"""Generate ignored development credentials. Never print secrets."""
from pathlib import Path
import base64
import secrets

root = Path(__file__).resolve().parents[1]
path = root / ".env"
if path.exists():
    print("Existing .env retained.")
else:
    content = (root / ".env.example").read_text(encoding="utf-8")
    values = {
        "APP_KEY": "base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
        "POSTGRES_PASSWORD": secrets.token_hex(24),
        "S3_ACCESS_KEY": secrets.token_hex(12),
        "S3_SECRET_KEY": secrets.token_hex(32),
    }
    for key, value in values.items():
        content = content.replace(f"{key}=\n", f"{key}={value}\n")
    with path.open("x", encoding="utf-8", newline="\n") as output:
        output.write(content)
    print("Created .env with unique local credentials.")

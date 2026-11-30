"""Verify real gateway routes and API envelopes; no dependencies."""
import json
import os
from urllib.error import HTTPError
from urllib.request import urlopen

public = f"http://127.0.0.1:{os.environ.get('GATEWAY_PORT', '8080')}"
admin = f"http://127.0.0.1:{os.environ.get('ADMIN_PORT', '8081')}"
for base, path in [(public, "/"), (public, "/property-radar"), (public, "/condo-radar"),
                   (public, "/search?q=Cebu&application=condo-radar"), (admin, "/")]:
    with urlopen(base + path, timeout=60) as response:
        assert response.status == 200, path
        assert b"PropertyRadar" in response.read(), path
for path in ["/api/v1/health", "/api/v1/ready"]:
    with urlopen(public + path, timeout=10) as response:
        payload = json.load(response)
        assert payload["data"]["status"] == "ok"
        assert payload["meta"]["request_id"] == response.headers["X-Request-ID"]
try:
    urlopen(public + "/api/v1/missing", timeout=10)
    raise AssertionError("Missing API route returned success")
except HTTPError as error:
    assert error.code == 404
    assert json.load(error)["error"]["code"] == "http_error"
print("Gateway, public routes, administration, readiness and error envelopes passed.")

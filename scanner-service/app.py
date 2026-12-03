#!/usr/bin/env python3
"""
TaisarTownHub private malware scanning service — REFERENCE IMPLEMENTATION.

Scanning ONLY. It does NOT host the website and does NOT contain the database.
Hostinger keeps the website + MySQL; R2 keeps private files. This service just
accepts file bytes over authenticated HTTPS, scans them with ClamAV, and returns
a signed verdict that the Laravel RemoteClamAVScanner adapter verifies.

Do not expose this service publicly without TLS + firewall restrictions.
No file content, token, or signature is ever written to logs.
"""
import hashlib
import hmac
import json
import os
import re
import subprocess
import sys
import tempfile
import threading
import time
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit

TOKEN = os.environ.get("TTH_SCAN_TOKEN", "")
SIGNING_KEY = os.environ.get("TTH_SCAN_SIGNING_KEY", "")
CLAMSCAN = os.environ.get("TTH_CLAMSCAN", "clamscan")
MAX_BYTES = int(os.environ.get("TTH_MAX_BYTES", str(25 * 1024 * 1024)))
SCAN_TIMEOUT = int(os.environ.get("TTH_SCAN_TIMEOUT", "30"))
MAX_AGE_SECONDS = int(os.environ.get("TTH_MAX_AGE_SECONDS", "300"))
PRIVATE_TMP = os.environ.get("TTH_PRIVATE_TMP", "/var/lib/tth-scanner/tmp")
BIND_HOST = os.environ.get("TTH_BIND_HOST", "127.0.0.1")
BIND_PORT = int(os.environ.get("TTH_BIND_PORT", "8080"))

# Bounded duplicate-request cache: same (nonce, sha256) returns same verdict.
DEDUP_TTL = int(os.environ.get("TTH_DEDUP_TTL_SECONDS", "300"))
_dedup = {}
_dedup_lock = threading.Lock()

VERDICTS = {"clean", "infected", "error", "timeout", "unavailable"}


def canonical(nonce, sha256, size, timestamp, path, query):
    return "\n".join([
        "POST",
        path + ("?" + query if query else ""),
        "sha256=" + sha256,
        "size=" + str(size),
        "timestamp=" + timestamp,
        "nonce=" + nonce,
    ]).encode("utf-8")


def clamp_int(value, default=0):
    try:
        return int(value)
    except (TypeError, ValueError):
        return default


def write_verdict(handler, payload, status_code=200):
    raw = json.dumps(payload, separators=(",", ":"), ensure_ascii=False).encode("utf-8")
    signature = hmac.new(SIGNING_KEY.encode("utf-8"), raw, hashlib.sha256).hexdigest()
    handler.send_response(status_code)
    handler.send_header("Content-Type", "application/json")
    handler.send_header("Content-Length", str(len(raw)))
    handler.send_header("X-TTH-Response-Signature", "sha256=" + signature)
    handler.send_header("Cache-Control", "no-store")
    handler.end_headers()
    handler.wfile.write(raw)


def scan_bytes(data, sha256):
    """Run a genuine ClamAV scan on a private temp copy. Never returns clean on error."""
    os.makedirs(PRIVATE_TMP, mode=0o700, exist_ok=True)
    path = None
    try:
        with tempfile.NamedTemporaryFile(prefix="tthscan_", dir=PRIVATE_TMP, delete=False) as fh:
            os.chmod(fh.name, 0o600)
            fh.write(data)
            path = fh.name

        result = subprocess.run(
            [CLAMSCAN, "--stdout", "--no-summary", "--", path],
            stdout=subprocess.PIPE,
            stderr=subprocess.DEVNULL,
            timeout=SCAN_TIMEOUT,
            check=False,
        )
        output = result.stdout.decode("utf-8", errors="replace") if result.stdout else ""

        if result.returncode == 0:
            return "clean", []
        if result.returncode == 1:
            threats = [line.strip() for line in output.splitlines() if "FOUND" in line]
            return "infected", threats[:20] or ["clamav_infected"]
        return "error", []
    except subprocess.TimeoutExpired:
        return "timeout", []
    except Exception:
        return "error", []
    finally:
        if path:
            try:
                os.unlink(path)
            except OSError:
                pass


class Handler(BaseHTTPRequestHandler):
    server_version = "TTHPrivateScanner/1.0"
    protocol_version = "HTTP/1.1"

    def log_message(self, fmt, *args):
        # No headers, tokens, paths or file content in access logs.
        sys.stderr.write("[tth-scanner] %s - %s\n" % (self.address_string(), fmt % args))

    def _read_body(self):
        length = clamp_int(self.headers.get("Content-Length"))
        if length <= 0 or length > MAX_BYTES:
            return None
        return self.rfile.read(length)

    def do_GET(self):
        if urlsplit(self.path).path == "/health":
            write_verdict(self, {
                "status": "unavailable",
                "service": "tth-private-clamav",
                "ready": bool(TOKEN and SIGNING_KEY),
                "timestamp": datetime.now(timezone.utc).isoformat(),
            })
            return
        self.send_error(404)

    def do_POST(self):
        url = urlsplit(self.path)
        if url.path != "/scan":
            self.send_error(404)
            return

        auth = self.headers.get("Authorization", "")
        if not hmac.compare_digest(auth, "Bearer " + TOKEN) or not TOKEN:
            write_verdict(self, {"status": "error", "reason": "auth_failed"}, 401)
            return

        nonce = self.headers.get("X-TTH-Scan-Nonce", "")
        sha256 = self.headers.get("X-TTH-Scan-SHA256", "").lower()
        size = clamp_int(self.headers.get("X-TTH-Scan-Size"), -1)
        timestamp = self.headers.get("X-TTH-Scan-Timestamp", "")
        signature = self.headers.get("X-TTH-Scan-Signature", "")

        if not (nonce and re.fullmatch(r"[0-9a-f]{32}", nonce)
                and re.fullmatch(r"[0-9a-f]{64}", sha256)
                and size >= 0 and timestamp.isdigit() and signature.startswith("sha256=")):
            write_verdict(self, {"status": "error", "reason": "invalid_request"}, 400)
            return

        if abs(int(time.time()) - int(timestamp)) > MAX_AGE_SECONDS:
            write_verdict(self, {"status": "error", "reason": "stale_request"}, 400)
            return

        expected_sig = hmac.new(
            SIGNING_KEY.encode("utf-8"),
            canonical(nonce, sha256, size, timestamp, url.path, url.query),
            hashlib.sha256,
        ).hexdigest()
        if not hmac.compare_digest(expected_sig, signature[len("sha256="):]):
            write_verdict(self, {"status": "error", "reason": "bad_signature"}, 401)
            return

        data = self._read_body()
        if data is None or len(data) != size:
            write_verdict(self, {"status": "error", "reason": "invalid_size"}, 413)
            return
        if hashlib.sha256(data).hexdigest() != sha256:
            write_verdict(self, {"status": "error", "reason": "checksum_mismatch"}, 400)
            return

        cache_key = (nonce, sha256)
        with _dedup_lock:
            cached = _dedup.get(cache_key)
        if cached and time.time() - cached[0] <= DEDUP_TTL:
            status, threats = cached[1], cached[2]
        else:
            status, threats = scan_bytes(data, sha256)
            with _dedup_lock:
                for key, value in list(_dedup.items()):
                    if time.time() - value[0] > DEDUP_TTL:
                        _dedup.pop(key, None)
                _dedup[cache_key] = (time.time(), status, threats)

        verdict = {
            "status": status if status in VERDICTS else "error",
            "sha256": sha256,
            "request_id": nonce,
            "scanner": "clamav-private-remote",
            "scanned_at": datetime.now(timezone.utc).isoformat(),
            "threats": threats,
        }
        # Verdict authenticity: detached HMAC header over the exact raw body.
        write_verdict(self, verdict)
        # Only a non-content log line:
        sys.stderr.write("[tth-scanner] scan request_id=%s status=%s bytes=%d\n" % (nonce[:8], verdict["status"], size))


def main():
    if not TOKEN or not SIGNING_KEY:
        sys.stderr.write("[tth-scanner] FATAL: TTH_SCAN_TOKEN and TTH_SCAN_SIGNING_KEY are required\n")
        sys.exit(1)
    if os.path.exists(CLAMSCAN) is False and not os.access(CLAMSCAN, os.X_OK):
        # Allow PATH resolution too.
        from shutil import which
        if which(CLAMSCAN) is None:
            sys.stderr.write("[tth-scanner] FATAL: clamscan binary not found\n")
            sys.exit(1)
    server = ThreadingHTTPServer((BIND_HOST, BIND_PORT), Handler)
    sys.stderr.write("[tth-scanner] listening on %s:%d\n" % (BIND_HOST, BIND_PORT))
    server.serve_forever()


if __name__ == "__main__":
    main()

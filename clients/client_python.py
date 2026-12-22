#!/usr/bin/env python3
"""
Klien uji Python (hanya pustaka standar: urllib) -> bukti komunikasi lintas bahasa & stateless.

Pemakaian:
    python3 clients/client_python.py
    python3 clients/client_python.py --base http://127.0.0.1:8000

API key dibaca dari environment API_KEY_ADMIN / API_KEY_READER (default: kunci demo .env.example).
"""
import argparse
import json
import os
import socket
import sys
import time
import urllib.error
import urllib.request

parser = argparse.ArgumentParser()
parser.add_argument("--base", default="http://127.0.0.1:8000")
parser.add_argument("--dead", default="http://127.0.0.1:8999")
args = parser.parse_args()

BASE = args.base.rstrip("/")
DEAD = args.dead.rstrip("/")
API = "/api/v1"
ADMIN = os.environ.get("API_KEY_ADMIN", "demo-admin-key-2026")
READER = os.environ.get("API_KEY_READER", "demo-reader-key-2026")
stat = {"pass": 0, "fail": 0}


def call(sid, title, method, url, headers=None, body=None, timeout=10, expect=None, expect_timeout=False):
    """Kirim 1 request, cetak request/response, bandingkan dengan harapan."""
    headers = dict(headers or {})
    data = body.encode() if isinstance(body, str) else None
    print("=" * 78)
    print(f"[{sid}] {title}")
    print(">>> REQUEST")
    print(f"{method} {url}")
    for k, v in headers.items():
        print(f"{k}: {v[:4] + '******' if k.lower() == 'x-api-key' else v}")
    print(f"Timeout klien: {timeout} detik")
    if body is not None:
        try:
            print("Body:\n" + json.dumps(json.loads(body), indent=4, ensure_ascii=False))
        except ValueError:
            print("Body:\n" + body)

    req = urllib.request.Request(url, data=data, method=method, headers=headers)
    t0 = time.time()
    status, raw, hdrs, err = None, "", {}, None
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            status, raw, hdrs = r.status, r.read().decode(), dict(r.headers.items())
    except urllib.error.HTTPError as e:  # 4xx/5xx tetap respons HTTP yang sah
        status, raw, hdrs = e.code, e.read().decode(), dict(e.headers.items())
    except (socket.timeout, TimeoutError):
        err = "timeout"
    except urllib.error.URLError as e:
        err = "timeout" if isinstance(e.reason, (socket.timeout, TimeoutError)) else f"koneksi gagal: {e.reason}"
    ms = int((time.time() - t0) * 1000)

    print("<<< RESPONSE")
    if err:
        print(f"KLIEN GAGAL: {err} ({ms} ms)\nTidak ada kode status HTTP yang diterima klien.")
        if expect == "refused":
            ok = err.startswith("koneksi gagal")
        else:
            ok = bool(expect_timeout) and err == "timeout"
    else:
        print(f"HTTP {status} ({ms} ms)")
        for h in ("Content-Type", "X-Request-Id", "Location", "Allow"):
            if h in hdrs:
                print(f"{h}: {hdrs[h]}")
        print("Set-Cookie:", hdrs.get("Set-Cookie", "(tidak ada -> stateless)"))
        try:
            print(json.dumps(json.loads(raw), indent=4, ensure_ascii=False))
        except ValueError:
            print(raw)
        ok = expect == status
    if expect is not None or expect_timeout:
        print(f"HASIL: {'PASS' if ok else 'FAIL'} (diharapkan {expect if expect is not None else 'timeout'})")
        stat["pass" if ok else "fail"] += 1
    return status, (json.loads(raw) if raw and not err else None)


JSON_H = {"Content-Type": "application/json"}
adm = {"X-API-Key": ADMIN, **JSON_H}
rd = {"X-API-Key": READER}
suffix = time.strftime("%H%M%S")

print(f"KLIEN PYTHON (urllib) - target {BASE}")
call("P01", "Health check", "GET", f"{BASE}{API}/health", expect=200)
call("P02", "Daftar kos (reader)", "GET", f"{BASE}{API}/kos?per_page=2", rd, expect=200)

kos = {"nama": f"Kos Uji Python {suffix}", "alamat": "Jl. Python No. 3", "kecamatan": "Tembalang",
       "tipe": "putra", "harga_per_bulan": 900000, "jumlah_kamar_tersedia": 2, "fasilitas": ["WiFi"]}
st, js = call("P03", "CREATE kos (admin)", "POST", f"{BASE}{API}/kos", adm, json.dumps(kos), expect=201)
kid = js["data"]["id"] if js else 0
call("P04", f"Baca kos id={kid}", "GET", f"{BASE}{API}/kos/{kid}", rd, expect=200)
call("P05", "POST tanpa API key -> 401", "POST", f"{BASE}{API}/kos", JSON_H, json.dumps(kos), expect=401)
call("P06", "GET id tidak ada -> 404", "GET", f"{BASE}{API}/kos/9999", rd, expect=404)
call("P07", "Content-Type salah -> 415", "POST", f"{BASE}{API}/kos", {"X-API-Key": ADMIN, "Content-Type": "text/plain"}, json.dumps(kos), expect=415)
call("P08", "JSON rusak -> 400", "POST", f"{BASE}{API}/kos", adm, '{"nama": ', expect=400)
call("P09", "DELETE kos (admin)", "DELETE", f"{BASE}{API}/kos/{kid}", adm, expect=200)
call("P10", "Timeout: respons 5 dtk, batas klien 2 dtk", "GET", f"{BASE}{API}/kos/1",
     {"X-API-Key": READER, "X-Simulate-Delay": "5"}, timeout=2, expect_timeout=True)
call("P11", "Port tujuan mati -> koneksi ditolak", "GET", f"{DEAD}{API}/health", timeout=3, expect="refused")

print("=" * 78)
print(f"RINGKASAN: PASS={stat['pass']}  FAIL={stat['fail']}")
sys.exit(0 if stat["fail"] == 0 else 1)

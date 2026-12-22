# KosSemarang.id REST API v1 — Projek Akhir Sistem Terdistribusi

API RESTful berbasis JSON (PHP Native + SQLite) untuk domain listing & pemesanan kamar kos.
Domain data diadopsi dari proyek **KosSemarang.id** (mata kuliah lain; versi asli Flask/Streamlit), lalu
diimplementasikan ulang sebagai layanan API **stateless** tanpa HTML/`$_SESSION`.

- Identitas: Roy Yogi Saputra — NPM 23670085 — Informatika, Universitas PGRI Semarang
- Teknologi: PHP ≥ 8.1 (ekstensi `pdo_sqlite`, `curl`), SQLite 3, tanpa framework & tanpa Composer

## Struktur folder

```
public/index.php          front controller + router + urutan pemeriksaan (401/404/405/403/415/400)
src/                      Config, Db, Http, Auth, Audit, Validator, Idempotency, *Controller
database/schema.sql       skema (kos, pemesanan, audit_log, idempotency_keys)
database/seed.sql         data awal (8 kos)
database/init_db.php      membuat/mereset database dari schema + seed
database/dump.php         menampilkan isi tabel (bukti persistensi / audit_log)
clients/client_php.php    klien uji PHP cURL (mode functional | failure | dberror)
clients/client_python.py  klien uji Python (pustaka standar, lintas bahasa)
postman/                  koleksi (26 request + tes otomatis) & environment Postman
laporan/                  laporan analisis (PDF)
bukti/                    log uji + screenshot
.env.example              contoh konfigurasi (salin ke .env)
run_server.sh             menjalankan server pengembangan
```

## Menjalankan (macOS / Linux / WSL)

```bash
# 1. Masuk ke folder proyek (hasil ekstrak zip)
cd ProjekAkhir_Sister_PHP_RoyYogiSaputra_23670085

# 2. Siapkan konfigurasi rahasia (key demo; JANGAN dipakai di produksi)
cp .env.example .env

# 3. Buat database (schema + seed)
php database/init_db.php

# 4. Jalankan server (biarkan terminal ini terbuka)
./run_server.sh            # = PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 -t public public/index.php

# 5. Di terminal BARU, jalankan klien uji
php clients/client_php.php --mode=functional     # 25 skenario HTTP
php clients/client_php.php --mode=failure        # simulasi gangguan, timeout, retry, rollback
python3 clients/client_python.py                 # klien lintas bahasa

# 6. Lihat isi database & audit_log
php database/dump.php
php database/dump.php audit_log 10
```

Uji error database (server kedua dengan DB rusak, port 8002):

```bash
DB_PATH=/tidak/ada/kos.db ./run_server.sh 8002          # terminal A
php clients/client_php.php --mode=dberror --base=http://127.0.0.1:8002   # terminal B
```

Windows tanpa WSL: `php -S 127.0.0.1:8000 -t public public/index.php` (opsi `PHP_CLI_SERVER_WORKERS` tidak
didukung di Windows, sehingga simulasi timeout memblokir request lain; disarankan memakai WSL).

## Autentikasi

Header `X-API-Key` pada semua endpoint kecuali `/api/v1/health`.

| Peran  | Nilai demo (`.env.example`) | Hak akses                              |
|--------|-----------------------------|----------------------------------------|
| admin  | `demo-admin-key-2026`       | GET, POST, PUT, PATCH, DELETE, audit-log |
| reader | `demo-reader-key-2026`      | hanya GET data (bukan audit-log)       |

## Endpoint

| Method | URI                          | Hak    | Sukses | Keterangan |
|--------|------------------------------|--------|--------|------------|
| GET    | `/api/v1/health`             | publik | 200 (503 bila DB mati) | health check |
| GET    | `/api/v1/kos`                | any    | 200 | filter: `kecamatan`, `tipe`, `status`, `harga_max`, `q`, `page`, `per_page` |
| POST   | `/api/v1/kos`                | admin  | 201 + `Location` | buat kos |
| GET    | `/api/v1/kos/{id}`           | any    | 200 | detail |
| PUT    | `/api/v1/kos/{id}`           | admin  | 200 | ganti penuh (semua field wajib) |
| PATCH  | `/api/v1/kos/{id}`           | admin  | 200 | ubah sebagian |
| DELETE | `/api/v1/kos/{id}`           | admin  | 200 (409 bila punya pemesanan) | hapus |
| GET    | `/api/v1/pemesanan`          | any    | 200 | filter `kos_id` |
| POST   | `/api/v1/pemesanan`          | admin  | 201 (409 bila kamar penuh) | kurangi `jumlah_kamar_tersedia`; mendukung `Idempotency-Key` |
| GET    | `/api/v1/pemesanan/{id}`     | any    | 200 | detail |
| DELETE | `/api/v1/pemesanan/{id}`     | admin  | 200 | batalkan, kamar dikembalikan |
| GET    | `/api/v1/audit-log`          | admin  | 200 | filter `limit`, `action`, `result`, `resource` |

Format sukses: `{"status":"success","data":...,"meta":...}`.
Format error: `{"status":"error","error":{"code","message","request_id","details":[{"field","message"}]}}`.

| Status | Arti |
|--------|------|
| 200/201 | sukses / dibuat (`Location`) |
| 400 | JSON rusak atau validasi gagal (`INVALID_JSON`, `VALIDATION_ERROR`) |
| 401 | API key tidak ada / salah |
| 403 | key valid tetapi tidak berhak (peran reader menulis) |
| 404 | endpoint atau resource tidak ditemukan |
| 405 | method tidak didukung (header `Allow`) |
| 409 | konflik: duplikat, kamar penuh, kos masih punya pemesanan, Idempotency-Key dipakai ulang beda payload |
| 413 / 415 | body > 64 KB / Content-Type bukan `application/json` |
| 500 / 503 | kesalahan internal (pesan generik + `request_id`) / database tidak tersedia |

## Fitur uji gangguan (hanya pengujian)

Bila `ENABLE_FAULT_INJECTION=1`: header `X-Simulate-Delay: N` (detik, maks. 10) menunda respons **setelah commit**;
`X-Simulate-Error: 1` memicu kegagalan internal **sebelum commit** (membuktikan rollback).
**Wajib `ENABLE_FAULT_INJECTION=0` di produksi.**

## Catatan keamanan

- `.env` tidak boleh di-commit/dikirim; hanya `.env.example` berisi key demo.
- `php -S` hanya untuk pengembangan; produksi memakai Nginx/Apache + PHP-FPM di belakang HTTPS (lihat laporan).

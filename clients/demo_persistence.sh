#!/usr/bin/env bash
# Bukti persistensi: tulis data -> hentikan server -> jalankan ulang -> data harus tetap utuh.
# Pemakaian (dari folder proyek):  bash clients/demo_persistence.sh | tee bukti/log/03_persistensi.log
cd "$(dirname "$0")/.." || exit 1
set -u
ADMIN="X-API-Key: ${API_KEY_ADMIN:-demo-admin-key-2026}"
READER="X-API-Key: ${API_KEY_READER:-demo-reader-key-2026}"
BASE=http://127.0.0.1:8000

start_server() { (nohup ./run_server.sh 8000 > /tmp/kos_server_8000.log 2>&1 &); sleep 2; }
stop_server()  { pkill -f "php -S 127.0.0.1:8000" 2>/dev/null; sleep 1; }

stop_server; start_server
echo "### LANGKAH 1: CREATE kos baru (POST)"
curl -s -i -X POST $BASE/api/v1/kos -H "$ADMIN" -H 'Content-Type: application/json' \
  -d '{"nama":"Kos Bukti Persistensi","alamat":"Jl. Persisten No. 1","kecamatan":"Tembalang","tipe":"putri","harga_per_bulan":875000,"jumlah_kamar_tersedia":3,"fasilitas":["WiFi"]}' \
  | grep -E '^HTTP|"id"|"nama"|"harga_per_bulan"'
ID=$(curl -s -H "$READER" "$BASE/api/v1/kos?q=Persistensi" | sed -n 's/.*"id": \([0-9]*\),.*/\1/p' | head -1)
echo
echo "### LANGKAH 2: UPDATE (PATCH) harga kos id=$ID menjadi 925000"
curl -s -o /dev/null -w "PATCH /api/v1/kos/$ID -> HTTP %{http_code}\n" -X PATCH $BASE/api/v1/kos/$ID -H "$ADMIN" -H 'Content-Type: application/json' -d '{"harga_per_bulan":925000}'
echo
echo "### LANGKAH 3: Isi tabel SEBELUM server dihentikan"
php database/dump.php kos 3; echo; php database/dump.php audit_log 4
echo
echo "### LANGKAH 4: HENTIKAN server API"
stop_server
curl -s -o /dev/null -w "Saat server mati -> curl exit code=%{exitcode}, HTTP=%{http_code} (koneksi ditolak)\n" $BASE/api/v1/health
echo
echo "### LANGKAH 5: JALANKAN ULANG server API"
start_server
curl -s -o /dev/null -w "Server hidup lagi -> HTTP %{http_code}\n" $BASE/api/v1/health
echo
echo "### LANGKAH 6: GET kos id=$ID setelah restart"
curl -s -i -H "$READER" $BASE/api/v1/kos/$ID | grep -E '^HTTP|"id"|"nama"|"harga_per_bulan"|"jumlah_kamar_tersedia"'
echo
echo "### LANGKAH 7: Isi tabel SESUDAH restart (harus identik dengan langkah 3)"
php database/dump.php kos 3; echo; php database/dump.php audit_log 4

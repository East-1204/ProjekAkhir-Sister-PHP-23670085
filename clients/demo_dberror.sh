#!/usr/bin/env bash
# Simulasi error database: server kedua (port 8002) dijalankan dengan DB_PATH yang tidak ada.
# Pemakaian (dari folder proyek):  bash clients/demo_dberror.sh | tee bukti/log/05_dberror.log
cd "$(dirname "$0")/.." || exit 1
LOG=$(mktemp)
echo "### Menjalankan server rusak di port 8002 (DB_PATH=/tidak/ada/kos.db)"
(DB_PATH=/tidak/ada/kos.db nohup ./run_server.sh 8002 > "$LOG" 2>&1 &); sleep 2
echo
echo "### SISI KLIEN: respons yang diterima klien"
php clients/client_php.php --mode=dberror --base=http://127.0.0.1:8002
echo
echo "### SISI SERVER: log kesalahan di server (detail teknis hanya ada di sini)"
grep -E "INTERNAL ERROR|health:|audit_log gagal" "$LOG" | sed 's/^\[[^]]*\] //'
pkill -f "php -S 127.0.0.1:8002" 2>/dev/null
rm -f "$LOG"

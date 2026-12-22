#!/usr/bin/env bash
# Menjalankan API di http://127.0.0.1:8000 (server bawaan PHP, hanya untuk pengembangan/uji).
# PHP_CLI_SERVER_WORKERS=4 agar request lambat (simulasi timeout) tidak memblokir request lain.
# Pemakaian:  ./run_server.sh            (port 8000)
#             ./run_server.sh 8002       (port lain)
cd "$(dirname "$0")" || exit 1
PORT="${1:-8000}"
echo "Menjalankan KosSemarang API di http://127.0.0.1:${PORT}  (Ctrl+C untuk berhenti)"
PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:${PORT}" -t public public/index.php

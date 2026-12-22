#!/usr/bin/env bash
# Pemasangan di server: membuat .env (hanya kalau belum ada), build, start, lalu cek.
# Aman dijalankan ulang, termasuk setelah koneksi SSH terputus.
set -euo pipefail
cd "$(dirname "$0")/.."

# sudo hanya bila user ini belum ada di grup docker.
DOCKER="docker"
docker info >/dev/null 2>&1 || DOCKER="sudo docker"

atur() { # atur KUNCI NILAI -> ganti baris KUNCI= di .env.baru
  K=$1 V=$2 awk 'index($0, ENVIRON["K"] "=") == 1 { print ENVIRON["K"] "=" ENVIRON["V"]; next } { print }' \
    .env.baru > .env.baru.tmp
  mv .env.baru.tmp .env.baru
}

baca_firebase() { # membaca JSON yang ditempel sampai baris yang berakhir dengan }
  local baris; JSON=""
  while IFS= read -r baris; do
    baris="${baris%"${baris##*[![:space:]]}"}"
    JSON+="$baris"$'\n'
    [[ $baris == *"}" ]] && break
  done
}

if [ ! -f .env ]; then
  umask 077
  cp .env.example .env.baru
  atur APP_KEY "base64:$(openssl rand -base64 32)"
  atur JWT_SECRET "$(openssl rand -hex 32)"
  atur SEED_PASSWORD "$(openssl rand -hex 12)"

  PROJECT=""
  while [ -z "$PROJECT" ]; do
    echo
    echo "1/2  Tempel SELURUH isi file JSON service account Firebase, lalu tekan Enter."
    echo "     (Isinya tidak ditampilkan di layar.)"
    [ -t 0 ] && stty -echo
    trap '[ -t 0 ] && stty echo' EXIT
    baca_firebase
    # Buang sisa Enter dari tempelan supaya tidak menjawab pertanyaan berikutnya.
    if [ -t 0 ]; then while read -r -t 0.5 _; do :; done; stty echo; fi
    [ -n "$JSON" ] || { echo "Dibatalkan."; exit 1; }
    PROJECT=$(python3 -c '
import json, sys
try:
    d = json.load(sys.stdin)
    if d["client_email"] and d["private_key"]: print(d["project_id"])
except Exception: pass' <<< "$JSON")
    [ -n "$PROJECT" ] || echo "     Itu bukan JSON service account yang lengkap. Coba lagi."
  done
  atur FIREBASE_PROJECT_ID "$PROJECT"
  atur FIREBASE_CREDENTIALS "$(printf '%s' "$JSON" | base64 | tr -d '\n')"
  echo "     OK, project Firebase: $PROJECT"

  echo
  read -rsp "2/2  Server Key Midtrans sandbox (Enter untuk melewati): " MIDTRANS || true
  echo
  atur MIDTRANS_SERVER_KEY "${MIDTRANS:-}"

  mv .env.baru .env
  echo "File .env dibuat."
fi

echo
echo "Build dan menjalankan container (beberapa menit saat pertama kali)..."
if ! $DOCKER compose up -d --build --wait; then
  $DOCKER compose ps -a || true
  $DOCKER compose logs --tail 30 || true
  echo "=== GAGAL MENJALANKAN CONTAINER ==="
  exit 1
fi

PORT=$(sed -n 's/^CUSTOMER_PORT=//p' .env)
KESEHATAN=$(curl -s -m 30 "http://127.0.0.1:${PORT:-8080}/api/v1/health" || true)
$DOCKER compose ps
echo "$KESEHATAN"
if grep -q '"firestore":"ok"' <<< "$KESEHATAN"; then
  echo "=== HONEYCAKE BERJALAN ==="
else
  echo "Container berjalan, tetapi Firestore belum terhubung. Penyebabnya:"
  $DOCKER compose exec -T -e HOME=/tmp api php artisan tinker --execute='
    try {
        app(App\Support\Firestore\FirestoreClient::class)->runQuery(App\Support\Firestore\Query::from("categories")->limit(1));
        echo "sekarang sudah terhubung";
    } catch (Throwable $e) { echo $e->getMessage(); }' || true
  echo
  echo "=== FIRESTORE BELUM TERHUBUNG ==="
  exit 1
fi

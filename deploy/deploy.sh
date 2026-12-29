#!/usr/bin/env bash
# Deploy ulang setelah ada perubahan kode yang sudah di-push ke GitHub.
# Backend dan frontend adalah DUA repositori Git yang diletakkan bersebelahan:
#   /var/www/tiket-event/backend
#   /var/www/tiket-event/frontend
# Jalankan di VPS sebagai user deploy:
#   bash /var/www/tiket-event/backend/deploy/deploy.sh
set -euo pipefail                 # berhenti di perintah pertama yang gagal

cd "$(dirname "$0")/../.."        # pindah ke folder proyek (induk backend/ dan frontend/)

echo "==> 1/4 Ambil kode terbaru kedua repositori dari GitHub"
# Periksa keduanya dulu. Jika salah satu bermasalah, tidak ada kode yang berubah.
for repo in backend frontend; do
    if [ ! -e "$repo/.git" ]; then
        echo "GAGAL: $PWD/$repo bukan repositori Git." >&2
        exit 1
    fi
    git -C "$repo" fetch
    if ! git -C "$repo" diff --quiet HEAD || ! git -C "$repo" merge-base --is-ancestor HEAD '@{upstream}'; then
        echo "GAGAL: ada kode yang diubah langsung di server. Cek: git -C $PWD/$repo status" >&2
        exit 1
    fi
done
for repo in backend frontend; do
    git -C "$repo" merge --ff-only '@{upstream}'
done

echo "==> 2/4 Backend: dependency, migration, cache"
cd backend
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize              # cache config, route, event, dan view

echo "==> 3/4 Frontend: build ulang"
cd ../frontend
npm ci
npm run build

echo "==> 4/4 Restart queue worker agar memakai kode baru"
cd ../backend
php artisan queue:restart

echo "Selesai! Aplikasi sudah memakai kode terbaru."

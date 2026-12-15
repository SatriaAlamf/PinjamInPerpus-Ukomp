#!/usr/bin/env bash
# Pulihkan proyek ke checkpoint "pre-komunitas-20261129".
#
# Pemakaian:
#   bash docs/backup/restore-pre-komunitas.sh --dry-run          # lihat rencana saja
#   bash docs/backup/restore-pre-komunitas.sh --db               # pulihkan database saja
#   bash docs/backup/restore-pre-komunitas.sh --code             # pulihkan kode (git) saja
#   bash docs/backup/restore-pre-komunitas.sh --all              # kode + database
#
# Opsi tambahan: --yes (tanpa konfirmasi), --tag <nama-tag> (default di bawah)
set -euo pipefail

TAG="${TAG:-checkpoint-pre-komunitas-20261129}"
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
app_root="$(cd "$here/../.." && pwd)"          # .../pinjamin-perpus-app(1)
repo_root="$(cd "$app_root/.." && pwd)"        # .../projekUkom-PinjamInPerpus
backend="$app_root/backend-laravel"
dump="$backend/storage/backups/pinjaminperpus-pre-komunitas-20261129-104517.sql"

DO_DB=0; DO_CODE=0; DRY=0; YES=0
for arg in "$@"; do
  case "$arg" in
    --db) DO_DB=1 ;;
    --code) DO_CODE=1 ;;
    --all) DO_DB=1; DO_CODE=1 ;;
    --dry-run) DRY=1 ;;
    --yes) YES=1 ;;
    --tag) shift ;;
    *) echo "Argumen tidak dikenal: $arg"; exit 2 ;;
  esac
done
[ "${TAG_OVERRIDE:-}" != "" ] && TAG="$TAG_OVERRIDE"

if [ "$DO_DB" -eq 0 ] && [ "$DO_CODE" -eq 0 ]; then
  echo "Pilih minimal satu: --db, --code, atau --all"
  exit 2
fi

echo "Checkpoint : $TAG"
echo "Repo       : $repo_root"
echo "Dump SQL   : $dump"
echo

if [ "$DO_CODE" -eq 1 ]; then
  echo "[kode] target commit: $(git -C "$repo_root" rev-parse --short "${TAG}^{commit}")"
  echo "[kode] perubahan belum di-commit akan DISIMPAN sebagai stash"
fi
if [ "$DO_DB" -eq 1 ]; then
  [ -f "$dump" ] || { echo "Dump tidak ditemukan: $dump"; exit 1; }
  echo "[db] ukuran dump: $(wc -c < "$dump") bytes"
  echo "[db] database tujuan dibaca dari backend-laravel/.env"
fi

if [ "$DRY" -eq 1 ]; then
  echo
  echo "(dry-run) tidak ada yang diubah."
  exit 0
fi

if [ "$YES" -eq 0 ]; then
  printf 'Lanjutkan? ketik YA: '
  read -r answer
  [ "$answer" = "YA" ] || { echo "Dibatalkan."; exit 1; }
fi

if [ "$DO_CODE" -eq 1 ]; then
  echo
  echo "→ Menyimpan pekerjaan saat ini ke stash..."
  git -C "$repo_root" stash push -u -m "wip sebelum rollback komunitas $(date +%Y%m%d-%H%M%S)" >/dev/null 2>&1 || true
  echo "→ Checkout $TAG (detached, tanpa menghapus branch)..."
  git -C "$repo_root" checkout --detach "$TAG"
  echo "   HEAD sekarang: $(git -C "$repo_root" log -1 --oneline)"
fi

if [ "$DO_DB" -eq 1 ]; then
  echo
  echo "→ Membaca kredensial dari .env (tidak ditampilkan)..."
  # shellcheck disable=SC1090
  set -a
  eval "$(grep -E '^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=' "$backend/.env" | sed 's/^/export /' | sed 's/="\(.*\)"/'"'"'\1'"'"'/')"
  set +a
  cfg="$(mktemp)"; trap 'rm -f "$cfg"' EXIT
  chmod 600 "$cfg"
  printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword=%s\n' \
    "$DB_HOST" "$DB_PORT" "$DB_USERNAME" "$DB_PASSWORD" > "$cfg"

  echo "→ (opsional) menyimpan kondisi sekarang: storage/backups/sebelum-rollback-komunitas.sql"
  mysqldump --defaults-extra-file="$cfg" --single-transaction --quick \
    --default-character-set=utf8mb4 "$DB_DATABASE" \
    > "$backend/storage/backups/sebelum-rollback-komunitas.sql" 2>/dev/null || \
    echo "   (dilewati: dump kondisi sekarang gagal)"

  echo "→ Restore dump checkpoint ke database $DB_DATABASE ..."
  mysql --defaults-extra-file="$cfg" "$DB_DATABASE" < "$dump"

  echo "→ Verifikasi:"
  mysql --defaults-extra-file="$cfg" -N -e "
    SELECT CONCAT('   tabel=', COUNT(*)) FROM information_schema.tables
      WHERE table_schema='$DB_DATABASE';
    SELECT CONCAT('   books=', (SELECT COUNT(*) FROM \`$DB_DATABASE\`.books),
                  ' copies=', (SELECT COUNT(*) FROM \`$DB_DATABASE\`.book_copies),
                  ' members=', (SELECT COUNT(*) FROM \`$DB_DATABASE\`.members),
                  ' permissions=', (SELECT COUNT(*) FROM \`$DB_DATABASE\`.permissions));"

  echo "→ Membersihkan cache Laravel..."
  (cd "$backend" && php artisan optimize:clear >/dev/null 2>&1) || echo "   (lewati: artisan tidak tersedia)"
fi

echo
echo "Selesai. Harapan: 48 tabel, 15 books, 67 copies, 2 members, 80 permissions."
echo "Uji cepat: npm run check di web-staff-vite; buka /circulation dan coba 3 opsi scan."
echo "Kembali ke pekerjaan komunitas: git stash list && git stash pop"

#!/usr/bin/env bash
# ==============================================================================
# Backup Otomatis Harian Database MonitorBos (SQLite WAL & MariaDB)
# Retensi: 14 hari terakhir di /var/backups/monitorbos
#
# Jalankan sekali untuk tes + pasang jadwal cron otomatis jam 02:00 setiap hari:
#   bash /var/www/web-monitoring/scripts/backup-db-proxmox.sh --install-cron
# ==============================================================================
set -euo pipefail

APP_DIR="/var/www/web-monitoring"
BACKUP_DIR="/var/backups/monitorbos"
RETENTION_DAYS=14
STAMP="$(date +%Y%m%d_%H%M%S)"

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

if [ "${1:-}" = "--install-cron" ]; then
  CRON_FILE="/etc/cron.d/monitorbos-db-backup"
  cat >"${CRON_FILE}" <<'EOF'
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
0 2 * * * root /bin/bash /var/www/web-monitoring/scripts/backup-db-proxmox.sh >> /var/log/monitorbos-backup.log 2>&1
EOF
  chmod 644 "${CRON_FILE}"
  echo "[OK] Cron backup harian jam 02:00 WIB terpasang di ${CRON_FILE}"
fi

DB_CONN="$(grep -E '^DB_CONNECTION=' "${APP_DIR}/.env" | cut -d= -f2- | tr -d '"\r' || echo sqlite)"
DB_CONN="${DB_CONN:-sqlite}"

if [ "${DB_CONN}" = "sqlite" ]; then
  SQLITE_FILE="${APP_DIR}/database/database.sqlite"
  TMP_COPY="${BACKUP_DIR}/monitorbos_sqlite_${STAMP}.sqlite"
  OUT_FILE="${TMP_COPY}.gz"

  php -r '
    $src = $argv[1];
    $dst = $argv[2];
    $pdo = new PDO("sqlite:" . $src);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("PRAGMA busy_timeout = 10000;");
    $pdo->exec("VACUUM INTO " . $pdo->quote($dst));
  ' "${SQLITE_FILE}" "${TMP_COPY}"

  gzip -9 "${TMP_COPY}"
  echo "[OK] Backup SQLite tersimpan: ${OUT_FILE} ($(du -h "${OUT_FILE}" | cut -f1))"
elif [ "${DB_CONN}" = "mariadb" ] || [ "${DB_CONN}" = "mysql" ]; then
  DB_HOST="$(grep -E '^DB_HOST=' "${APP_DIR}/.env" | cut -d= -f2- | tr -d '"\r' || echo 127.0.0.1)"
  DB_PORT="$(grep -E '^DB_PORT=' "${APP_DIR}/.env" | cut -d= -f2- | tr -d '"\r' || echo 3306)"
  DB_NAME="$(grep -E '^DB_DATABASE=' "${APP_DIR}/.env" | cut -d= -f2- | tr -d '"\r')"
  DB_USER="$(grep -E '^DB_USERNAME=' "${APP_DIR}/.env" | cut -d= -f2- | tr -d '"\r')"
  DB_PASS="$(grep -E '^DB_PASSWORD=' "${APP_DIR}/.env" | cut -d= -f2- | tr -d '"\r')"
  OUT_FILE="${BACKUP_DIR}/monitorbos_${DB_CONN}_${STAMP}.sql.gz"

  MYSQL_PWD="${DB_PASS}" mysqldump --single-transaction --quick -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USER}" "${DB_NAME}" | gzip -9 > "${OUT_FILE}"
  echo "[OK] Backup ${DB_CONN} tersimpan: ${OUT_FILE} ($(du -h "${OUT_FILE}" | cut -f1))"
else
  echo "[SKIP] DB_CONNECTION=${DB_CONN} tidak dikenali."
  exit 1
fi

find "${BACKUP_DIR}" -type f -name 'monitorbos_*' -mtime +"${RETENTION_DAYS}" -delete
echo "[OK] Pembersihan backup > ${RETENTION_DAYS} hari selesai."

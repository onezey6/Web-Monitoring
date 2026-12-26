#!/usr/bin/env bash
# ==============================================================================
# Migrasi Zero-Data-Loss SQLite -> MariaDB di Proxmox Container 112 (monitorbos)
# Jalankan di Console Proxmox kapan pun ingin pindah ke MariaDB:
#   bash /var/www/web-monitoring/scripts/migrate-sqlite-to-mariadb-proxmox.sh
# ==============================================================================
set -euo pipefail

APP_DIR="/var/www/web-monitoring"
DB_NAME="monitorbos"
DB_USER="monitorbos"
DB_PASS="$(openssl rand -hex 16)"

echo "[1/5] Backup aman SQLite terlebih dahulu..."
bash "${APP_DIR}/scripts/backup-db-proxmox.sh"

echo "[2/5] Memasang MariaDB Server & ekstensi php-mysql..."
DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a apt update
DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a apt install -y mariadb-server php-mysql
systemctl enable --now mariadb

echo "[3/5] Membuat database '${DB_NAME}' & user '${DB_USER}'..."
mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "[4/5] Menyiapkan skema & menyalin seluruh data dari SQLite ke MariaDB..."
cd "${APP_DIR}"
cp .env ".env.before-mariadb.$(date +%Y%m%d_%H%M%S)"
sed -i '/^DB_CONNECTION=/d; /^DB_HOST=/d; /^DB_PORT=/d; /^DB_DATABASE=/d; /^DB_USERNAME=/d; /^DB_PASSWORD=/d' .env
cat >> .env <<EOF
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=${DB_NAME}
DB_USERNAME=${DB_USER}
DB_PASSWORD=${DB_PASS}
EOF

php artisan config:clear
php artisan migrate --force
php artisan db:migrate-sqlite-to-mariadb --source="${APP_DIR}/database/database.sqlite"

echo "[5/5] Membersihkan cache & memastikan backup harian tetap aktif..."
php artisan config:clear && php artisan cache:clear && php artisan view:clear
bash "${APP_DIR}/scripts/backup-db-proxmox.sh" --install-cron

echo "========================================================================"
echo "  SELESAI! MonitorBos sekarang berjalan penuh di MariaDB (100% data utuh)"
echo "========================================================================"

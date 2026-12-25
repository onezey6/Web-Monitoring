#!/usr/bin/env bash
# ==============================================================================
# Installer Otomatis MediaMTX + Sinkronisasi Portal Live Drone di Proxmox
# Container: 112 (monitorbos) — IP: 100.11.3.55
# Jalankan di Console Proxmox:
#   bash /var/www/web-monitoring/scripts/install-mediamtx-proxmox.sh
# ==============================================================================
set -euo pipefail

MEDIAMTX_VERSION="v1.11.3"
INSTALL_DIR="/opt/mediamtx"
APP_DIR="/var/www/web-monitoring"

echo "[1/6] Sinkronisasi repo terbaru & jalankan migrasi + seeder Drone..."
if [ -x /usr/local/bin/web-monitoring-sync.sh ]; then
  /usr/local/bin/web-monitoring-sync.sh || true
fi
cd "${APP_DIR}"
php artisan migrate --force
php artisan db:seed --class=DroneSeeder --force
php artisan view:clear
php artisan config:clear

echo "[2/6] Membuat direktori ${INSTALL_DIR}..."
mkdir -p "${INSTALL_DIR}"
cd "${INSTALL_DIR}"

ARCH="$(uname -m)"
case "${ARCH}" in
  x86_64)  PKG_ARCH="linux_amd64" ;;
  aarch64) PKG_ARCH="linux_arm64v8" ;;
  *) echo "Arsitektur ${ARCH} tidak didukung otomatis."; exit 1 ;;
esac

echo "[3/6] Mengunduh MediaMTX ${MEDIAMTX_VERSION} (${PKG_ARCH})..."
TAR_NAME="mediamtx_${MEDIAMTX_VERSION}_${PKG_ARCH}.tar.gz"
curl -fL "https://github.com/bluenviron/mediamtx/releases/download/${MEDIAMTX_VERSION}/${TAR_NAME}" -o "${TAR_NAME}"
tar -xzf "${TAR_NAME}" mediamtx
chmod +x "${INSTALL_DIR}/mediamtx"
rm -f "${TAR_NAME}"

echo "[4/6] Menyalin konfigurasi mediamtx.yml..."
cp "${APP_DIR}/mediamtx.yml" "${INSTALL_DIR}/mediamtx.yml"

echo "[5/6] Memasang systemd service mediamtx..."
cat >/etc/systemd/system/mediamtx.service <<EOF
[Unit]
Description=MediaMTX Live Drone RTMP/HLS/WebRTC Server
After=network.target

[Service]
Type=simple
WorkingDirectory=${INSTALL_DIR}
ExecStart=${INSTALL_DIR}/mediamtx ${INSTALL_DIR}/mediamtx.yml
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable --now mediamtx
systemctl restart mediamtx

echo "[6/6] Membuka port firewall (jika UFW aktif)..."
if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then
  ufw allow 1935/tcp || true
  ufw allow 8888/tcp || true
  ufw allow 8889/tcp || true
  ufw allow 8189/udp || true
fi

SERVER_IP="$(hostname -I | awk '{print $1}')"
echo ""
echo "========================================================================"
echo "  SELESAI! SERVER LIVE DRONE (MEDIAMTX) AKTIF 24/7 DI PROXMOX"
echo "========================================================================"
systemctl is-active mediamtx
echo "  Portal Live Drone : http://${SERVER_IP}/drone"
echo ""
echo "  LINK RTMP UNTUK REMOTE DRONE (DJI Pilot -> Live Broadcast -> RTMP):"
echo "  - Drone 01 (DRN-001) : rtmp://${SERVER_IP}:1935/drone/drone01-alpha"
echo "  - Drone 02 (DRN-002) : rtmp://${SERVER_IP}:1935/drone/drone02-bravo"
echo "  - Drone 03 (DRN-003) : rtmp://${SERVER_IP}:1935/drone/drone03-charlie"
echo "  - Drone 04 (DRN-004) : rtmp://${SERVER_IP}:1935/drone/drone04-delta"
echo "========================================================================"

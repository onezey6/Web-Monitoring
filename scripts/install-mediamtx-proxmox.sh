#!/usr/bin/env bash
# ==============================================================================
# Installer Otomatis MediaMTX di Server Proxmox / Ubuntu (100.11.3.55)
# Menjalankan MediaMTX sebagai systemd service agar link RTMP Drone selalu aktif 24/7
# Jalankan di container Proxmox: sudo bash /var/www/web-monitoring/scripts/install-mediamtx-proxmox.sh
# ==============================================================================
set -euo pipefail

MEDIAMTX_VERSION="v1.11.3"
INSTALL_DIR="/opt/mediamtx"
APP_DIR="/var/www/web-monitoring"

echo "[1/4] Membuat direktori ${INSTALL_DIR}..."
mkdir -p "${INSTALL_DIR}"
cd "${INSTALL_DIR}"

ARCH="$(uname -m)"
case "${ARCH}" in
  x86_64)  PKG_ARCH="linux_amd64" ;;
  aarch64) PKG_ARCH="linux_arm64v8" ;;
  *) echo "Arsitektur ${ARCH} tidak didukung otomatis."; exit 1 ;;
esac

echo "[2/4] Mengunduh MediaMTX ${MEDIAMTX_VERSION} (${PKG_ARCH})..."
TAR_NAME="mediamtx_${MEDIAMTX_VERSION}_${PKG_ARCH}.tar.gz"
curl -fL "https://github.com/bluenviron/mediamtx/releases/download/${MEDIAMTX_VERSION}/${TAR_NAME}" -o "${TAR_NAME}"
tar -xzf "${TAR_NAME}" mediamtx
chmod +x "${INSTALL_DIR}/mediamtx"
rm -f "${TAR_NAME}"

echo "[3/4] Menyalin konfigurasi mediamtx.yml..."
cp "${APP_DIR}/mediamtx.yml" "${INSTALL_DIR}/mediamtx.yml"

echo "[4/4] Memasang systemd service mediamtx..."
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
systemctl status mediamtx --no-pager

echo ""
echo "SELESAI! MediaMTX aktif di:"
echo "  RTMP Ingest (DJI Pilot) : rtmp://$(hostname -I | awk '{print $1}'):1935/drone/<stream_key>"
echo "  HLS Playback            : http://$(hostname -I | awk '{print $1}'):8888/drone/<stream_key>/index.m3u8"
echo "  WebRTC Low-Latency      : http://$(hostname -I | awk '{print $1}'):8889/drone/<stream_key>/"

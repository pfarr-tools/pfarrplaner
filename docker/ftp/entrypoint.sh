#!/bin/sh
# Erzeugt den FTP-Benutzer aus der Umgebung und startet vsftpd.
set -eu

: "${FTP_USER:?FTP_USER muss gesetzt sein}"
: "${FTP_PASS:?FTP_PASS muss gesetzt sein}"
: "${PASV_ADDRESS:?PASV_ADDRESS muss gesetzt sein}"
: "${PASV_MIN_PORT:?PASV_MIN_PORT muss gesetzt sein}"
: "${PASV_MAX_PORT:?PASV_MAX_PORT muss gesetzt sein}"

home_dir="/home/vsftpd/${FTP_USER}"

addgroup -g 1000 ftp 2>/dev/null || true
if ! id "${FTP_USER}" >/dev/null 2>&1; then
  adduser -D -u 1000 -G ftp -h "${home_dir}" -s /sbin/nologin "${FTP_USER}"
fi
mkdir -p "${home_dir}"
printf '%s:%s\n' "${FTP_USER}" "${FTP_PASS}" | chpasswd
chown -R "${FTP_USER}:ftp" "${home_dir}"
chmod -R a+rwX "${home_dir}"

cat >/etc/vsftpd/vsftpd.conf <<EOF
listen=YES
anonymous_enable=NO
local_enable=YES
write_enable=YES
local_umask=002
chroot_local_user=YES
allow_writeable_chroot=YES
pasv_enable=YES
pasv_address=${PASV_ADDRESS}
pasv_min_port=${PASV_MIN_PORT}
pasv_max_port=${PASV_MAX_PORT}
seccomp_sandbox=NO
xferlog_enable=YES
connect_from_port_20=YES
EOF

exec vsftpd /etc/vsftpd/vsftpd.conf

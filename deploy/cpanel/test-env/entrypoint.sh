#!/usr/bin/env bash
# Starts the hosting services without a process supervisor, like a shared host's own init.
#   AUTHORIZED_KEY   public key allowed to SSH in as the account
#   DB_DATABASE / DB_USERNAME / DB_PASSWORD   database created for the account
set -euo pipefail

: "${DB_DATABASE:=remindwise}" "${DB_USERNAME:=remindwise}" "${DB_PASSWORD:=secret}"

if [[ ! -d /var/lib/mysql/mysql ]]; then
  mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null
fi
mysqld_safe --user=mysql >/dev/null 2>&1 &
for _ in $(seq 1 60); do mariadb-admin ping --silent 2>/dev/null && break; sleep 1; done
mariadb -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'localhost', '${DB_USERNAME}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

if [[ -n "${AUTHORIZED_KEY:-}" ]]; then
  echo "$AUTHORIZED_KEY" > "/home/$ACCOUNT/.ssh/authorized_keys"
  chown "$ACCOUNT:$ACCOUNT" "/home/$ACCOUNT/.ssh/authorized_keys"
  chmod 600 "/home/$ACCOUNT/.ssh/authorized_keys"
fi

ssh-keygen -A >/dev/null
/usr/sbin/sshd
php-fpm -D
exec apache2ctl -D FOREGROUND

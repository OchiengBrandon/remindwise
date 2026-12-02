#!/bin/bash
# Paste this into: claude.ai/code -> environment selector -> Add/Edit environment -> Setup script.
# Runs as root on Ubuntu 24.04, once per environment (then cached ~7 days). Keep it under ~5 minutes.
set -e
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq \
  php8.3-cli php8.3-mysql php8.3-pgsql php8.3-sqlite3 php8.3-intl php8.3-gd php8.3-bcmath \
  php8.3-zip php8.3-mbstring php8.3-xml php8.3-curl php8.3-redis php8.3-imagick php8.3-soap \
  mysql-server unzip >/dev/null
# Report what PHP actually has, so mismatches are visible in the setup log
php -v | head -1
php -m | tr '\n' ' '; echo
mysqld --version

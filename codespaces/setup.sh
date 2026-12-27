#!/usr/bin/env bash
# Runs once when the codespace is created: installs PHP + MariaDB and loads the demo database.
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
echo "==> Installing PHP and MariaDB (about 1-2 minutes)..."
sudo apt-get update -y -q
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -q php-cli php-mysql php-mbstring php-zip php-xml mariadb-server >/dev/null
bash "$ROOT/codespaces/start.sh" db-only
echo "==> Allowing root login with an empty password (same as Laragon)..."
sudo mysql -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD(''); FLUSH PRIVILEGES;"
echo "==> Importing database/bookinn.sql..."
mysql -uroot -h127.0.0.1 < "$ROOT/database/bookinn.sql"
mkdir -p "$ROOT/uploads/accommodations"
echo "==> Setup complete."

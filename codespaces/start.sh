#!/usr/bin/env bash
# Runs every time the codespace starts: starts MariaDB and the PHP web server on port 8080.
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
if ! mysqladmin ping -h127.0.0.1 --silent 2>/dev/null && ! sudo mysqladmin ping --silent >/dev/null 2>&1; then
  sudo service mariadb start >/dev/null 2>&1 || { sudo mkdir -p /run/mysqld; sudo chown mysql:mysql /run/mysqld; (sudo mysqld_safe >/dev/null 2>&1 &); }
  for i in $(seq 1 30); do sudo mysqladmin ping --silent >/dev/null 2>&1 && break; sleep 1; done
fi
echo "==> MariaDB is running."
[ "$1" = "db-only" ] && exit 0
pkill -f "php -S 0.0.0.0:8080" 2>/dev/null || true
cd "$ROOT"
setsid nohup php -S 0.0.0.0:8080 -t "$ROOT" "$ROOT/codespaces/router.php" > /tmp/bookinn-server.log 2>&1 < /dev/null &
sleep 1
echo "==> BookInn is running on port 8080. Open the PORTS tab and click the globe icon next to 'BookInn'."

#!/usr/bin/env bash
# Re-imports the demo database (mock dates are relative to today, so this refreshes them).
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
mysql -uroot -h127.0.0.1 < "$ROOT/database/bookinn.sql" && echo "==> Demo database reset."

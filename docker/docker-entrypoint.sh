#!/usr/bin/env bash
set -euo pipefail

UPLOAD_ROOT="${UPLOAD_DIR:-/mnt/papertrail-uploads}"

mkdir -p "${UPLOAD_ROOT}/covers" || true
chown -R www-data:www-data "${UPLOAD_ROOT}" 2>/dev/null || true
chmod 0770 "${UPLOAD_ROOT}" "${UPLOAD_ROOT}/covers" 2>/dev/null || true

php /usr/local/bin/db_bootstrap.php

exec "$@"

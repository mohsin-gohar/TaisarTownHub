#!/bin/sh
# G-15 — API container entrypoint.
#
# Responsibilities:
#   1. fail fast when required secrets are absent (no silent defaults)
#   2. cache config + routes
#   3. run migrations ONLY in the one-shot migrate service
#   4. hand over to the command Docker Compose passed in (CMD/command)
#
# Env:
#   APP_KEY           (required) - Laravel application key
#   DB_HOST           (required unless DB_CONNECTION=sqlite)
#   RUN_MIGRATIONS    'true' (default) | 'false'
#   MIGRATIONS_ONLY   'true' - run migrations then exit (one-shot migrate service)
#   STORAGE_LINK_OPTIONAL 'true' - allow a failed storage:link (default: fatal)
#   APP_PORT          (optional) - port for the non-production dev fallback

set -e

if [ -z "$APP_KEY" ]; then
  echo "[entrypoint] ERROR: APP_KEY is required (run 'php artisan key:generate' on the host and pass it as env)." >&2
  exit 1
fi

if [ -z "$DB_HOST" ] && [ "$DB_CONNECTION" != "sqlite" ]; then
  echo "[entrypoint] ERROR: DB_HOST is required for the configured DB_CONNECTION." >&2
  exit 1
fi

# Production web/worker/scheduler containers must never run migrations. Only
# the dedicated one-shot migrate service (MIGRATIONS_ONLY=true) may do so.
if [ "${APP_ENV:-production}" = "production" ] \
  && [ "${RUN_MIGRATIONS:-true}" = "true" ] \
  && [ "${MIGRATIONS_ONLY:-false}" != "true" ]; then
  echo "[entrypoint] ERROR: RUN_MIGRATIONS=true is only allowed with MIGRATIONS_ONLY=true in production." >&2
  exit 1
fi
if [ "${MIGRATIONS_ONLY:-false}" = "true" ] && [ "${RUN_MIGRATIONS:-true}" != "true" ]; then
  echo "[entrypoint] ERROR: MIGRATIONS_ONLY=true requires RUN_MIGRATIONS=true." >&2
  exit 1
fi

php artisan config:cache
php artisan route:cache

# Public disk symlink (maps / public media). The nginx gateway serves the
# shared volume directly at /storage/..., but the symlink keeps local and
# single-container deployments working too. A failure is fatal by default:
# silently broken public media is not an acceptable production state.
if ! php artisan storage:link --force; then
  if [ "${STORAGE_LINK_OPTIONAL:-false}" = "true" ]; then
    echo "[entrypoint] WARN: storage:link failed; STORAGE_LINK_OPTIONAL=true, continuing." >&2
  else
    echo "[entrypoint] ERROR: storage:link failed; public media would be broken. Set STORAGE_LINK_OPTIONAL=true only if nginx serves the shared volume directly." >&2
    exit 1
  fi
fi

# Migrations run ONCE in the compose `migrate` service.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force --no-interaction
fi

if [ "${MIGRATIONS_ONLY:-false}" = "true" ]; then
  echo "[entrypoint] migrations complete; exiting (MIGRATIONS_ONLY=true)."
  exit 0
fi

# Respect the command supplied by docker-compose (`command:`) / the image CMD.
if [ "$#" -gt 0 ]; then
  exec "$@"
fi

if [ "${APP_ENV:-production}" = "production" ]; then
  echo "[entrypoint] ERROR: no runtime command supplied; refusing to start 'php artisan serve' in production." >&2
  exit 1
fi

exec php artisan serve --host=0.0.0.0 --port="${APP_PORT:-8080}"

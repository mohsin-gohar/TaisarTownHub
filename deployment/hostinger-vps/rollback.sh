#!/usr/bin/env bash
set -euo pipefail

# Rollback application code/images to a previously deployed pinned SHA.
# WARNING: Database migrations are not automatically rolled back. If the newer
# release applied irreversible migrations, code rollback alone may be unsafe.
# Restore from backup only with explicit owner approval and tested procedure.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

PIN_SHA=""
if [[ "${1:-}" == "--pin" ]]; then
  PIN_SHA="${2:-}"
fi

if [ -z "$PIN_SHA" ] && [ -f .deploy/last_release.txt ]; then
  echo "[ROLLBACK] Current release metadata:" >&2
  cat .deploy/last_release.txt >&2
fi

[ -n "$PIN_SHA" ] || { echo "Usage: $0 --pin <previous-git-sha>" >&2; exit 1; }

echo "[ROLLBACK] Rolling back to $PIN_SHA"
echo "[ROLLBACK] Ensure DB schema is compatible before proceeding." >&2
bash deployment/hostinger-vps/deploy.sh --pin "$PIN_SHA"
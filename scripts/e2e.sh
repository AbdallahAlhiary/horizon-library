#!/usr/bin/env bash
# Browser tests. Each browser gets freshly seeded demo data, because the
# tests lend, return and settle fines for real.
#
#   scripts/e2e.sh                 all three browsers
#   scripts/e2e.sh chromium        one browser
#
# Needs the app running at E2E_BASE_URL (default http://127.0.0.1:8000)
# with the demo seed. If the Playwright browsers cannot be installed on this
# machine, set PLAYWRIGHT_IMAGE (for example
# mcr.microsoft.com/playwright:v1.65.2-noble) to run them in Docker.
set -euo pipefail
cd "$(dirname "$0")/.."
if [ $# -gt 0 ]; then browsers=("$@"); else browsers=(chromium firefox webkit); fi
status=0
for browser in "${browsers[@]}"; do
    echo "== $browser"
    php artisan migrate:fresh --database=pgsql_migrations --force --quiet
    php artisan db:seed --force --quiet
    php artisan cache:clear --quiet
    if [ -n "${PLAYWRIGHT_IMAGE:-}" ]; then
        docker run --rm --network host --ipc=host -v "$PWD":/app -w /app \
            -e E2E_BASE_URL -e CI=1 "$PLAYWRIGHT_IMAGE" \
            npx playwright test --project="$browser" || status=1
    else
        npx playwright test --project="$browser" || status=1
    fi
done
exit $status

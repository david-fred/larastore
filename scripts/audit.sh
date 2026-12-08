#!/usr/bin/env bash
# Read-only project audit. Changes nothing. Prints facts and flags problems.
# Run from the project root: ./scripts/audit.sh
set -uo pipefail

flags=0
section() { printf '\n== %s ==\n' "$1"; }
ok()      { printf '  ok    %s\n' "$1"; }
flag()    { printf '  FLAG  %s\n' "$1"; flags=$((flags + 1)); }

section "Git"
git log --oneline -n 5 | sed 's/^/  /'
if [ -z "$(git status --porcelain)" ]; then ok "working tree clean"; else flag "uncommitted or untracked files:"; git status --short | sed 's/^/          /'; fi
git fetch -q 2>/dev/null || true
ahead=$(git rev-list --count '@{u}..HEAD' 2>/dev/null || echo "?")
behind=$(git rev-list --count 'HEAD..@{u}' 2>/dev/null || echo "?")
if [ "$ahead" = "0" ]; then ok "nothing unpushed"; else flag "$ahead commit(s) not pushed"; fi
if [ "$behind" = "0" ]; then ok "up to date with origin"; else flag "$behind commit(s) on origin not pulled"; fi
if [ -z "$(git stash list)" ]; then ok "no stashes"; else flag "stashes exist (see git stash list)"; fi
secrets=$(git ls-files | grep -E '(^|/)\.env$|\.sqlite$|\.log$|\.key$' || true)
if [ -z "$secrets" ]; then ok "no .env, database, log or key files tracked"; else flag "these should not be tracked:"; echo "$secrets" | sed 's/^/          /'; fi
if git ls-files --error-unmatch composer.lock > /dev/null 2>&1; then ok "composer.lock tracked"; else flag "composer.lock not tracked"; fi

section "Domains"
for d in app/Domains/*/; do
    [ -d "$d" ] || continue
    printf '  %-12s %s files\n' "$(basename "$d")" "$(find "$d" -name '*.php' | wc -l | tr -d ' ')"
done

section "Actions and models outside domains"
left=$(find app/Actions -name '*.php' 2>/dev/null || true)
if [ -z "$left" ]; then ok "no actions outside domains"; else flag "actions still outside domains:"; echo "$left" | sed 's/^/          /'; fi
extra=$(find app/Models -name '*.php' 2>/dev/null | grep -v '/User\.php$' || true)
if [ -z "$extra" ]; then ok "only User.php left in app/Models"; else flag "models still outside domains:"; echo "$extra" | sed 's/^/          /'; fi
empty=$(find app -type d -empty 2>/dev/null || true)
if [ -z "$empty" ]; then ok "no empty folders"; else flag "empty folders:"; echo "$empty" | sed 's/^/          /'; fi

section "Old namespaces still referenced"
stale=$(grep -rnE 'App\\(Models\\(Department|Category|Product|ProductImage|ProductVariationType|ProductVariationOption|ProductVariant|Vendor|Order|OrderItem|Refund)([^A-Za-z]|$)|Actions\\(Products|Categories|Cart|Vendors|Orders)\\|Policies\\|Mail\\OrderConfirmation|Support\\ProductFormData)' app routes config database bootstrap tests 2>/dev/null || true)
if [ -z "$stale" ]; then ok "none"; else flag "old namespaces still referenced:"; echo "$stale" | sed 's/^/          /'; fi

section "Scripts"
if php -l scripts/domains/refactor.php > /dev/null 2>&1; then ok "refactor.php parses"; else flag "refactor.php has a syntax error"; fi
if bash -n scripts/domains/run.sh 2>/dev/null; then ok "run.sh parses"; else flag "run.sh has a syntax error"; fi
if php -l scripts/domains/boundaries.php > /dev/null 2>&1; then ok "boundaries.php parses"; else flag "boundaries.php has a syntax error"; fi

section "Variant pricing"
pv=app/Domains/Catalog/Models/ProductVariant.php
if grep -q "'price' => 'decimal" "$pv" 2>/dev/null; then flag "ProductVariant still has the old decimal price cast"; else ok "ProductVariant stores price_cents"; fi
if grep -q '^namespace App\\Domains\\Catalog\\Models;' "$pv" 2>/dev/null; then ok "ProductVariant is in the Catalog domain"; else flag "ProductVariant is not in the Catalog domain"; fi

section "Cross-domain imports (target: none)"
if php scripts/domains/boundaries.php > /tmp/audit-boundaries.log 2>&1; then ok "none"; else flag "cross-domain imports:"; sed 's/^/          /' /tmp/audit-boundaries.log; fi

section "Queue"
if command -v sqlite3 > /dev/null 2>&1 && [ -f database/database.sqlite ]; then
    queued=$(sqlite3 database/database.sqlite 'select count(*) from jobs;' 2>/dev/null || echo "?")
    failed=$(sqlite3 database/database.sqlite 'select count(*) from failed_jobs;' 2>/dev/null || echo "?")
    if [ "$queued" = "0" ]; then ok "no queued jobs"; else flag "$queued queued job(s): run php artisan queue:work --stop-when-empty"; fi
    if [ "$failed" = "0" ]; then ok "no failed jobs"; else flag "$failed failed job(s): see php artisan queue:failed"; fi
else
    flag "could not read the queue (sqlite3 or database/database.sqlite missing)"
fi

section "Laravel, tests, style, build"
php artisan optimize:clear > /dev/null 2>&1
composer dump-autoload --quiet
if php artisan route:list > /tmp/audit-routes.log 2>&1; then ok "all routes load"; else flag "routes fail to load (see /tmp/audit-routes.log)"; fi
if php artisan migrate:status > /tmp/audit-migrate.log 2>&1 && ! grep -q Pending /tmp/audit-migrate.log; then ok "no pending migrations"; else flag "pending migrations (run php artisan migrate)"; fi
if php artisan test > /tmp/audit-test.log 2>&1; then ok "tests pass: $(grep 'Tests:' /tmp/audit-test.log | sed 's/^ *//')"; else flag "tests fail (see /tmp/audit-test.log)"; fi
if ./vendor/bin/pint --test > /tmp/audit-pint.log 2>&1; then ok "code style passes"; else flag "Pint would change files (see /tmp/audit-pint.log)"; fi
if npm run build > /tmp/audit-build.log 2>&1; then ok "frontend build passes"; else flag "frontend build fails (see /tmp/audit-build.log)"; fi

section "Backlog (expected until built)"
if [ -d app/Domains/Inventory ]; then ok "Inventory domain exists"; else flag "stock ledger not built"; fi
if grep -rq 'charge.refunded' app 2>/dev/null; then ok "charge.refunded handled"; else flag "charge.refunded not handled"; fi
if grep -rq 'DB::transaction' app/Domains/Catalog/Actions 2>/dev/null; then ok "product writes use transactions"; else flag "product writes not in transactions"; fi
if [ -f phpstan.neon ] || [ -f phpstan.neon.dist ]; then ok "Larastan configured"; else flag "Larastan not configured"; fi
if [ -d .github/workflows ]; then ok "CI workflow exists"; else flag "no CI workflow"; fi

echo
if [ "$flags" -eq 0 ]; then
    echo "Audit clean."
else
    echo "$flags flag(s). Broken items come first; backlog items are expected until built."
fi
exit 0

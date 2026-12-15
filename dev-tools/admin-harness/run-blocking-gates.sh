#!/usr/bin/env bash
#
# The blocking tier, in one command. Run it from the repository root.
#
# WHY THIS FILE EXISTS
#
# The split between blocking and informational checks was decided on 2026-08-23 and written into
# README and docs/ai/knowledge/decisions/two-tiers-of-tests.md. A rule that lives only in a
# document is a habit: this repository's own gate runner opens with the observation that a gate
# nothing invokes is not a gate, it is a file. Four commands in two directories is exactly the
# shape people run three of.
#
# WHAT IS DELIBERATELY NOT IN HERE
#
#   * The Playwright browser suite. It needs a live Magento with seeded fixtures, takes seven to
#     ten minutes, and half of what it reports is the environment. It informs; it does not block.
#     Running it at the same time as the gates is worse than not running it — that alone produced
#     three navigation timeouts that read as uncaught JS errors.
#   * phpstan and nebula:lint. Deterministic and expected green, but both need a bootstrapped
#     Magento install, so they cannot be part of a command whose promise is that it runs anywhere
#     in three minutes. Run them before a release; see README. (phpcs used to be listed here and
#     was wrong to be: it needs no install at all.)
#
# Exit 0 only when every one passed. Nothing here is allowed to be advisory.

set -uo pipefail

cd "$(dirname "$0")/.." || exit 2
root="$(pwd)"
web="$root/design/adminhtml/Nebula/backend/web"

# Plain strings and integers rather than arrays, and that is not a style choice.
# macOS ships bash 3.2, where an EMPTY array counts as unset, so `${#failed[@]}`
# under `set -u` aborts the script — after the summary has printed, so a fully
# green run said "4 passed, 0 failed" and then exited non-zero. A merge gate that
# reports a false red on success is worse than no gate: it is the thing that
# teaches people to pass --no-verify.
failed=''
passed=''
failed_count=0
passed_count=0

run() {
    name="$1"; shift
    printf '\n=== %s ===\n' "$name"
    if ( "$@" ); then
        passed="${passed}${name}\n"
        passed_count=$((passed_count + 1))
    else
        failed="${failed}${name}\n"
        failed_count=$((failed_count + 1))
    fi
}

run "nebula-gates"  python3 "$root/dev-tools/run-shared-gates.py"
run "phpunit unit"  "$root/dev-tools/vendor/bin/phpunit" --testsuite unit
# phpcs joined the blocking tier on 2026-08-23, and the reason is concrete rather
# than tidy-minded: CI has blocked on it since 2026-08-13, this runner did not,
# and the gap was found the moment it mattered. PR #1 arrived with a red CI that
# had nothing to do with the PR — four files on main had failed phpcs for long
# enough that nobody knew, because the three-minute gate everyone actually runs
# said green. A merge gate that is weaker than CI teaches people that CI is
# noise. It is hermetic and takes three seconds; there was never a reason to
# leave it out.
# The roles gate's guards, driven against a stubbed `mage` — no Magento, no browser, about a
# second. They joined this tier for the reason phpcs did: error paths in a shell script are the
# code nobody runs, and these three exist because a killed run once left an install locked out and
# five later runs proved a restore that preserved it.
run "roles-gate guards" bash "$root/tests/playwright/run-roles-gate-selftest.sh"
run "phpcs"         "$root/dev-tools/vendor/bin/phpcs"
run "typecheck"     bash -c "cd '$web' && npm run --silent typecheck"
run "vitest"        bash -c "cd '$web' && npm test --silent"

printf '\n=== blocking tier: %d passed, %d failed ===\n' "$passed_count" "$failed_count"
printf "$passed" | while IFS= read -r name; do [ -n "$name" ] && printf '  pass  %s\n' "$name"; done
printf "$failed" | while IFS= read -r name; do [ -n "$name" ] && printf '  FAIL  %s\n' "$name"; done

if [ "$failed_count" -ne 0 ]; then
    printf '\nA red here is your change. Do not merge past it.\n'
    exit 1
fi

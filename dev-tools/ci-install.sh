#!/bin/bash
# CI proof of the sample install, run step by step by .github/workflows/ci.yml: setup:upgrade
# installs nothing, nebula:sample-data:deploy does (again: idempotent), verify passes, remove
# returns to the baseline, the 1.1 names still work, and the skip switches only stop the
# content refresh on setup:upgrade.
# Expects WORK, DB_NAME and OS_PREFIX in the environment, this repository checked out as sample/,
# and the other sources checked out beside it: Nebula-Suite/admin as src/nebula-admin,
# Nebula-Suite/frontend as src/nebula-storefront, src/magento2-storeinfo-menus and
# src/magento2-storeinfo-usps. The seed engine comes from this repository (sample/src/magento2-seed).
# No token is needed here: every package comes from a path repository.
# SAMPLE_FROM_META, SAMPLE_FROM_THEME and SAMPLE_FROM_DATA (commits of the mirror histories this
# repository carries) make baseline install the packages as they were then, so the rerun step can
# prove an upgrade from an older sample over a shop that already has it. SEED_FROM (set with them)
# names the seed commit the older sample ran on, under its old package name siteation/magento2-seed.
set -euo pipefail

HERE="$(cd "$(dirname "$0")/.." && pwd)"
WS="$(cd "$HERE/.." && pwd)"
SHOP="$WORK/shop"
STATE="$WORK/state"
MAGENTO_VERSION=2.4.9
DEPLOY=nebula:sample-data:deploy
REMOVE=nebula:sample-data:remove
VERIFY=nebula:sample-data:verify
SKIP_MARKER='<!-- ci-skip -->'

magento() { php -d memory_limit=-1 "$SHOP/bin/magento" --no-interaction "$@"; }
sql() { mariadb --batch --skip-column-names "$DB_NAME" -e "$1"; }

# Row counts for every check of the sample verifier (same table and where clause), so the
# baseline comparison covers what the sample owns and nothing the engine's teardown leaves behind.
counts() {
    local out="$1" table where label n
    : > "$out"
    while IFS=$'\x1f' read -r table where label; do
        n="$(sql "SELECT COUNT(*) FROM $table ${where:+WHERE $where}")"
        echo "$label: $n" >> "$out"
    done < <(python3 - "$HERE/src/nebula-sample-data/etc/sample-verify.json" <<'PY'
import json, sys
for c in json.load(open(sys.argv[1]))['checks']:
    print(f"{c['table']}\x1f{c.get('where', '')}\x1f{c['grid']}")
PY
)
    if ! test -s "$out"; then
        echo "::error::counts compared zero tables"
        exit 1
    fi
}

# Whether the shipped sample-home text with SKIP_MARKER reached the shop (want 1) or not (want 0).
home_has_skip_marker() {
    local want="$1" label="$2" n
    n="$(sql "SELECT COUNT(*) FROM cms_page WHERE identifier = 'sample-home' AND content LIKE '%$SKIP_MARKER%'")"
    [ "$n" = "$want" ] || { echo "::error::$label: sample-home has the new shipped text in $n rows, expected $want"; exit 1; }
    echo "$label: sample-home refresh as expected ($n)"
}

assert_same() {
    local want="$1" got="$2" label="$3"
    if ! diff -u "$want" "$got"; then
        echo "::error::$label: row counts differ from $(basename "$want")"
        exit 1
    fi
    echo "$label: counts match $(basename "$want")"
}

# The packages as a mirror carries them, outside the checkout so the steps can edit them.
# With SAMPLE_FROM_* set, the three sample packages are taken from those mirror commits instead.
copy_packages() {
    local from="${1:-}" dir ref
    rm -rf "$WORK/packages"
    mkdir -p "$WORK/packages"
    cp -R "$HERE/src/." "$WORK/packages/"
    rm -rf "$WORK"/packages/*/vendor
    if [ -z "$from" ]; then
        return
    fi
    for dir in nebula-sample-meta nebula-sample-theme nebula-sample-data; do
        case "$dir" in
            nebula-sample-meta) ref="${SAMPLE_FROM_META:?}" ;;
            nebula-sample-theme) ref="${SAMPLE_FROM_THEME:?}" ;;
            nebula-sample-data) ref="${SAMPLE_FROM_DATA:?}" ;;
        esac
        rm -rf "${WORK:?}/packages/$dir"
        mkdir -p "$WORK/packages/$dir"
        git -C "$HERE" archive "$ref" | tar -x -C "$WORK/packages/$dir"
    done
    # The older sample requires the frontend and label packages under their pre-rename composer names.
    perl -pi -e 's/magento2-nft-(stack|pro|core)/magento2-storefront-$1/g; s/module-product-label-nft/module-product-label-storefront/g' "$WORK"/packages/nebula-sample-*/composer.json
    if [ -n "${SEED_FROM:-}" ]; then
        rm -rf "$WORK/seed-before"
        mkdir -p "$WORK/seed-before"
        git -C "$HERE" archive "$SEED_FROM" | tar -x -C "$WORK/seed-before"
    fi
}

# The pre-rename name the rerun step must not find after upgrading over SAMPLE_FROM.
RERUN_STALE='Hollin'
rerun_assert() {
    local product_type sets stale label query n failed=0
    product_type="$(sql "SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product'")"
    sets="$(sql "SELECT COUNT(*) FROM eav_attribute_set WHERE entity_type_id = $product_type AND attribute_set_name = 'Brandt'")"
    if [ "$sets" != 1 ]; then
        echo "::error::expected one attribute set Brandt, found $sets"
        failed=1
    fi
    stale="%${RERUN_STALE}%"
    # Email and newsletter subjects stay out until Nebula-Suite/magento2-seed#130 refreshes tracked templates.
    while IFS='|' read -r label query; do
        n="$(sql "$query")"
        if [ "$n" != 0 ]; then
            echo "::error::$label still names $RERUN_STALE in $n rows"
            failed=1
        fi
    done <<SQL
attribute sets|SELECT COUNT(*) FROM eav_attribute_set WHERE attribute_set_name LIKE '$stale'
attribute options|SELECT COUNT(*) FROM eav_attribute_option_value WHERE value LIKE '$stale'
product names|SELECT COUNT(*) FROM catalog_product_entity_varchar v JOIN eav_attribute a ON a.attribute_id = v.attribute_id WHERE a.attribute_code = 'name' AND v.value LIKE '$stale'
cms pages|SELECT COUNT(*) FROM cms_page WHERE CONCAT_WS(' ', title, content_heading, content, meta_title, meta_description) LIKE '$stale'
cms blocks|SELECT COUNT(*) FROM cms_block WHERE CONCAT_WS(' ', title, content) LIKE '$stale'
config|SELECT COUNT(*) FROM core_config_data WHERE value LIKE '$stale'
SQL
    [ "$failed" = 0 ] || exit 1
    echo "re-run: one set Brandt, no $RERUN_STALE in any checked table"
}

path_repos() {
    python3 - "$WS" "$WORK/packages" "$WORK/seed-before" <<'PY'
import glob, json, os, sys
from pathlib import Path

ws = Path(sys.argv[1])
sample_packages = Path(sys.argv[2])
seed_before = Path(sys.argv[3])
repos = []
def add(url, versions):
    repos.append({'type': 'path', 'url': str(url), 'options': {'symlink': False, 'versions': versions}})

# Both the current source layouts (nebula-admin code/ and design/, nebula-storefront packages/)
# and the consolidated src/<dir> layout are read, so the checkouts can move to Nebula-Suite/admin
# and Nebula-Suite/frontend without touching this script.
admin = ws / 'src/nebula-admin'
manifest = json.loads((admin / 'composer.json').read_text())
admin_version = manifest.get('version', '1.0.0')
add(admin, {manifest['name']: admin_version})
for f in sorted(glob.glob(str(admin / 'code/Nebula/*/composer.json')) + glob.glob(str(admin / 'design/*/*/*/composer.json'))
                + glob.glob(str(admin / 'src/*/composer.json'))):
    c = json.loads(Path(f).read_text())
    add(Path(f).parent, {c['name']: admin_version})

storefront = ws / 'src/nebula-storefront'
# Nebula-Suite/frontend pins released packages in its root path repository ("versions"). The stack
# needs product-label-storefront ^1.4, which 1.0.0 would not satisfy. Branch pins (x.y.x-dev) stay 1.0.0.
storefront_versions = {}
storefront_root = storefront / 'composer.json'
if storefront_root.is_file():
    for repo in json.loads(storefront_root.read_text()).get('repositories', []):
        storefront_versions.update({n: v for n, v in repo.get('options', {}).get('versions', {}).items() if not v.endswith('-dev')})
for f in sorted(glob.glob(str(storefront / 'packages/*/composer.json')) + glob.glob(str(storefront / 'src/*/composer.json'))):
    name = json.loads(Path(f).read_text())['name']
    add(Path(f).parent, {name: storefront_versions.get(name, '1.0.0')})

# The seed engine is a package of this repository (src/magento2-seed), copied with the others.
seed = sample_packages / 'magento2-seed'
add(seed, {json.loads((seed / 'composer.json').read_text())['name']: '1.2.0'})

if os.environ.get('SEED_FROM'):
    add(seed_before, {json.loads((seed_before / 'composer.json').read_text())['name']: '1.2.0'})

for name in ('module-nebula-seo', 'nebula-admin-skins', 'module-nebula-cookie-consent'):
    pkg = ws / 'src' / name
    if not (pkg / 'composer.json').is_file():
        print('skip path repository, not checked out: src/' + name, file=sys.stderr)
        continue
    composer = json.loads((pkg / 'composer.json').read_text())
    add(pkg, {composer['name']: '1.0.0'})

for name in ('magento2-storeinfo-menus', 'magento2-storeinfo-usps'):
    store_info = ws / 'src' / name
    composer = json.loads((store_info / 'composer.json').read_text())
    add(store_info, {composer['name']: composer['version']})

for pkg in sorted(sample_packages.iterdir()):
    if pkg.name == 'magento2-seed':
        continue
    name = json.loads((pkg / 'composer.json').read_text())['name']
    add(pkg, {name: '1.0.0'})
print(json.dumps(repos))
PY
}

case "${1:?step}" in
baseline)
    mkdir -p "$STATE"
    copy_packages "${SAMPLE_FROM_DATA:-}"
    composer create-project --repository-url=https://mirror.mage-os.org/ \
        "magento/project-community-edition=$MAGENTO_VERSION" "$SHOP" \
        --no-install --no-interaction --no-progress --ignore-platform-reqs
    # Magento 2.4.9 requires predis ^2.0 (every release blocked) and laminas-filter ^2.33 (fixed only in 3.x).
    # Ignored by ID so block-insecure stays on for everything else. Owner call, see Nebula-Suite/nebula-dev-tools#69.
    # Drop the predis ids once Magento 2.4.10 is out.
    composer config -d "$SHOP" --json policy.advisories.ignore-id '["PKSA-f9j7-4qg7-xnh7","PKSA-b567-hr8h-6y87","PKSA-xn7j-m1zk-v6f1","PKSA-hqv4-17sz-1xjt","PKSA-9dc3-9gw5-3ypy","PKSA-b9nx-czcm-7mvn"]'
    composer install -d "$SHOP" --no-dev --no-interaction --no-progress --ignore-platform-reqs --prefer-dist
    cd "$SHOP"
    path_repos > "$STATE/repos.json"
    python3 - "$STATE/repos.json" <<'PY'
import json, sys
from pathlib import Path
c = json.loads(Path('composer.json').read_text())
repos = c.get('repositories', [])
repos = list(repos.values()) if isinstance(repos, dict) else repos
c['repositories'] = json.loads(Path(sys.argv[1]).read_text()) + repos
Path('composer.json').write_text(json.dumps(c, indent=4))
PY
    composer config --no-plugins allow-plugins.cweagans/composer-patches true
    composer require --no-plugins nebula/admin nebula/magento2-storefront-stack --no-interaction --no-progress --ignore-platform-reqs
    mariadb -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\`"
    magento setup:install --base-url=http://sample-ci.invalid/ --db-host=localhost --db-name="$DB_NAME" \
        --db-user="$(id -un)" --search-engine=opensearch --opensearch-host=localhost --opensearch-port=9200 \
        --opensearch-index-prefix="$OS_PREFIX" --admin-firstname=CI --admin-lastname=Admin \
        --admin-email=ci@sample-ci.invalid --admin-user=ciadmin --admin-password='Ci-Pass-12345!' \
        --use-rewrites=0 --session-save=files --backend-frontname=admin
    magento setup:upgrade
    counts "$STATE/baseline.txt"
    echo "baseline: $(wc -l < "$STATE/baseline.txt" | tr -d ' ') tables counted"
    ;;
install)
    cd "$SHOP"
    composer require --no-plugins nebula/sample --no-interaction --no-progress --ignore-platform-reqs
    if composer show --name-only | grep -E '^nebula/(pro|magento2-storefront-pro|magento2-find|magento2-checkout-marketing)$'; then
        echo "::error::a Pro package was installed by the sample"
        exit 1
    fi
    if [ -n "${SAMPLE_FROM_DATA:-}" ]; then
        # The older sample (rerun job) still installs itself during setup:upgrade, under the old names.
        time magento setup:upgrade
        magento nebula:sample:verify --report
        counts "$STATE/installed.txt"
        exit 0
    fi
    magento setup:upgrade | tee "$STATE/upgrade-install.log"
    counts "$STATE/upgrade-install.txt"
    assert_same "$STATE/baseline.txt" "$STATE/upgrade-install.txt" "setup:upgrade with nebula/sample required"
    grep -q "$DEPLOY" "$STATE/upgrade-install.log" || { echo "::error::setup:upgrade did not point at $DEPLOY"; exit 1; }
    time magento "$DEPLOY"
    magento "$VERIFY" --report
    counts "$STATE/installed.txt"
    ;;
again)
    cd "$SHOP"
    magento "$DEPLOY"
    counts "$STATE/deploy-again.txt"
    assert_same "$STATE/installed.txt" "$STATE/deploy-again.txt" "second $DEPLOY"
    magento setup:upgrade
    counts "$STATE/upgrade-again.txt"
    assert_same "$STATE/installed.txt" "$STATE/upgrade-again.txt" "setup:upgrade on a shop with the sample"
    magento "$VERIFY"
    ;;
aliases)
    cd "$SHOP"
    # The 1.1 names are Symfony aliases of the new commands.
    for pair in "nebula:sample:install=$DEPLOY" "nebula:sample:remove=$REMOVE" "nebula:sample:verify=$VERIFY"; do
        magento help "${pair%%=*}" > "$STATE/help.txt"
        grep -q "${pair#*=}" "$STATE/help.txt" || { echo "::error::${pair%%=*} is not an alias of ${pair#*=}"; exit 1; }
    done
    magento nebula:sample:install
    counts "$STATE/alias-install.txt"
    assert_same "$STATE/installed.txt" "$STATE/alias-install.txt" "nebula:sample:install (alias)"
    magento nebula:sample:verify --report
    echo "aliases: the old names run the new commands"
    ;;
refresh)
    cd "$SHOP"
    pages="$WORK/packages/nebula-sample-data/content/cms/pages"
    marker='<!-- ci-refresh -->'
    echo "$marker" >> "$pages/home.html"
    echo "$marker" >> "$pages/about-us.html"
    sql "UPDATE cms_page SET content = CONCAT(content, '<p>merchant edit</p>') WHERE identifier = 'about-us'"
    composer reinstall --no-plugins nebula/sample-data --no-interaction --no-progress --ignore-platform-reqs
    magento setup:upgrade | tee "$STATE/refresh.log"
    n="$(sql "SELECT COUNT(*) FROM cms_page WHERE identifier = 'sample-home' AND content LIKE '%$marker%'")"
    [ "$n" = 1 ] || { echo "::error::unedited sample-home did not pick up the new content on setup:upgrade"; exit 1; }
    # One about-us row per language; the merchant edit above touched all of them.
    n="$(sql "SELECT COUNT(*) FROM cms_page WHERE identifier = 'about-us' AND (content NOT LIKE '%merchant edit%' OR content LIKE '%$marker%')")"
    [ "$n" = 0 ] || { echo "::error::edited about-us was overwritten by setup:upgrade in $n rows"; exit 1; }
    magento "$VERIFY"
    echo "refresh: unedited page updated, edited page kept"
    ;;
skip)
    cd "$SHOP"
    # Skip only stops the refresh on setup:upgrade: a new shipped text must not reach the shop and
    # nothing is added or taken away. unskip then proves the refresh is back and deploy ignores skip.
    echo "$SKIP_MARKER" >> "$WORK/packages/nebula-sample-data/content/cms/pages/home.html"
    composer reinstall --no-plugins nebula/sample-data --no-interaction --no-progress --ignore-platform-reqs
    NEBULA_SAMPLE_SKIP=1 magento setup:upgrade
    home_has_skip_marker 0 "NEBULA_SAMPLE_SKIP=1 setup:upgrade"
    counts "$STATE/skip-env.txt"
    assert_same "$STATE/installed.txt" "$STATE/skip-env.txt" "NEBULA_SAMPLE_SKIP=1 setup:upgrade"
    sql "INSERT INTO core_config_data (scope, scope_id, path, value) VALUES ('default', 0, 'nebula_sample/general/skip', '1')"
    magento cache:clean config
    magento setup:upgrade
    home_has_skip_marker 0 "setup:upgrade with nebula_sample/general/skip"
    counts "$STATE/skip-config.txt"
    assert_same "$STATE/installed.txt" "$STATE/skip-config.txt" "setup:upgrade with nebula_sample/general/skip"
    echo "skip: setup:upgrade left the sample alone"
    ;;
unskip)
    cd "$SHOP"
    sql "DELETE FROM core_config_data WHERE path = 'nebula_sample/general/skip'"
    magento cache:clean config
    magento setup:upgrade
    home_has_skip_marker 1 "setup:upgrade after the skip was lifted"
    NEBULA_SAMPLE_SKIP=1 magento "$DEPLOY"
    counts "$STATE/deploy-skip.txt"
    assert_same "$STATE/installed.txt" "$STATE/deploy-skip.txt" "NEBULA_SAMPLE_SKIP=1 $DEPLOY"
    magento "$VERIFY"
    echo "unskip: the refresh is back, and deploy does not read the skip switches"
    ;;
deleted-stays-gone)
    cd "$SHOP"
    sql "DELETE FROM cms_block WHERE identifier = 'sample-usp'"
    sql "DELETE FROM cms_page WHERE identifier = 'about-us'"
    magento setup:upgrade
    n="$(sql "SELECT COUNT(*) FROM cms_block WHERE identifier = 'sample-usp'")"
    [ "$n" = 0 ] || { echo "::error::deleted block sample-usp came back on setup:upgrade"; exit 1; }
    n="$(sql "SELECT COUNT(*) FROM cms_page WHERE identifier = 'about-us'")"
    [ "$n" = 0 ] || { echo "::error::deleted page about-us came back on setup:upgrade"; exit 1; }
    echo "deleted-stays-gone: block and page stayed deleted"
    ;;
remove)
    cd "$SHOP"
    magento "$REMOVE"
    counts "$STATE/removed.txt"
    assert_same "$STATE/baseline.txt" "$STATE/removed.txt" "after $REMOVE"
    ;;
upgrade-after-remove)
    cd "$SHOP"
    magento setup:upgrade
    counts "$STATE/upgrade-after-remove.txt"
    assert_same "$STATE/baseline.txt" "$STATE/upgrade-after-remove.txt" "setup:upgrade after $REMOVE"
    ;;
rerun)
    cd "$SHOP"
    copy_packages ""
    # update, not reinstall: the older sample needs a different seed package, which composer swaps in.
    composer update --no-plugins nebula/sample nebula/sample-data nebula/sample-theme --with-dependencies --no-interaction --no-progress --ignore-platform-reqs
    # The swapped-out seed leaves interceptors for classes that no longer exist; a real upgrade clears generated/ too.
    rm -rf "$SHOP/generated/code" "$SHOP/generated/metadata"
    magento setup:upgrade
    magento "$DEPLOY"
    magento "$VERIFY"
    counts "$STATE/rerun.txt"
    rerun_assert
    panel="$(sql "SELECT value FROM core_config_data WHERE scope = 'default' AND scope_id = 0 AND path = 'nebula_storefront/components/header_panel_display'")"
    [ "$panel" = side ] || { echo "::error::header_panel_display is '$panel' after the re-run, expected side"; exit 1; }
    # installed.txt is the older sample, so the reference is a fresh install of this version.
    # Through the 1.1 names, which stay as aliases: this is where the remove alias runs for real.
    magento nebula:sample:remove
    magento nebula:sample:install
    magento nebula:sample:verify
    counts "$STATE/fresh.txt"
    # Orders are created once and kept ("use --fresh to regenerate"), so a re-run leaves the older
    # sample's sales untouched. Those rows differ from a fresh install when the generator or catalog
    # changed since (composite parents out of stock made the older run fail an order).
    grep -v '^Sales > ' "$STATE/fresh.txt" > "$STATE/fresh-catalog.txt"
    grep -v '^Sales > ' "$STATE/rerun.txt" > "$STATE/rerun-catalog.txt"
    assert_same "$STATE/fresh-catalog.txt" "$STATE/rerun-catalog.txt" "re-run over ${SAMPLE_FROM_DATA:-the same version}"
    grep '^Sales > ' "$STATE/installed.txt" > "$STATE/installed-sales.txt"
    grep '^Sales > ' "$STATE/rerun.txt" > "$STATE/rerun-sales.txt"
    assert_same "$STATE/installed-sales.txt" "$STATE/rerun-sales.txt" "re-run sales rows"
    ;;
cleanup)
    mariadb -e "DROP DATABASE IF EXISTS \`$DB_NAME\`" || true
    curl -fsS -X DELETE "http://localhost:9200/${OS_PREFIX}*" >/dev/null || true
    rm -rf "$WORK"
    ;;
*)
    echo "unknown step $1" >&2
    exit 2
    ;;
esac

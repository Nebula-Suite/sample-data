#!/bin/bash
# Repository gates: PHP syntax, JSON validity, no Pro package required, content files in place (no links), images present, translations current.
set -euo pipefail
cd "$(dirname "$0")/.."

DATA=src/nebula-sample-data

find src -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 php -l >/dev/null
find src dev-tools -name '*.json' -not -path '*/vendor/*' -print0 | xargs -0 -n1 php -r 'json_decode(file_get_contents($argv[1]), false, 512, JSON_THROW_ON_ERROR);'

if grep -rEn '"nebula/(pro|magento2-storefront-pro|module-[a-z-]*-pro)"' src --include=composer.json --exclude-dir=vendor; then
    echo "A package requires a Pro module." >&2
    exit 1
fi

# The content set lives as real files in the package; the mirrors are plain subtree splits.
if links="$(find src -type l -not -path '*/vendor/*' | grep .)"; then
    echo "Symlinks under src/ are not published by a plain split:" >&2
    echo "$links" >&2
    exit 1
fi
[ -d "$DATA/content" ] && [ ! -L "$DATA/content" ] || { echo "$DATA/content must be a directory of files" >&2; exit 1; }
[ ! -e content ] || { echo "content/ belongs in $DATA/content, not at the repository root" >&2; exit 1; }

python3 - "$DATA" <<'PY'
import json, os, sys
data = sys.argv[1]
assets = data + '/assets'
content = data + '/content'
missing = []
for product in json.load(open(content + '/catalog/products.json'))['products']:
    for image in product.get('images', [])[:2]:
        if not os.path.isfile(assets + '/products/' + os.path.basename(image)):
            missing.append(product['sku'] + ' ' + image)
    if product['type'] != 'virtual' and not product.get('images'):
        missing.append(product['sku'] + ' has no image')
for slot in json.load(open(content + '/media/slots.json'))['slots']:
    if not os.path.isfile(assets + '/media/' + slot['slot'] + '.webp'):
        missing.append('slot ' + slot['slot'])
if missing:
    sys.exit('Missing images:\n' + '\n'.join(missing))
PY

php dev-tools/check-file-sync.php
php dev-tools/i18n.php check

echo "gates ok"

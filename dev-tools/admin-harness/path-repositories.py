#!/usr/bin/env python3
"""Print development-only path repositories, excluding non-release fixtures."""
import argparse
import json
from pathlib import Path
import sys

sys.path.insert(0, str(Path(__file__).resolve().parent))
from release_version import intended_release  # noqa: E402

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--ui-bridge', type=Path, help='Optional Nebula UI Bridge source repository')
args = parser.parse_args()
root = Path(__file__).resolve().parent.parent
entries = json.loads((root / 'dev-tools/release-packages.json').read_text())
release = intended_release(root)
repositories = []
for entry in entries:
    if entry['publish']:
        repositories.append({'type': 'path', 'url': str(root / entry['path']),
                             'options': {'symlink': True, 'versions': {entry['package']: release}}})
if args.ui_bridge:
    bridge = args.ui_bridge.resolve()
    manifest = json.loads((bridge / 'composer.json').read_text())
    if manifest['name'] != 'nebula/module-ui-bridge':
        parser.error('--ui-bridge must point to the Nebula UI Bridge source repository')
    repositories.append({'type': 'path', 'url': str(bridge),
                         'options': {'symlink': True, 'versions': {manifest['name']: release}}})
print(json.dumps(repositories, indent=2))

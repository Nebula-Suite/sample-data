#!/usr/bin/env python3
"""Assert splits.json and src/* describe the same set of packages, the way the split engine needs them.

Every src/<dir> has an entry with prefix src/<dir> and mirror Nebula-Suite/<dir>, its composer name
matches, its README links the source (the engine's guard), and no package carries a symlink (the
mirrors are plain subtree splits).
"""
import json
import sys
from pathlib import Path

SOURCE = 'Nebula-Suite/sample-data'

root = Path(__file__).resolve().parent.parent
splits = json.loads((root / 'dev-tools/splits.json').read_text())['splits']
errors = []
mapped = set()
for s in splits:
    prefix = s['prefix']
    mapped.add(prefix)
    if not prefix.startswith('src/') or prefix.count('/') != 1:
        errors.append(f'{prefix} is not a src/<dir> prefix')
    manifest = root / prefix / 'composer.json'
    if not manifest.is_file():
        errors.append(f'{prefix} has no composer.json')
    elif json.loads(manifest.read_text())['name'] != s['package']:
        errors.append(f"{prefix} is not {s['package']}")
    if s['repo'] != 'Nebula-Suite/' + prefix.removeprefix('src/'):
        errors.append(f"{s['repo']} is not Nebula-Suite/<dir> for {prefix}")
    readme = root / prefix / 'README.md'
    link = f'github.com/{SOURCE}/tree/main/{prefix}'
    if not readme.is_file() or link not in readme.read_text():
        errors.append(f'{prefix}/README.md must link https://{link}')
    if (root / prefix / '.github/workflows').is_dir() and not s.get('publish_workflows'):
        errors.append(f'{prefix}/.github/workflows would be published to the mirror')
    for path in (root / prefix).rglob('*'):
        if path.is_symlink():
            errors.append(f'{path.relative_to(root)} is a symlink; the mirrors carry files only')
for d in sorted((root / 'src').iterdir()):
    if d.is_dir() and f'src/{d.name}' not in mapped:
        errors.append(f'src/{d.name} has no entry in splits.json')
if errors:
    print('\n'.join(errors), file=sys.stderr)
    sys.exit(1)
print(f'{len(splits)} splits match the tree')

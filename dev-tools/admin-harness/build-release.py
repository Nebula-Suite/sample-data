#!/usr/bin/env python3
"""Build local Composer distributions from tracked sources; never publish or tag."""
from pathlib import Path
from zipfile import ZipFile
import argparse
import hashlib
import json
import subprocess
import sys

sys.path.insert(0, str(Path(__file__).resolve().parent))
from release_version import intended_release  # noqa: E402

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--output', required=True, type=Path)
args = parser.parse_args()
root = Path(__file__).resolve().parent.parent
release = intended_release(root)
web = root / 'design/adminhtml/Nebula/backend/web'
# A successful PHP/package check cannot detect incomplete Tailwind output.
# Check the exact assets about to enter every Composer distribution.
subprocess.run(['npm', 'run', 'check:assets'], cwd=web, check=True)
output = args.output.resolve()
output.mkdir(parents=True, exist_ok=True)
entries = json.loads((root / 'dev-tools/release-packages.json').read_text())
if subprocess.check_output(['git', '-C', str(root), 'status', '--porcelain']).strip():
    raise RuntimeError('Commit the verified source before building release distributions.')
revision = subprocess.check_output(['git', '-C', str(root), 'rev-parse', 'HEAD'], text=True).strip()
archive_time = subprocess.check_output(['git', '-C', str(root), 'show', '-s', '--format=%cI', revision], text=True).strip()
repository = {'packages': {}}
checksums = {}
for entry in entries:
    if not entry['publish']:
        continue
    base = root / entry['path']
    manifest = json.loads((base / 'composer.json').read_text())
    manifest['version'] = release
    name = manifest['name']
    if manifest['type'] != 'metapackage':
        archive = output / (name.replace('/', '-') + '-' + release + '.zip')
        tree = revision if entry['path'] == '.' else revision + ':' + entry['path']
        # Use the same export-ignore rules as VCS distributions, from committed sources.
        subprocess.run(['git', '-C', str(root), 'archive', '--format=zip',
                        '--output=' + str(archive), '--mtime=' + archive_time, tree], check=True)
        with ZipFile(archive) as zip_file:
            included = zip_file.namelist()
            if zip_file.testzip() is not None:
                raise RuntimeError(f'{name}: corrupt archive')
        for required in ['composer.json', 'LICENSE.md', 'CHANGELOG.md', 'README.md', *manifest.get('autoload', {}).get('files', [])]:
            if required not in included:
                raise RuntimeError(f'{name}: archive missing {required}')
        checksums[archive.name] = hashlib.sha256(archive.read_bytes()).hexdigest()
        manifest['dist'] = {'type': 'zip', 'url': archive.as_uri(), 'reference': revision, 'shasum': hashlib.sha1(archive.read_bytes()).hexdigest()}
    repository['packages'][name] = {release: manifest}
repo_file = output / (root.name + '-packages.json')
repo_file.write_text(json.dumps(repository, indent=2) + '\n')
(output / (root.name + '-sha256.json')).write_text(json.dumps(checksums, indent=2) + '\n')
print(f'Built {len(checksums)} archives and {len(repository["packages"])} Composer records: {repo_file}')

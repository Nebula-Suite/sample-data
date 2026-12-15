#!/usr/bin/env python3
"""Validate the public package contract independently of a Magento installation."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import json
import os
import re
import subprocess
import sys
import xml.etree.ElementTree as ET

sys.path.insert(0, str(Path(__file__).resolve().parent))
from release_licence import licence_problems  # noqa: E402
from release_version import intended_release, release_problems  # noqa: E402

root = Path(__file__).resolve().parent.parent
packages = json.loads((root / 'dev-tools/release-packages.json').read_text())
license_text = (Path(__file__).resolve().parent / 'ncl-license.md').read_text().strip()
repository = json.loads((root / 'composer.json').read_text()).get('name')
errors = []
php_files = []
counts = {'packages': 0, 'xml': 0, 'json': 0}

def require(condition, message):
    if not condition:
        errors.append(message)

def release_tag():
    """The version a release run is about to tag, or None outside release context.

    RELEASE_VERSION is the split workflow's input; CI_COMMIT_TAG and GITHUB_REF
    cover tag pipelines. The tag does not exist yet when the split workflow runs
    this check, so the environment is the only witness."""
    for name in ('RELEASE_VERSION', 'CI_COMMIT_TAG'):
        value = os.environ.get(name, '').strip()
        if value:
            return value.lstrip('v')
    ref = os.environ.get('GITHUB_REF', '')
    if ref.startswith('refs/tags/'):
        return ref[len('refs/tags/'):].lstrip('v')
    return None

tag = release_tag()
intended = intended_release(root)
declared_versions = {}
undeclared = []

for entry in packages:
    base = root / entry['path']
    manifest = base / 'composer.json'
    config = json.loads(manifest.read_text())
    counts['packages'] += 1
    require(config['name'] == entry['package'], f'{manifest}: package name mismatch')
    require(config['name'].startswith('nebula/'), f'{manifest}: wrong vendor')
    require(config.get('require', {}).get('php') == '~8.3.0 || ~8.4.0 || ~8.5.0', f'{manifest}: PHP compatibility range differs from the tested release matrix')
    # VCS repositories infer versions from tags. Path consumers supply options.versions;
    # loosening minimum-stability alone does not make dev-main satisfy ^1.0.
    if 'version' in config:
        declared_versions[str(manifest)] = config['version']
    else:
        undeclared.append(str(manifest))
    errors.extend(release_problems(manifest, config, intended, tag))
    for document in ('LICENSE.md', 'README.md', 'CHANGELOG.md'):
        require((base / document).is_file(), f'{base}: missing {document}')
    if (base / 'LICENSE.md').is_file():
        for problem in licence_problems(config.get('license'), (base / 'LICENSE.md').read_text().strip(), license_text, repository):
            errors.append(f'{base}: {problem}')
    # A package without a legacy name was added after 1.0.0, so it has neither a 1.0.0 entry nor a
    # pre-rename package to conflict with.
    if 'legacy_package' in entry:
        require('## [1.0.0]' in (base / 'CHANGELOG.md').read_text(), f'{base}: missing initial changelog')
        require(config.get('conflict', {}).get(entry['legacy_package']) == '*', f'{manifest}: legacy package can be co-installed')
    else:
        require('## [' in (base / 'CHANGELOG.md').read_text(), f'{base}: changelog has no release section')
    for dependency, version in config.get('require', {}).items():
        if dependency.startswith('nebula/'):
            require(version == '^1.0', f'{manifest}: unbounded Nebula dependency {dependency}')
    for file in config.get('autoload', {}).get('files', []):
        require((base / file).is_file(), f'{manifest}: missing autoload file {file}')
    if not entry['module']:
        continue
    module_base = base / 'UiBridge' if (base / 'UiBridge/registration.php').is_file() else base
    module = ET.parse(module_base / 'etc/module.xml').getroot().find('module')
    require(module.get('name') == entry['module'], f'{base}: module.xml mismatch')
    require(entry['module'] in (module_base / 'registration.php').read_text(), f'{base}: registration mismatch')
    namespace = entry['module'].replace('_', '\\', 1) + '\\'
    require(namespace in config.get('autoload', {}).get('psr-4', {}), f'{base}: missing PSR-4 namespace')
    for file in module_base.rglob('*'):
        if not file.is_file() or any(part in ('Test', 'tests', 'docs', 'dev', 'vendor', 'node_modules', '.git') for part in file.relative_to(module_base).parts):
            continue
        if file.suffix in ('.php', '.phtml'):
            php_files.append(file)
            text = file.read_text()
            declared = re.search(r'^namespace\s+([^;]+);', text, re.M)
            if declared:
                require(declared.group(1) == namespace.rstrip('\\') or declared.group(1).startswith(namespace), f'{file}: wrong namespace')
                require(file.relative_to(module_base).parent.as_posix().replace('/', '\\').strip('.') == declared.group(1)[len(namespace):], f'{file}: namespace does not match directory')
        if file.suffix in ('.json', '.xml'):
            try:
                if file.suffix == '.json':
                    json.loads(file.read_text()); counts['json'] += 1
                else:
                    ET.parse(file); counts['xml'] += 1
            except (ValueError, ET.ParseError) as error:
                errors.append(f'{file}: {error}')

if declared_versions and undeclared:
    errors.append(f'{len(undeclared)} of {counts["packages"]} manifests declare no version while the others do (e.g. {undeclared[0]}); declare the same version everywhere or nowhere')
by_version = {}
for manifest, version in declared_versions.items():
    by_version.setdefault(version, []).append(manifest)
if len(by_version) > 1:
    errors.append('manifests disagree on version: ' + ', '.join(f'{version} in {len(paths)} (e.g. {sorted(paths)[0]})' for version, paths in sorted(by_version.items())))

def lint(file):
    result = subprocess.run(['php', '-l', str(file)], text=True, capture_output=True)
    return None if result.returncode == 0 else result.stdout + result.stderr

with ThreadPoolExecutor(max_workers=8) as pool:
    errors.extend(result for result in pool.map(lint, php_files) if result)
print(f"Validated {counts['packages']} manifests, {len(php_files)} PHP files, {counts['xml']} XML files and {counts['json']} JSON files.")
for error in errors:
    print(error, file=sys.stderr)
sys.exit(1 if errors else 0)

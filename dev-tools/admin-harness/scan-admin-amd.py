#!/usr/bin/env python3
"""Count the ENABLED modules whose admin JavaScript needs RequireJS on a Nebula page.

    dev-tools/scan-admin-amd.py <magento-root> [--json <file>]

WHY THIS EXISTS

`nebula-gates no-requirejs` reads the repository it runs in, so it answers "does OUR code still
call require()" and cannot answer "does anything INSTALLED still call require()". The browser
sweep in tests/playwright answers the second question for the screens it loads, at runtime, on one
install. Neither produces the number Nebula-Admin#188 asks for first: how many enabled modules
ship admin JS that would need a module loader that is not there.

This reads the installed tree instead of a repository, so it can run on a merchant install, which
is where the modules that matter actually are.

WHAT COUNTS AS A CALL SITE

`require([...])`, `define(...)` in `view/{adminhtml,base}/web/**/*.js`, the same two in
`view/adminhtml/templates/**/*.phtml`, and the `data-mage-init` / `x-magento-init` handshake in
those templates (it needs `mage/apply`, which is RequireJS).

COMMENTS ARE NOT CALL SITES. The gate is comment aware for a reason that bites here too: Nebula's
own templates carry `require(['jquery', 'mage/mage'])` inside NEBULA notes recording what was
removed. Counting those inflates the answer with our own documentation, and did, by two modules
out of five, on the first run of this script.
"""
from __future__ import annotations

import json
import re
import subprocess
import sys
from pathlib import Path

RE_BLOCK = re.compile(r'/\*.*?\*/', re.S)
RE_LINE = re.compile(r'^\s*(//|\*|#).*$', re.M)
RE_HTML = re.compile(r'<!--.*?-->', re.S)

RE_REQUIRE = re.compile(r'(?<![\w.$])require\s*\(\s*\[')
RE_DEFINE = re.compile(r'(?<![\w.$])define\s*\(')
RE_MAGEINIT = re.compile(r'data-mage-init|x-magento-init')


def live(text: str) -> str:
    """Strip block, line and HTML comments so only executable text is matched."""
    return RE_LINE.sub('', RE_HTML.sub('', RE_BLOCK.sub('', text)))


def enabled_modules(root: Path) -> set[str]:
    """The install's own answer, not a guess from what is on disk."""
    out = subprocess.run(
        ['php', '-r', 'echo json_encode(array_keys(array_filter((require "app/etc/config.php")["modules"])));'],
        cwd=root, capture_output=True, text=True, check=True).stdout
    return set(json.loads(out))


def module_dirs(root: Path) -> dict[str, Path]:
    """Module name to directory, read from every module.xml under vendor/ and app/code/."""
    dirs: dict[str, Path] = {}
    for base in (root / 'vendor', root / 'app/code'):
        if not base.is_dir():
            continue
        for manifest in base.glob('*/*/etc/module.xml'):
            found = re.search(r'<module\s+name="([^"]+)"', manifest.read_text(errors='ignore'))
            if found:
                dirs.setdefault(found.group(1), manifest.parent.parent)
    return dirs


def scan(root: Path) -> dict:
    enabled = enabled_modules(root)
    dirs = module_dirs(root)
    rows = []
    for name in sorted(enabled):
        directory = dirs.get(name)
        if directory is None:
            continue
        js, templates, handshakes = [], [], []
        for area in ('adminhtml', 'base'):
            for script in (directory / 'view' / area / 'web').rglob('*.js'):
                body = live(script.read_text(errors='ignore'))
                if RE_REQUIRE.search(body) or RE_DEFINE.search(body):
                    js.append(str(script.relative_to(root)))
        for template in (directory / 'view' / 'adminhtml' / 'templates').rglob('*.phtml'):
            body = live(template.read_text(errors='ignore'))
            if RE_REQUIRE.search(body) or RE_DEFINE.search(body):
                templates.append(str(template.relative_to(root)))
            if RE_MAGEINIT.search(body):
                handshakes.append(str(template.relative_to(root)))
        if js or templates or handshakes:
            rows.append({
                'module': name,
                'dir': str(directory.relative_to(root)),
                'is_core': name.startswith('Magento_'),
                'is_nebula': name.startswith('Nebula_'),
                'has_config_screen': (directory / 'etc/adminhtml/system.xml').is_file(),
                'js': js,
                'templates': templates,
                'handshakes': handshakes,
            })
    return {'enabled': len(enabled), 'rows': rows}


def main(argv: list[str]) -> int:
    if not argv:
        print(__doc__.splitlines()[2].strip(), file=sys.stderr)
        return 2
    root = Path(argv[0]).resolve()
    if not (root / 'app/etc/config.php').is_file():
        print(f'error: {root} has no app/etc/config.php, so it is not a Magento root.', file=sys.stderr)
        return 2

    result = scan(root)
    rows = result['rows']
    third = [r for r in rows if not r['is_core'] and not r['is_nebula']]

    print(f"enabled modules                    : {result['enabled']}")
    print(f"modules with admin AMD call sites  : {len(rows)}")
    print(f"  Magento core                     : {len([r for r in rows if r['is_core']])}")
    print(f"  Nebula's own                     : {len([r for r in rows if r['is_nebula']])}")
    print(f"  third party                      : {len(third)}")
    print(f"  third party with a config screen : {len([r for r in third if r['has_config_screen']])}")
    for row in third:
        sites = len(row['js']) + len(row['templates']) + len(row['handshakes'])
        screen = 'config screen' if row['has_config_screen'] else 'no config screen'
        print(f"    {row['module']}: {sites} file(s), {screen}")

    if '--json' in argv:
        target = Path(argv[argv.index('--json') + 1])
        target.write_text(json.dumps(result, indent=1))
        print(f'wrote {target}')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

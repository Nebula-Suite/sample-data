#!/usr/bin/env python3
"""Run the pinned shared gates against the Nebula namespace contract.

The shared package still hardcodes the old vendor and module paths.
Adapt a disposable COPY of that package; never modify its cached Composer source
checkout. All checks and exit statuses are preserved. Remove this adapter when
dev-tools accepts a per-project namespace/compatibility configuration.
"""
from pathlib import Path
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parent.parent
SHARED = ROOT / 'dev-tools/vendor/nebula/dev-tools'
EXPECTED_SKIPS = ROOT / 'dev-tools/expected-skips.json'
STRICT_FLAG = '--fail-on-unexpected-skip'
PARTIAL_FLAG = '--fail-on-partial'
RESULT_LINE = re.compile(r'^\s*(PASS|PART|FAIL|SKIP)\s+(\S+)')
ANSI = re.compile(r'\x1b\[[0-9;]*m')


def replacements():
    result = {
        'design/adminhtml/Qoliber/Nebula': 'design/adminhtml/Nebula/backend',
        'Qoliber/Nebula': 'Nebula/backend',
        'code/Qoliber': 'code/Nebula',
        'code/Siteation': 'code/Nebula',
    }
    for item in json.loads((ROOT / 'dev-tools/release-packages.json').read_text()):
        if 'legacy_package' not in item:
            continue
        result[item['legacy_package']] = item['package']
        if item['module']:
            old, new = item['legacy_module'], item['module']
            result[old] = new
            result[old.replace('_', '/', 1)] = new.replace('_', '/', 1)
            result['code/' + old.replace('_', '/', 1)] = item['path']
            for separator in ('\\', '\\\\'):
                result[old.replace('_', separator, 1)] = new.replace('_', separator, 1)
    return sorted(result.items(), key=lambda pair: len(pair[0]), reverse=True)


def adapt(text):
    for old, new in replacements():
        # Match complete namespace identifiers, never an unrelated Pro module prefix.
        text = re.sub(re.escape(old) + r'(?![A-Za-z0-9_])', lambda _: new, text)
    # Vendor-wide manifest checks and their known-answer fixtures must agree.
    # The tooling dependency itself keeps its published Composer package name.
    text = re.sub(r'qoliber/(?!dev-tools)', 'nebula/', text)
    text = re.sub(r"(['\"])qoliber\1", lambda m: m[1] + 'nebula' + m[1], text)
    text = re.sub(r'vendor/qoliber(?=[\"\'/])', 'vendor/nebula', text)
    text = re.sub(r"(['\"])Qoliber\1", lambda m: m[1] + 'Nebula' + m[1], text)
    text = re.sub(r"(?<![A-Za-z0-9_/\\])Qoliber_(?=[A-Z])", 'Nebula_', text)
    text = text.replace('\"NebulaCrudFixture\"', '\"CrudFixture\"').replace("'NebulaCrudFixture'", "'CrudFixture'")
    return text


def skip_problems(results, expected, asked=None):
    """Why a run's skips should fail it: a gate skipped that nobody expected to, or an expected
    skip that ran after all or no longer reports at all, so its entry is stale and would hide the
    next real skip.

    :param results: gate name -> PASS, PART, FAIL or SKIP, for the gates this run asked
    :param expected: gate name -> the reason it cannot run in CI
    :param asked: the gate names this run was limited to, or None for every gate
    :returns: one line per problem, empty when the skips are exactly the expected ones
    """
    problems = []
    for name in sorted(expected):
        if name not in results and (asked is None or name in asked):
            problems.append(f'{name} reported nothing, but dev-tools/expected-skips.json still lists it; remove the entry.')
    for name, status in sorted(results.items()):
        if status == 'SKIP' and name not in expected:
            problems.append(f'{name} skipped, and dev-tools/expected-skips.json does not expect it to.')
        if status != 'SKIP' and name in expected:
            problems.append(f'{name} ran ({status}) but dev-tools/expected-skips.json still expects a skip; remove the entry.')
    return problems


def partial_problems(results):
    """One line per gate that answered only partially.

    A PART is a gate that could not read the sibling repositories. Where the job checks them out,
    that is a broken checkout rather than a known limit, and nebula-gates itself exits 0 on it.

    :param results: gate name -> PASS, PART, FAIL or SKIP
    :returns: one line per partial gate, empty when none was partial
    """
    return [
        f'{name} answered only partially (PART), although the sibling repositories are checked out beside this one.'
        for name, status in sorted(results.items()) if status == 'PART'
    ]


def run_strict(entry, args, fail_on_partial=False):
    """Run the gates, echo their output, and fail on any skip the repository has not declared.

    :param entry: the adapted nebula-gates entry point
    :param args: gate names and flags passed through
    :param fail_on_partial: also fail on any PART result
    :returns: the exit status for the step
    """
    process = subprocess.Popen([str(entry), *args], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    results = {}
    for line in process.stdout:
        sys.stdout.write(line)
        match = RESULT_LINE.match(ANSI.sub('', line))
        if match:
            results[match[2]] = match[1]
    status = process.wait()

    expected = {name: entry['reason'] for name, entry in json.loads(EXPECTED_SKIPS.read_text()).items()}
    asked = [a for a in args if not a.startswith('-')] or None
    problems = skip_problems(results, expected, asked)
    if fail_on_partial:
        problems += partial_problems(results)
    for problem in problems:
        print(f'::error::{problem}', flush=True)
    if not results:
        print('::error::no gate reported a result, so nothing was checked.', flush=True)
        return 1
    return 1 if problems else status


def main():
    if not SHARED.is_dir():
        raise SystemExit('Missing pinned dev-tools package. Install dev-tools before running the gates.')
    scratch = Path(tempfile.mkdtemp(prefix='nebula-gates-')) / 'dev-tools'
    shutil.copytree(SHARED, scratch, ignore=shutil.ignore_patterns('.git', 'vendor', 'node_modules', '__pycache__'))
    changed = 0
    for file in scratch.rglob('*'):
        if not file.is_file():
            continue
        try:
            original = file.read_text()
        except UnicodeDecodeError:
            continue
        adapted = adapt(original)
        if adapted != original:
            file.write_text(adapted)
            changed += 1
    entry = scratch / 'bin/nebula-gates'
    if not entry.is_file():
        raise SystemExit('Pinned tooling has no bin/nebula-gates entry point; update the adapter explicitly.')
    print(f'Running the pinned shared gates with {changed} namespace/contract adaptations (cached source unchanged).', flush=True)
    os.chdir(ROOT)
    args = sys.argv[1:]
    if STRICT_FLAG in args:
        rest = [a for a in args if a not in (STRICT_FLAG, PARTIAL_FLAG)]
        sys.exit(run_strict(entry, rest, fail_on_partial=PARTIAL_FLAG in args))
    if PARTIAL_FLAG in args:
        raise SystemExit(f'{PARTIAL_FLAG} only works together with {STRICT_FLAG}.')
    os.execv(str(entry), [str(entry), *args])


if __name__ == '__main__':
    main()

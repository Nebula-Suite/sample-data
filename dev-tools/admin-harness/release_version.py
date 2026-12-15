"""The release a consumer intends to ship, read from its own root manifest."""
import json
from pathlib import Path


def intended_release(root):
    """Return `extra.nebula-release` of the consumer's root composer.json.

    @param root: Path of the consumer checkout.
    @returns: The release string, for example "1.4.0".
    """
    config = json.loads((Path(root) / 'composer.json').read_text())
    release = config.get('extra', {}).get('nebula-release')
    if not isinstance(release, str) or not release:
        raise RuntimeError(f'{Path(root) / "composer.json"}: extra.nebula-release is not declared')
    return release


def release_problems(manifest, config, intended, tag=None):
    """List the ways one package manifest disagrees with the intended release or the release tag.

    @param manifest: Manifest path, used in messages.
    @param config: Decoded composer.json of the package.
    @param intended: The release from intended_release().
    @param tag: The tag a release run is about to cut, or None.
    @returns: A list of problem strings, empty when the manifest agrees.
    """
    problems = []
    declared = config.get('extra', {}).get('nebula-release')
    if tag is not None:
        if declared != tag:
            problems.append(f'{manifest}: intended release does not match tag {tag}')
        if 'version' in config and config['version'] != tag:
            problems.append(f'{manifest}: version {config["version"]} does not match release tag {tag}')
    if declared != intended:
        problems.append(f'{manifest}: wrong release {declared}, the root manifest intends {intended}')
    return problems

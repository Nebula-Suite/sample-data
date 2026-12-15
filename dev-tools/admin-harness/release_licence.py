"""The licence a release package declares, and the LICENSE.md text that must go with it."""

OPEN_SOURCE = ['OSL-3.0', 'AFL-3.0']
OPEN_SOURCE_NAMES = (('OSL-3.0', 'OSL 3.0'), ('AFL-3.0', 'AFL 3.0'))
OPEN_SOURCE_REPOSITORIES = ('nebula/admin',)


def licence_problems(declared, text, ncl_text, repository):
    """Why a package's composer licence and LICENSE.md disagree, empty when they agree.

    `proprietary` takes the Nebula Community License text. The repositories listed in
    OPEN_SOURCE_REPOSITORIES are free and open source under the dual OSL-3.0 and AFL-3.0
    licences: composer must declare exactly that pair, and LICENSE.md must name both, as the SPDX id or the spaced name.

    :param declared: the composer `license` value
    :param text: the package LICENSE.md content, stripped
    :param ncl_text: the Nebula Community License text, stripped
    :param repository: the root composer package name of the repository being checked
    :returns: one message per problem
    """
    if repository in OPEN_SOURCE_REPOSITORIES:
        problems = []
        if declared != OPEN_SOURCE:
            problems.append('composer license must be exactly ["OSL-3.0", "AFL-3.0"]')
        if not all(any(name in text for name in names) for names in OPEN_SOURCE_NAMES):
            problems.append('LICENSE.md must name both the OSL-3.0 and AFL-3.0 licences (as "OSL 3.0" or "OSL-3.0", and "AFL 3.0" or "AFL-3.0")')
        return problems
    problems = []
    if declared != 'proprietary':
        problems.append('composer license must be proprietary')
    if text != ncl_text:
        problems.append('LICENSE.md must match the Nebula Community License text')
    return problems

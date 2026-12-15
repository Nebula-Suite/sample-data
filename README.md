# Nebula-Suite/sample-data

The Nebula Free sample shop, Brandt Supply, and the seed engine it is built on, in one repository. Every package lives under `src/` and is published to its own read-only mirror, from where Composer installs it. Open issues and pull requests here, not on the mirrors.

## Packages

| Directory | Composer name | Magento module | Mirror |
|---|---|---|---|
| [`src/nebula-sample-meta`](src/nebula-sample-meta) | `nebula/sample` | none (metapackage) | [Nebula-Suite/nebula-sample-meta](https://github.com/Nebula-Suite/nebula-sample-meta) |
| [`src/nebula-sample-theme`](src/nebula-sample-theme) | `nebula/sample-theme` | `Nebula_SampleTheme` | [Nebula-Suite/nebula-sample-theme](https://github.com/Nebula-Suite/nebula-sample-theme) |
| [`src/nebula-sample-data`](src/nebula-sample-data) | `nebula/sample-data` | `Nebula_SampleData` | [Nebula-Suite/nebula-sample-data](https://github.com/Nebula-Suite/nebula-sample-data) |
| [`src/magento2-seed`](src/magento2-seed) | `nebula/magento2-seed` | `Nebula_Seed` | [Nebula-Suite/magento2-seed](https://github.com/Nebula-Suite/magento2-seed) |

`nebula/sample` requires the theme and the data. `nebula/sample-data` holds the Brandt Supply profile, its content set (`src/nebula-sample-data/content`, plain files) and the `nebula:sample-data:*` commands. `nebula/magento2-seed` is the profile-driven generator underneath.

## Install the sample in a shop

```bash
composer require nebula/sample
bin/magento setup:upgrade
bin/magento nebula:sample-data:deploy
bin/magento nebula:sample-data:verify
```

`setup:upgrade` does not add the sample data; `nebula:sample-data:deploy` does, and is safe to run again. `nebula:sample-data:remove` takes out exactly what the sample created. The full guide is in [`docs/`](docs/developer/getting-started/install.md).

## Develop

* Work from a clone wired into a shop as a Composer path repository over `src/*`, as described in [Work on the sample itself](docs/developer/getting-started/contributing.md).
* Before a pull request, run:

  ```bash
  bash dev-tools/gates.sh          # PHP lint, JSON, no Pro requires, content and images, translations
  python3 dev-tools/check-splits.py # split map matches src/, READMEs, no links or workflows in a package
  composer update && vendor/bin/phpunit   # Nebula_SampleData unit tests (root dev harness)
  ```

  The seed has its own suite: `cd src/magento2-seed`, add the Mage-OS mirror (`composer config repositories.mage-os composer https://mirror.mage-os.org/`), then `composer update && vendor/bin/phpunit`.
* The root `composer.json` is a development harness only (magento/framework and PHPUnit, from the Mage-OS mirror). It is not a package and is not published.
* CI (`.github/workflows/ci.yml`) runs the gates on PHP 8.3 to 8.5, both unit suites, and a full Magento install that exercises deploy, refresh, skip, remove and an upgrade from an older sample (`dev-tools/ci-install.sh`).

## Splits

`dev-tools/splits.json` lists each `src/<dir>` and its mirror `Nebula-Suite/<dir>`. On every push to `main` and every tag, `.github/workflows/split.yml` calls the shared engine in `Nebula-Suite/nebula-dev-tools`, which runs `git subtree split --prefix src/<dir>` and fast-forwards the mirror's `main` (it never force-pushes). This repository therefore carries each mirror's full history, merged in with `git subtree add`. Every package README must link `github.com/Nebula-Suite/sample-data/tree/main/src/<dir>`, and no package may contain symlinks or `.github/workflows`; `dev-tools/check-splits.py` checks all of that before the engine does.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Qoliber and Siteation. See [LICENSE](LICENSE).

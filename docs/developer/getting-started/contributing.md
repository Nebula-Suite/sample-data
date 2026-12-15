---
title: Work on the sample itself
description: "Use a clone of sample-data as a Composer path repository, and run the repository gates and unit tests."
template: task
edition: free
sidebar:
  order: 3
related:
  - /sample/developer/getting-started/commands/
  - /sample/developer/content/content-set/
  - /sample/developer/theming/sample-skin/
---

Work on the sample itself from a clone of `Nebula-Suite/sample-data`, wired into a Magento shop as a Composer path repository. Every package lives under `src/`, the seed engine `nebula/magento2-seed` included, so the shop then resolves `nebula/sample` and the seed as `dev-main` from the clone. Each `src/<dir>` is published to its read-only mirror `Nebula-Suite/<dir>`; open issues and pull requests in `Nebula-Suite/sample-data`.

<section class="panel">

## Before you start

* A Magento shop with Nebula Free to work against.
* A place for the clone outside the shop root, for example `~/src/sample-data`. A clone or worktree inside the root gets picked up by Composer path globs, which breaks resolution.

</section>

<section class="panel">

## Set it up

1. Clone `Nebula-Suite/sample-data` into that place.
2. From the Magento root, point Composer at the clone's packages, then require the sample and deploy it. Adjust the path to where the clone lives.

   ```bash
   composer config repositories.nebula-sample-data path "$HOME/src/sample-data/src/*"
   composer require nebula/sample nebula/magento2-seed:@dev
   bin/magento setup:upgrade
   bin/magento nebula:sample-data:deploy
   ```

   The seed resolves from the clone as its `dev-main` branch alias (1.1.x-dev), hence `@dev` for it.

3. Before you open a pull request, run from the clone:

   ```bash
   bash dev-tools/gates.sh
   python3 dev-tools/check-splits.py
   composer update && vendor/bin/phpunit
   ```

   The last line is the root development harness: it runs the `Nebula_SampleData` unit tests. The seed engine has its own suite in `src/magento2-seed` (`composer update && vendor/bin/phpunit` there, with the Mage-OS mirror configured as in CI).

</section>

---
title: Troubleshooting
description: "Errors when you install, upgrade or verify the sample, with the cause and the fix for each."
template: troubleshooting
edition: free
sidebar:
  order: 4
related:
  - /sample/developer/getting-started/install/
  - /sample/developer/getting-started/commands/
---

Each entry below starts from the message or symptom you see when you install, upgrade or verify the sample.

<section class="panel">

## Require aborts with "Higher matching version ... found in packagist.org than ... in private mirror"

On a project that uses the Mage-OS mirror (`https://mirror.mage-os.org/`), the require can stop with:

```
Higher matching version 42 of magento/magento-coding-standard found in packagist.org than 41 in private mirror.mage-os.org
```

**Cause:** Magento's `magento/composer-dependency-version-audit-plugin` treats a newer version on Packagist than on the mirror as a package takeover and aborts. It applies only when the project resolves Magento packages from a mirror that lags Packagist. Setting `allow-plugins.magento/composer-dependency-version-audit-plugin` to `false` does not stop it.

**Fix:** Skip plugins for the require:

```bash
composer require --no-plugins nebula/sample
```

`--no-plugins` skips every Composer plugin for that run, not only the audit plugin. That includes Magento's own installer plugin (`magento/magento-composer-installer`), which deploys packages that rely on it. The sample packages register through `registration.php` and should not need it. The end to end run used a plain `composer require nebula/sample` without the flag. Only the CI script uses `--no-plugins`, to get past the mirror version audit. Do not use the flag for a require that pulls in other Magento packages. Run any further `composer require` for the sample packages the same way. Other Composer commands keep their plugins.

</section>

<section class="panel">

## `setup:upgrade` finished but the shop has no sample data

**Cause:** `setup:upgrade` does not install the sample. Up to 1.1 it did; now the setup only prints a hint.

**Fix:** Deploy it:

```bash
bin/magento nebula:sample-data:deploy
```

</section>

<section class="panel">

## `nebula:sample-data:deploy` stops with "Sample data was not deployed"

**Cause:** A module the sample writes through (`Magento_Cms`, `Nebula_Seed`, `Nebula_LandingPage`, `Nebula_ProductLabel`) is disabled, the sample profile is invalid, or another seed run holds the profile. Nothing was written.

**Fix:** Do what the message says, for example enable the module and run the setup, then deploy again:

```bash
bin/magento module:enable Nebula_LandingPage
bin/magento setup:upgrade
bin/magento nebula:sample-data:deploy
```

When the message is "Sample data deploy failed" instead, the deploy stopped part way. Fix the cause it names (add `-v` for the stack trace) and deploy again, which keeps the rows already written, or run `bin/magento nebula:sample-data:remove` to take them out.

</section>

<section class="panel">

## `setup:upgrade` stops on a `Siteation\Seed` class after an update

**Cause:** The seed engine moved from `siteation/magento2-seed` to `nebula/magento2-seed`, and the generated interceptors and factories from before the update still reference the old `Siteation\Seed` classes.

**Fix:** Clear the generated code, then run the setup again. Seeded rows are kept. Do not remove the sample and install it again to get past the error. The full update is on [Install the sample](/sample/developer/getting-started/install/#upgrade-a-shop-that-already-has-the-sample).

```bash
rm -rf generated/code generated/metadata
bin/magento setup:upgrade
```

</section>

<section class="panel">

## `nebula:sample-data:verify` fails on the store views

**Cause:** The five extra store views are created on a fresh install only. A shop that had the sample before they were added keeps its single view, `setup:upgrade` does not add them, and verify expects them.

**Fix:** Remove the sample and install it again. Remove deletes the views and every translated row with them, so do this only on a shop where the sample data is all there is.

```bash
bin/magento nebula:sample-data:remove
bin/magento nebula:sample-data:deploy
```

See [Store views and languages](/sample/developer/content/store-views/).

</section>

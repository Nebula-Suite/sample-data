---
title: Install the sample
description: "Require nebula/sample, run setup:upgrade, deploy the data, and update a shop that already has the sample."
template: task
edition: free
sidebar:
  order: 1
related:
  - /sample/developer/getting-started/commands/
  - /sample/developer/getting-started/troubleshooting/
  - /developer/install/
  - /packages/
---

The sample turns a clean Magento with Nebula Free into a small shop for a fictional construction supplier, Brandt Supply. It adds a catalog, customers with orders, content, product labels and landing pages, so every free admin feature has something to show.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#install">Install</a></h3>
<p class="card-body">Require the package, run the setup, deploy the data and check the result.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#upgrade-a-shop-that-already-has-the-sample">Upgrade a shop that already has the sample</a></h3>
<p class="card-body">Update in place after the seed engine rename.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#built-with">Built with</a></h3>
<p class="card-body">The two free StoreInfo modules the sample requires.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## Before you start

* A clean Magento 2.4.9 on PHP 8.3, 8.4 or 8.5, with the Nebula admin and storefront installed as on [Install](/developer/install/). `nebula/suite` already includes the sample, so this page is for a shop that requires the packages one by one.
* Until the packages are on Packagist, a path repository over a clone of this repository, as on [Work on the sample itself](/sample/developer/getting-started/contributing/).
* A shop with no real customers or orders. The sample adds its own, and its privacy, cookie and terms pages are sample text.
* Shell access to the Magento root, with Composer.

<section class="panel">

## Install

1. From your Magento root, require the package:

   ```bash
   composer require nebula/sample
   ```

2. Run the setup. This registers the modules and adds no sample data; it ends with a hint to run the deploy command.

   ```bash
   bin/magento setup:upgrade
   ```

3. Deploy the data. Expect a few minutes: about 190 orders go through the normal quote to order path, then the indexes and the report statistics are rebuilt. If a module the sample needs is disabled, or the profile is invalid, the command stops with an error that says what to fix and writes nothing.

   ```bash
   bin/magento nebula:sample-data:deploy
   ```

4. Check the result. `nebula:sample-data:verify` compares row counts with what the sample should have created and exits non zero when one is off.

   ```bash
   bin/magento nebula:sample-data:verify
   ```

If the require stops with a "takeover" error, see [Troubleshooting](/sample/developer/getting-started/troubleshooting/).

`nebula/sample` is a metapackage. It requires `nebula/sample-data` and `nebula/sample-theme`, and the seed engine `nebula/magento2-seed`. The footer links and the top bar come from two public modules, `siteation/magento2-storeinfo-menus` and `siteation/magento2-storeinfo-usps`, which `nebula/sample-data` requires and Packagist resolves.

Every later `setup:upgrade` refreshes the sample pages and blocks nobody edited and names the edited ones it keeps. To turn that off, see [Skip the refresh on upgrade](/sample/developer/getting-started/commands/#skip-the-refresh-on-upgrade).

Up to 1.1 the sample installed itself during `setup:upgrade`. A shop that has it keeps it; nothing changes there.

</section>

<section class="panel">

## Upgrade a shop that already has the sample

<p class="panel-meta"><span class="tag">Existing sample</span><span class="tag">Run from the Magento root</span></p>

The seed engine moved from `siteation/magento2-seed` to `nebula/magento2-seed` (module `Siteation_Seed` became `Nebula_Seed`). A shop that installed the sample before the rename must update in place, not reinstall. Run from the Magento root:

<p><button type="button" class="btn" commandfor="sample-install-upgrade" command="show-modal" aria-haspopup="dialog" aria-label="Show the steps: Update in place">Show the steps</button></p>

<dialog id="sample-install-upgrade" class="doc-dialog" aria-labelledby="sample-install-upgrade-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="sample-install-upgrade-title">Update in place</h2>
<button type="button" class="btn" commandfor="sample-install-upgrade" command="close">Close</button>
</div>
<div class="doc-dialog-body">

1. Update the packages:

   ```bash
   composer update nebula/sample nebula/sample-data nebula/magento2-seed
   ```

2. Clear the generated code before `setup:upgrade`. The old interceptors and factories still reference `Siteation\Seed` classes, and `setup:upgrade` stops on them:

   ```bash
   rm -rf generated/code generated/metadata
   bin/magento setup:upgrade
   ```

</div>
</dialog>

Seeded rows are kept: the seed module migrates its table and flags, so teardown and reseed still find what the old module created. Do not remove the sample and install it again to get past the error.

</section>

<section class="panel">

## Built with

The sample always includes two free, open source Siteation StoreInfo modules (MIT licence):

* [siteation/magento2-storeinfo-usps](https://github.com/Siteation/magento2-storeinfo-usps) drives the USPs in the top bar.
* [siteation/magento2-storeinfo-menus](https://github.com/Siteation/magento2-storeinfo-menus) drives the footer menus.

`nebula/sample-data` requires both, and Packagist resolves them.

</section>

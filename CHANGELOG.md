# Changelog

All notable changes to the sample packages (`nebula/sample`, `nebula/sample-data`, `nebula/sample-theme`) are documented here. The format is based on Keep a Changelog, and this project adheres to Semantic Versioning. The three packages share one version. The seed engine `nebula/magento2-seed` keeps its own version and changelog in `src/magento2-seed/CHANGELOG.md`.

## Unreleased

### Fixed

* Boxed tiles in the sample theme show the colour chosen on the tile, row or column. The theme painted them white again, which left light text on a white tile. The small label above the title follows the chosen colour too and is no longer faded.
* The sample theme no longer lifts the header logo's width limit. A wide logo now keeps the storefront theme's caps instead of running under the header icons on phones.

### Changed

* The button styles also accept the flat class names (`nebula-btn-primary` next to `nebula-btn--primary`, and the same for the other variants). The old names keep working.
* The source moved to `Nebula-Suite/sample-data`. `nebula-sample` and the standalone `magento2-seed` repository are consolidated into it: every package lives under `src/<mirror>` and is still published to its read-only mirror (`nebula-sample-meta`, `nebula-sample-theme`, `nebula-sample-data`, and now `magento2-seed`), with each mirror's history carried over.
* The content set is plain files in `src/nebula-sample-data/content`. There is no root `content/` and no link, so the mirror is a plain subtree split.
* `setup:upgrade` no longer installs the sample. Run `bin/magento nebula:sample-data:deploy` after it. The `InstallSample` data patch stays but only prints that hint. Its revert removes the sample only when it is installed. Shops that already have the sample keep it and are not affected.
* The commands are `nebula:sample-data:deploy`, `nebula:sample-data:remove` and `nebula:sample-data:verify` (with `--report`). The old names `nebula:sample:install`, `nebula:sample:remove` and `nebula:sample:verify` still work as aliases.
* `NEBULA_SAMPLE_SKIP=1` and `nebula_sample/general/skip` now only stop the refresh of unedited sample content on `setup:upgrade`. Deploy and remove ignore them.

### Added

* Deploy checks that the modules it writes through are enabled, and that the profile loads and is valid, before it writes anything. It stops with an error that says what to fix. A failure part way names the cause and how to resume or remove.
* Unit tests for `Nebula_SampleData`, run from a root development harness. CI also runs the `magento2-seed` unit suite and validation that its standalone CI ran.

### Fixed

* The sample order, invoice, shipment and credit memo emails pass database ids to their item blocks, so the products show again on Magento 2.4.9. The shipment email also shows the tracking numbers its text refers to.
* A deploy no longer overwrites the body of a sample email template that was edited. It updates a body only when it is still one the sample shipped, and names the template it leaves alone.
* The deploy and remove commands get the installer through a proxy again, so other `bin/magento` commands do not build it.
* The sample theme sizes only the shop logo. Menu pictures in the header keep their own ratio on desktop and in the mobile menu.

## 1.1.0

29 changes since 1.0.0.

### Changed (renames)

* The sample follows the Nebula Storefront names. `nebula/sample` requires `nebula/magento2-storefront-stack` and `nebula/module-product-label-storefront` (were `nebula/magento2-nft-stack` and `nebula/module-product-label-nft`). `nebula/sample-theme` requires `nebula/magento2-storefront-core` ^1.0.
* `nebula/sample-data` requires `nebula/magento2-seed` ^1.1 (was `siteation/magento2-seed`). The seed migrates old shops on `setup:upgrade`, see the seed README.
* The module, config and theme names in code and docs use the storefront names.
* Language packs are bound to the current lines: `community-engineering/language-de_de` ~0.0.69, `nl_nl` ~0.0.67, `pl_pl` ~0.0.43.

### Added

* Sample search synonyms for timber terms.
* Bundle part photos for seven parts, and pictures on bundle parts.
* Related pages and page templates on the sample documentation.

### Fixed

* Orchard slider card button and sale label.
* Contact pages merged and Brandt store info filled.
* CI install ignores the predis and laminas-filter advisories.

### Improved

* Landing images recompressed with correct size and alt, Plex Mono preloaded.
* Home list links styled as buttons, grids moved to the core grid tokens.
* Documentation states the install prerequisites and links to the developer install page.
* `llms.txt` and the ARD manifest are on in the sample.

### Upgrading from 1.0.0

1.0.0 required packages that no longer exist. Install 1.1.0 together with `nebula/magento2-storefront-stack` and `nebula/magento2-seed`, then run `bin/magento setup:upgrade`.

## 1.0.0

First tagged version of the sample shop, theme and sample data.

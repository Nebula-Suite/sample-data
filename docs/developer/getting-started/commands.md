---
title: Commands and removal
description: "Deploy, remove and verify the sample data from the command line, keep setup:upgrade from refreshing it, and remove it again."
template: reference
edition: free
sidebar:
  order: 2
related:
  - /sample/developer/getting-started/install/
  - /sample/developer/getting-started/troubleshooting/
  - /sample/developer/getting-started/contributing/
---

The three sample commands, how to keep `setup:upgrade` from refreshing the sample, and how to remove the sample again.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#commands">Commands</a></h3>
<p class="card-body">Deploy, remove and verify.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#skip-the-refresh-on-upgrade">Skip the refresh on upgrade</a></h3>
<p class="card-body">Keep setup:upgrade away from the sample.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#remove">Remove</a></h3>
<p class="card-body">Take the data out, then the package.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#manual-checks">Manual checks</a></h3>
<p class="card-body">What cannot be seeded.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Commands

```bash
bin/magento nebula:sample-data:deploy
bin/magento nebula:sample-data:remove
bin/magento nebula:sample-data:verify [--report]
```

`setup:upgrade` does not install the sample. Deploy does, and it can be run again at any time. Rows that exist are kept, so a second run changes nothing. Remove deletes only what the sample created. Verify checks row counts against `etc/sample-verify.json` (orders per customer, order statuses, product types, labels, landing pages, store views, translated rows and so on) and exits non zero when one fails. `--report` also prints counts per entity type, order status and product type.

Deploy checks first that `Magento_Cms`, `Nebula_Seed`, `Nebula_LandingPage` and `Nebula_ProductLabel` are enabled and that the sample profile is valid. When one is not, it stops with an error that names the problem, before it writes anything. When it fails part way, the error names the cause. Fix it and deploy again, or take out what was written with remove.

Run the deploy command on a shop in production mode as well. It rebuilds the indexes itself.

The names used up to 1.1, `nebula:sample:install`, `nebula:sample:remove` and `nebula:sample:verify`, still work as aliases of the three commands.

</section>

<section class="panel">

## Skip the refresh on upgrade

On a shop that has the sample, every `setup:upgrade` refreshes the sample pages and blocks nobody edited. To leave the sample alone during an upgrade, set the environment variable `NEBULA_SAMPLE_SKIP=1` for that run, or set the config value `nebula_sample/general/skip` to `1` to skip it on every upgrade:

```bash
NEBULA_SAMPLE_SKIP=1 bin/magento setup:upgrade
bin/magento config:set nebula_sample/general/skip 1
```

The switches do nothing else. `setup:upgrade` never installs the sample, and deploy and remove do not read the switches.

</section>

<section class="panel">

## Remove

Remove the data first, then the package. Composer cannot undo data.

```bash
bin/magento nebula:sample-data:remove
composer remove nebula/sample
```

</section>

<section class="panel">

## Manual checks

Passkeys need a device and cannot be seeded.

</section>

---
title: Store views and languages
description: "The five extra store views the sample creates, their languages and skins, and how translations are kept in step with the English text."
template: reference
edition: free
sidebar:
  order: 1
related:
  - /sample/developer/content/content-set/
  - /sample/user/shop/store-views/
---

A new install adds five store views beside the default English one, in the same website and catalog:

| Code | Name | Language | Skin |
| --- | --- | --- | --- |
| nl | Nederlands | nl_NL | sample |
| de | Deutsch | de_DE | sample |
| pl | Polski | pl_PL | sample |
| harbour | Harbour | en_IE | sample-harbour (deep teal) |
| orchard | Orchard | en_IE | sample-orchard (plum) |

The Dutch, German and Polish views carry translated product names and descriptions, category names, filter labels and options, CMS pages and blocks, landing pages, product labels, footer menus and the store texts in the configuration. `nebula/sample` also requires the community-engineering language packs for those locales, so Magento's own interface text is translated too. A shop that requires only `nebula/sample-data` gets the translated content without the packs.

<section class="panel">

## Add the views to an older shop

<p class="panel-meta"><span class="tag">Removes sample data first</span></p>

The views are created on a fresh install only. A shop that had the sample before this release keeps its single view, and `setup:upgrade` does not add them. To get them there, remove the sample and install it again:

<p><button type="button" class="btn" commandfor="sample-views-reinstall" command="show-modal" aria-haspopup="dialog" aria-label="Show the steps: Remove and install again">Show the steps</button></p>

<dialog id="sample-views-reinstall" class="doc-dialog" aria-labelledby="sample-views-reinstall-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="sample-views-reinstall-title">Remove and install again</h2>
<button type="button" class="btn" commandfor="sample-views-reinstall" command="close">Close</button>
</div>
<div class="doc-dialog-body">

```bash
bin/magento nebula:sample-data:remove
bin/magento nebula:sample-data:deploy
```

</div>
</dialog>

Remove deletes the views and every translated row with them. `nebula:sample-data:verify` expects the views, so it fails on a shop that kept its single view.

</section>

<section class="panel">

## Keep translations in step

The translations live in `src/nebula-sample-data/content/i18n/<locale>.json`. Each entry records a hash of the English text it came from, and `php dev-tools/i18n.php check` (part of `dev-tools/gates.sh`) fails while an English text changed and its translation was not reviewed. `php dev-tools/i18n.php todo <locale>` lists those entries and `stamp <locale>` records the review.

</section>

Editors who only want the language list can read [Store views for merchants](/sample/user/shop/store-views/).

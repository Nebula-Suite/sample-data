---
title: The sample skin
description: "The nebula/sample-theme module: the sample skin, the two colour skins, tokens, variants and how to add a colour skin."
template: reference
edition: free
sidebar:
  order: 1
related:
  - /sample/developer/content/content-set/
  - /storefront/developer/architecture/theming/
---

The Brandt Supply skin for Nebula Storefront (formerly NFT) on Nebula Free. A Magento module that requires `nebula/magento2-storefront-core` only. No templates and no Tailwind utilities; layout XML only where the skin places a block or moves one.

## What it holds

* `view/frontend/skins/sample.json`, registered in `etc/di.xml` under the `skins` argument of the storefront skin registry. Skin key `sample`.
* `view/frontend/skins/sample-harbour.json` (deep teal) and `sample-orchard.json` (plum), the two colour skins. Same typography, variants and flags as `sample`; only the colour tokens differ. They are not flagged default, so a store view uses one only when `nebula_storefront/skin/active` names it at that scope.
* The construction look: orange primary, ink secondary, warm beige surfaces, condensed headings. Tokens, fonts, Free variant picks and layout flags. Every colour is a light/dark pair, with the dark halves taken from the default Pro palette.
* `view/frontend/web/css/module.css`, the construction skin rules scoped to `data-nft-skin|="sample"` (the key `sample` and every key that starts with `sample-`, so the colour skins keep all of it): header, department tiles, product cards, PDP, footer and the home sections.
* Search results put the breadcrumb in the content column below the title, as on construction. The storefront theme's own search layout places it above the title and theme files merge after module files, so `Observer/LateHandles.php` adds the `sample_search_breadcrumbs` handle after `catalogsearch_result_index` and that handle carries the move. The move is a kept block for the layout strip in `etc/di.xml`.
* Self hosted IBM Plex Sans, IBM Plex Mono and Barlow Condensed (700), with their OFL licences.
* `i18n/en_US.csv`, `en_GB.csv` and `en_IE.csv`: the product page "More Information" tab reads "Specifications", as on construction. It applies to the whole store view.

## Activation

The manifest is flagged `"default": true` with `"order": 5`, below the shipped default skin (10). A store view with no stored `nebula_storefront/skin/active` uses this skin with no config write. A store view where someone picked a skin keeps that choice. On the test shop, `module:enable` plus `setup:upgrade` was enough; no extra cache clean was needed.

## Colour skins

The rules in `module.css` carry no brand colour of their own. Every brand colour reaches them through a token that the skin manifest sets, so a colour skin recolours the whole storefront from its manifest alone.

| Token | Role |
| --- | --- |
| `--color-primary`, `--color-on-primary` | Buttons, links, focus rings and the newsletter band |
| `--construction-ink` | Announcement bar, footer and the overlay over category images |
| `--construction-chalk` | Text on ink |
| `--construction-ink-muted`, `--construction-ink-line` | Secondary text and rules on ink |
| `--construction-rust-text` | Tip links and the department accent |
| `--construction-nav-highlight` | Highlighted navigation link text |
| `--construction-bay-paper` | Paper behind the category hero image |

To add a colour skin, copy `sample.json`, change `key`, `label` and `order`, override the colour tokens above plus `--card-brand-color` and the chip, topbar and footer link colours, and register it in `etc/di.xml`. Check every text pair at 4.5:1 and every large text and UI pair at 3:1, in light and dark.

| Key | Primary (light / dark) | Ink |
| --- | --- | --- |
| `sample` | `#f87536` | `#242824` |
| `sample-harbour` | `#0f766e` / `#2dd4bf` | `#12302f` |
| `sample-orchard` | `#6b2161` / `#e9a3dc` | `#2b1530` |

## Free variants only

| Slot | Pick |
| --- | --- |
| header | classic |
| menu | inline |
| footer | columns |
| card | framed |
| gallery | thumbs-below |
| pdp-details | tabs |

Flags: `subcats: chips`, `product-media: packshot`, `category-card: row`, `footer-columns-layout: inline`.

A Pro variant key would not fail; it falls back to the registry default on Free, so the skin names none.

## Refreshing the fonts

Run `bin/magento nebula:storefront:skin-fonts:download sample --force` in a shop where the module is installed. It rewrites the files in `view/frontend/web/fonts` and the marked block in `module.css`.

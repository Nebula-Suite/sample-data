---
title: The sample content set
description: "Every file in the content folder, which admin feature it shows, and the naming conventions."
template: reference
edition: free
sidebar:
  order: 3
related:
  - /sample/developer/content/store-views/
  - /sample/developer/content/where-text-comes-from/
  - /sample/developer/theming/sample-skin/
---

Original copy for a fictional construction supplier, Brandt Supply. Engine neutral data files (JSON and HTML). No Magento code, no data patches, no image files. Catalog structure and specs come from the Construction demo (Siteation/nebula-demos, packages/demo-data-construction). Image slots (`media/slots.json`) and catalog image keys point at Construction source paths; no image binaries live in `content/`. The set lives in `src/nebula-sample-data/content/`. The package ships resized copies of those images in its assets folder (see dev-tools/build-images.py). Product names and all copy are original.

Content is plain HTML, written for Nebula Free: no builder output, no Pro features.

<section class="panel">

## Index

| File | Contents | Admin feature shown |
| --- | --- | --- |
| cms/pages.json | 8 page definitions (sample-home, about, privacy, cookies, returns, terms, delivery, sample-no-route; config points the home and 404 page at the sample ones) | Content, Pages (Quill editor) |
| cms/pages/*.html | Page bodies | Content, Pages |
| cms/blocks.json | 13 block definitions | Content, Blocks |
| cms/blocks/banner-*.html | Home banners and a promo strip | Blocks as marketing banners |
| cms/blocks/usp.html | Four selling points | Blocks as storefront USP |
| cms/blocks/footer-*.html | Footer link columns and contact | Blocks in the footer |
| cms/blocks/newsletter.html | Newsletter pitch | Blocks next to Marketing, Newsletter |
| cms/blocks/cookie-notice.html | Cookie notice | Blocks with a link to the cookie page |
| cms/blocks/category-*.html | Intro text for the 5 categories | Category description blocks |
| email/templates.json | 6 transactional overrides and the default templates they replace | Marketing, Email Templates (free editor) |
| email/*.html | Email bodies (new order, invoice, shipment, credit memo, welcome, password reset) | Email Templates |
| landing-pages/landing-pages.json | 3 landing pages, one disabled | Content, Landing Pages (free: HTML only) |
| landing-pages/*.html | Landing page bodies | Landing Pages |
| labels/labels.json | 4 product labels: Bestseller (manual), New, Sale (20% minimum discount), Out of stock | Catalog, Product Labels |
| seo/url-rewrites.json | 3 custom URL rewrites (two permanent, one temporary) on every sample store view | Marketing, SEO and Search, URL Rewrites |
| media/slots.json | 10 image slots with size, alt text, where each is used and the source image it reuses | Content, Media library |
| catalog/categories.json | 5 top categories, 18 subcategories, with source keys and images | Catalog, Categories |
| catalog/products.json | 217 products (184 simple, 14 configurable, 11 bundle, 7 grouped, 1 virtual) plus 99 configurable children and bundle or grouped members, each with its source SKU, source image paths and filterable details | Catalog, Products |
| catalog/details.json | 20 filterable product details (pack weight, project area, finish and so on) with their options, in sidebar order; each leaf category uses six or seven | Stores, Attributes |
| i18n/&lt;locale&gt;.json | Dutch, German and Polish text for every translatable string, keyed like the English source, with the hash of the English text each one was made from. Glossaries and the Dutch review notes sit next to them | Store views per language |
| catalog/showcase.json | Which products carry each label, the hand sorted category and the products each landing page features | Product Labels, Landing Pages, Merchandiser |

</section>

<section class="panel">

## Conventions

* Pages and blocks are matched by identifier. Landing pages are matched by url_key.
* Block identifiers start with sample-, so they never clash with merchant content.
* Image references in HTML use /media/sample/&lt;slot&gt;.webp. media/slots.json maps each slot to its source image (pub/media relative). Product images are the Magento import paths from the source products.csv. The files live in the Construction media archive (release media-construction-d2daa65d24ec in Siteation/nebula-demos); how they ship is the data package's choice.
* Slots marked alt_check had their alt text written before the image was picked; check it against the image.
* Products: 10 simple items per subcategory plus the configurable, bundle and grouped products the source has there. Per top category: Building Materials 37, Tools and Workshop 72, Paint and Decorating 36, Electrical and Lighting 36, Garden and Site 36. The virtual product (site delivery booking) has no source.
* Sale label products get a special price 25% under price; one product has qty 0 for the out of stock label; products marked new need a news from date set at load time.
* Email variables use the common double brace syntax. Header and footer come from the design configuration.
* Category url keys (building-materials, tools-workshop, paint-decorating, electrical-lighting, garden-site) match the source. Subcategory links use the path form, such as /tools-workshop/hand-tools.html.
* Privacy, cookies and terms are marked as sample text and are not legal advice.
* Prices in shipping.html are sample numbers without a currency.

</section>

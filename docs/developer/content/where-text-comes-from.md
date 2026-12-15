---
title: Where the sample text comes from
description: "The content folder, how the package reads it, and how images ship."
template: concept
edition: free
sidebar:
  order: 2
related:
  - /sample/developer/content/content-set/
  - /sample/developer/getting-started/contributing/
---

All copy, the catalog selection, labels, landing pages and email bodies live in `src/nebula-sample-data/content/`, as plain files inside the package. Image references in `content/` are Construction source paths. The package ships those images as WebP in `src/nebula-sample-data/assets` (two per product plus the slot images), rebuilt with `dev-tools/build-images.py` from the Construction media archive. Nothing is downloaded.

There is no link and no copy step: the read-only mirror `Nebula-Suite/nebula-sample-data` carries the same files.

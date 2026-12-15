# nebula/sample

Metapackage for the Nebula Free sample shop. One `composer require` pulls in the Brandt Supply theme (`nebula/sample-theme`) and the demo data (`nebula/sample-data`). `setup:upgrade` does not add the data; the deploy command does.

```bash
composer require nebula/sample
bin/magento setup:upgrade
bin/magento nebula:sample-data:deploy
bin/magento cache:clean
```

> Read-only mirror of [sample-data/src/nebula-sample-meta](https://github.com/Nebula-Suite/sample-data/tree/main/src/nebula-sample-meta). Open issues and pull requests there. Documentation lives in that repository under [`docs/`](https://github.com/Nebula-Suite/sample-data/tree/main/docs).

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Qoliber and Siteation. See [LICENSE](LICENSE).

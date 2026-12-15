# nebula/sample

Metapackage for the Nebula Free sample shop. One `composer require` pulls in the Brandt Supply theme (`nebula/sample-theme`) and the demo data (`nebula/sample-data`).

```bash
composer require nebula/sample
bin/magento setup:upgrade
bin/magento cache:clean
```

This repository is a read-only mirror. Edit the package in the source: [Nebula-Suite/nebula-sample](https://github.com/Nebula-Suite/nebula-sample/tree/main/packages/sample). Documentation lives in the source repository under `docs/`.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Qoliber and Siteation. See [LICENSE](LICENSE).

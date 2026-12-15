# nebula/sample-data

Brandt Supply sample data for Nebula Free: a `magento2-seed` profile, labels, landing pages and the deploy, verify and remove commands. The engine neutral content set (text, catalog selection and media slots) is shipped inside the package as `content/`.

> Read-only mirror of [sample-data/src/nebula-sample-data](https://github.com/Nebula-Suite/sample-data/tree/main/src/nebula-sample-data). Open issues and pull requests there.

## Commands

```bash
bin/magento nebula:sample-data:deploy            # add the sample; safe to run again
bin/magento nebula:sample-data:verify [--report] # check it against etc/sample-verify.json
bin/magento nebula:sample-data:remove            # take out exactly what the sample created
```

`setup:upgrade` does not install the sample. On a shop that has it, `setup:upgrade` refreshes the sample pages and blocks nobody edited; `NEBULA_SAMPLE_SKIP=1` or the config value `nebula_sample/general/skip` turns that refresh off. The 1.1 names `nebula:sample:install`, `nebula:sample:remove` and `nebula:sample:verify` still work as aliases.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Qoliber and Siteation. See [LICENSE](LICENSE).

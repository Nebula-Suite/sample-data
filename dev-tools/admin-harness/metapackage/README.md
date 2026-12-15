# Nebula Admin

`nebula/admin` installs the Nebula admin theme and all 25 Admin modules for Magento Open Source and compatible MageOS installations.

## Installation

After the complete `1.4.0` release is available in your licensed Composer repository:

```sh
composer config repositories.nebula composer <repository-url>
composer require nebula/admin:^1.0
php bin/magento setup:upgrade
php bin/magento nebula:deploy:compile
php bin/magento setup:static-content:deploy -f --area adminhtml --theme Nebula/backend en_US
php bin/magento cache:clean
```

Configure repository authentication separately; never commit credentials. Keep stable Composer dependencies and commit your application's lockfile. Use your store's enabled locales for static deployment. Compiled CSS and JavaScript ship with the theme; Node is not required to install it.

## Compatibility and scope

- PHP 8.3, 8.4 and 8.5, subject to your Magento/MageOS platform's support matrix.
- `magento/framework ~103.0.9`: the Magento 2.4.9 framework line, or compatible MageOS.
- Multiblog is a separate product and is not a dependency.
- UI Bridge is installed, with conversion disabled by default until enabled in configuration. Verify each extension's supported behavior before enabling conversion.
- Development fixtures are excluded.

This metapackage contains no application files. Composer installs each module and the backend theme from its own package. Existing development installations should switch their root requirement from `nebula/admin-theme` to `nebula/admin`; the new metapackage replaces the former name at the same version. Old Qoliber module packages cannot be installed alongside their renamed counterparts.

## Licence and source

Nebula Admin is free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses (see [LICENSE.md](LICENSE.md)). Composer's `license` field is `["OSL-3.0", "AFL-3.0"]`. Original author and third-party notices remain intact.

Package repositories: https://github.com/Nebula-Suite

This repository is a generated release mirror. Make implementation changes in the Admin source repository, then regenerate the mirrors. Stable release tags are immutable.

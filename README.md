# Laravel SEP Central PC-POS

Laravel SEP Central PC-POS is an unofficial Laravel SDK intended to help Laravel applications integrate with SEP Central PC-POS services.

The package currently provides Laravel integration and a publishable configuration foundation. Transaction operations are not part of the current public API.

## Disclaimer

This package is unofficial and is not affiliated with or endorsed by Saman Kish or SEP. You must obtain valid service access and credentials directly from the payment provider.

## Compatibility

- PHP 8.2+
- Laravel 12 or 13
- Laravel 13 requires PHP 8.3+

## Installation

Install the package with Composer:

```bash
composer require zarbinco/laravel-sep-pcpos
```

Laravel discovers the package service provider automatically.

## Publishing configuration

Publish the configuration file with:

```bash
php artisan vendor:publish --tag=sep-pcpos-config
```

The published `config/sep-pcpos.php` file contains settings for service URLs, credentials, terminal identity, timeouts, TLS, token caching, and logging. Service URLs and sensitive values have no defaults and must be supplied for your own account and environment.

Payment amounts passed to the SDK must already be expressed in the monetary unit required by the configured SEP service. The package does not silently convert toman and rial values.

## Security

Store credentials and other secrets in environment variables and never commit them to version control. Keep TLS verification enabled. If your environment requires a custom certificate authority, configure the CA bundle path instead of disabling certificate verification.

## License

Laravel SEP Central PC-POS is open-source software licensed under the [MIT License](LICENSE.md).

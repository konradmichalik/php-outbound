<div align="center">

![icon](icon.png)

# `php-outbound`

[![Supported PHP Versions](https://img.shields.io/packagist/dependency-v/konradmichalik/php-outbound/php?logo=php)](https://packagist.org/packages/konradmichalik/php-outbound)
[![CGL](https://img.shields.io/github/actions/workflow/status/konradmichalik/php-outbound/cgl.yml?label=cgl&logo=github)](https://github.com/konradmichalik/php-outbound/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/konradmichalik/php-outbound/tests.yml?label=tests&logo=github)](https://github.com/konradmichalik/php-outbound/actions/workflows/tests.yml)
[![Coverage](https://img.shields.io/coverallsCoverage/github/konradmichalik/php-outbound?logo=coveralls)](https://coveralls.io/github/konradmichalik/php-outbound)
[![License](https://img.shields.io/packagist/l/konradmichalik/php-outbound)](LICENSE.md)

</div>

Declarative API clients for PHP: describe **external APIs as interfaces with attributes** and get the implementation generated. Your code calls methods and receives typed objects, without HTTP code of its own.

> [!NOTE]
> The goal is to replace the hand-written service wrapper per API: you declare what an API offers, and timeouts, retries, caching and security come as safe defaults.
>
> *Outbound* as in outgoing requests: your application calls the API.

## ✨ Features

- [**Less code per API**](docs/usage/endpoints.md): one interface method per endpoint and typed DTOs instead of request classes and HTTP plumbing
- [**Fast**](docs/usage/features.md#caching): cached responses, revalidation with ETags and a miss lock
- [**Keeps working when an API fails**](docs/usage/features.md#timeouts-and-retries): short timeouts, safe retries, a circuit breaker and, if you allow it, stale data to bridge an outage
- [**Secure by default**](docs/background.md#security-model): HTTPS only, allowed hosts, private networks blocked, secrets from the environment and redacted logs
- [**Quick start from OpenAPI**](docs/reference/generate.md): interfaces and DTOs generated from an OpenAPI document, or DTOs [from a sample response](docs/reference/commands-run.md#outboundmakedto)
- [**Tests without network**](docs/usage/plain-php.md#mock-calls-in-tests): mocks by endpoint instead of URL

## 🔥 Installation

> [!WARNING]
> This package is at an early stage. Attributes and APIs may still change before 1.0.

[![Packagist](https://img.shields.io/packagist/v/konradmichalik/php-outbound?label=version&logo=packagist)](https://packagist.org/packages/konradmichalik/php-outbound)
[![Packagist Downloads](https://img.shields.io/packagist/dt/konradmichalik/php-outbound?color=brightgreen)](https://packagist.org/packages/konradmichalik/php-outbound)

### Requirements

- PHP 8.2+ with Symfony components 7.4
- PHP 8.4+ with Symfony components 8.1 or later

| Package | Needed for | Status |
| --- | --- | --- |
| `symfony/http-client` | Transport, see [why Symfony HttpClient](docs/background.md#why-symfony-httpclient) | required |
| `symfony/http-foundation` | The private network check, see [why it is required](docs/background.md#why-symfonyhttp-foundation-is-required) | required |
| `cuyz/valinor` | Mapping responses to DTOs | required |
| `symfony/console` | The console commands | required |
| `symfony/mime` | Multipart request bodies | required |
| `psr/log` | Logging | required |
| `symfony/yaml` | YAML OpenAPI documents (JSON works without it) | optional |
| `sebastian/diff` | `outbound:spec:generate --diff` | optional |
| `symfony/dependency-injection` | `OutboundCompilerPass` and `OutboundServices` in a Symfony container | optional |
| `phpunit/phpunit` | `OutboundTestTrait` | optional |
| `ext-posix` | `FileProxyStore` checks that its directory belongs to the current user | optional |

```bash
composer require konradmichalik/php-outbound
```

## 🚀 Quick start

Declare the API as an interface carrying `#[Connection]` and annotate a method with an HTTP verb:

```php
use KonradMichalik\Outbound\Attribute\{Connection, Get};

#[Connection(baseUri: 'https://api.weather.example.com')]
interface WeatherApi
{
    /** @return array{city: string, temperature: float} */
    #[Get('/forecast/{city}')]
    public function forecast(string $city): array;
}
```

Compose the runtime and call the method:

```php
use KonradMichalik\Outbound\Outbound;

$weather = Outbound::create()->api(WeatherApi::class);

$temperature = $weather->forecast('Dresden')['temperature'];
```

`forecast('Dresden')` sends `GET https://api.weather.example.com/forecast/Dresden`, checks the JSON response against the declared shape and returns it. For larger responses, return a DTO class instead of an array shape.

Everything else is opt-in: resources, configuration from the runtime, DTOs, retries and caching, all declared with attributes. See [Defining endpoints](docs/usage/endpoints.md) for connections, resources, parameters and return types, and [Features](docs/usage/features.md) for every opt-in behaviour.

## 📚 Documentation

| Chapter | What's inside |
| --- | --- |
| [Usage](docs/usage.md) | Define endpoints, add features such as caching and retries, run without a framework |
| [Configuration](docs/configuration.md) | Values from code, environment variables, settings and secrets |
| [Reference](docs/reference.md) | Every attribute, authentication method and console command |
| [Extending](docs/extending.md) | Replaceable seams, `CallContext`, `CallObserver`, framework integration |
| [Migration](docs/migration.md) | What changes between versions and how to update your code |
| [Background](docs/background.md) | Architecture, security model, performance, comparison |

## 🔗 Related

- [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound) wires php-outbound into TYPO3 and ties the responses to the page cache
- [`symfony-outbound-bundle`](https://github.com/konradmichalik/symfony-outbound-bundle) autowires your API interfaces in Symfony and uses the caches of your application

## 🧑‍💻 Contributing

Please have a look at [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

This project is licensed under the [MIT License](LICENSE.md).

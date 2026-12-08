# Documentation

Four groups, in the order you meet them: declare an API, add the behaviour it needs, run it without a framework, understand what happens underneath.

| Group | What's inside |
|-------|---------------|
| [Defining endpoints](endpoints/README.md) | Connections, resources, endpoints, parameters, return types, DTOs, large APIs, naming |
| [Features](features/README.md) | Caching, retries and timeouts, rate limits, circuit breaker, pagination, formats, deferred calls, API conventions |
| [Plain PHP](plain-php/README.md) | `Outbound::create()`, replaceable seams, commands, testing, demo |
| [Background](background/README.md) | Architecture, security model, performance, comparison |

Framework integrations: [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound) for TYPO3 and [`symfony-outbound-bundle`](https://github.com/konradmichalik/symfony-outbound-bundle) for Symfony.

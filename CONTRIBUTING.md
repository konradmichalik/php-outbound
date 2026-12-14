# Contributing

Thanks for helping out. Open an issue first for larger changes.

## Requirements

- PHP 8.2 or higher
- Composer 2

## Preparation

```bash
git clone https://github.com/konradmichalik/php-outbound.git
cd php-outbound
composer install
```

## Run linters

```bash
composer lint               # composer normalize, editorconfig, php-cs-fixer (dry run)
composer fix                # the same with fixes
```

## Run static code analysis

```bash
composer sca                # PHPStan
composer analyze            # composer-dependency-analyser
```

## Run migrations

```bash
composer migration          # Rector
```

## Run tests

```bash
composer test               # unit tests
composer test:live          # Petstore live, needs network
composer test:mutation      # mutation testing on the lines you changed, needs Xdebug or PCOV
```

Add a test for new behaviour and for every bug fix. Mutation testing checks that such a test fails when the code it covers is changed, CI runs it on the changed lines of every pull request.

## Keep the core framework-free

Anything that needs TYPO3, the Symfony kernel or another framework belongs in an integration package such as [`typo3-outbound`](https://github.com/konradmichalik/typo3-outbound).

## Submit a pull request

Commit messages follow `<type>: <description>` (feat, fix, refactor, docs, test, chore, perf, ci). Update the matching page in [docs/](docs/README.md) in the same pull request when a change affects an attribute, command or behaviour. CI runs the linters, static analysis, unit tests and mutation testing on the changed lines, see [`.github/workflows`](.github/workflows).

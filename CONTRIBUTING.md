# Contributing

Thanks for helping. The generator writes files into a Laravel app, so a small mistake can break someone's project — the checks below exist for that reason, not for ceremony.

## Setup

```bash
git clone https://github.com/Evdigi-INA/generator.git
cd generator
composer install
```

The package is developed against a Testbench skeleton, so it runs without a Laravel app of its own.

## Checks

```bash
composer test          # PHPUnit
composer lint          # PHPStan, level 5
vendor/bin/pint --test # code style
```

CI runs the same three on PHP 8.2, 8.3 and 8.4, plus a coverage report. A pull request that lowers coverage is still welcome, but say why.

## What to test

Every generator change needs a test that reads the file it produced, not just one that checks it exists. Assert the generated content — a route line, a migration column, a validation rule — because that content is what reaches the user's application.

When a fix touches stubs, cover both the API and the default variant if the stub is used by both.

## Generated code must stay valid

Anything written into `config/` or `app/Providers/` is booted by the host app. If a generator appends to such a file, it must be idempotent and must not produce PHP that fails to parse. `MenuGenerator` validates its output with `token_get_all(..., TOKEN_PARSE)` before writing; follow that pattern.

## Commits

- Imperative, lower-case subject: `fix: reject duplicate field names`.
- One topic per commit.
- No `Co-authored-by` trailers from tooling.

## Reporting bugs

Open an issue with the exact command or form values, the package version, and your PHP and Laravel versions. Most generator bugs reproduce from the request alone.

## Releases

`CHANGELOG.md` is written before the tag. Tag `vX.Y.Z` on `dev` once CI is green, then cut a GitHub release using the changelog entry as the note.

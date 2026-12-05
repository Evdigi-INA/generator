# Changelog

All notable changes to `evdigiina/generator` are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); this project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- `make:crud` renamed to `generator:crud` (and the revert command to `generator:revert`) so both show up in `php artisan list` under the `generator` namespace and are clearly recognisable as generator commands. The old names remain as aliases.

## [0.6.0] — 2026-12-03

### Added

- `make:crud --seeders` and `--export` flags, matching the web-form options.
- CLI field validation: duplicate names, the reserved `id` name, and unknown column types are rejected before any file is written, with traversal-safe model names in both interactive and non-interactive mode.
- Interactive mode prompts for enum options, the foreign-key related model, and file field details (type, size, mimes).
- Conflict detection covers generated resource files, and the check names the table when two models map to the same table.
- Single-form modules generate a test covering only `index` and `store`, the two routes they register.
- Rollback restores the permission rows created during a failed generation, in addition to files, route content, and shared-file snapshots.
- Test suite grew to 156 tests / 456 assertions, with CLI guards for variant, traversal, fields, and seeder behaviour.

### Fixed

- The generated export route now carries the same `auth` middleware as the resource route, except for the simple and API variants.
- `checkFilesAreSame()` no longer reports a migration for another table (`create_posts_comments_table` vs `posts`) as the same file.
- `config/permission.php` and `config/generator.php` are updated whatever their line endings and trailing commas are, instead of being left untouched (CRLF) or corrupted (trailing comma).
- `make:crud` writes the factory the generated model's `HasFactory` trait and the generated tests expect.
- Generated tests post values taken from the model factory, assert validation errors only for required fields, use `assertSoftDeleted` when the model is soft deletable, and are written as plain PHPUnit classes when the project has no `tests/Pest.php`.
- A `foreignId` factory now points at the related model's factory when that factory exists, so generated tests can create records with a foreign key.
- The view composer is now inserted inside `boot()` instead of after it, so the provider stays valid PHP.
- A model in a sub folder (`Admin/Article`) now keeps its folder: requests, factory, seeder, views, and test use `App\Models\Admin\Article` and live under `Admin/` too, instead of `App\Models\Admins`.
- A generated seeder inserts its sample row once instead of twice.
- `make:crud` honours `--variant=api`; the helpers that pick the route file and the API resources read `request()`, which a console command never fills.
- `make:crud` has `--seeders`, and the generated seeder is registered in `DatabaseSeeder` so `php artisan db:seed` runs it.
- A `single-form` module gets a test that only covers `index` and `store`, the two routes it registers.
- `make:crud --fields=category_id:foreignId` (no related model) now fails with the field name instead of a `TypeError` from the model generator.
- `GeneratorUtils::checkPackage()` reports an absent package as missing; it used to answer "installed" for anything not in `composer.json`.
- The generated factory no longer contains a stray `"\r\n\t\t\t"` array entry.

## [0.5.0] — 2026-12-01

### Added

- `make:crud` command: `--fields`, `--variant=default|api|single-form`, `--soft-deletes`, `--tests`, plus interactive mode when the model argument is omitted.
- Soft delete support in the generator (migration column, model trait, request and view filtering).
- Per-field unique validation, including the checkbox row in the form builder.
- Generated Pest feature tests (`--tests`, and the `generate_tests` option in the web form).
- Package test suite: 103 tests covering generators, commands, stubs and helper behaviour, run on PHP 8.2–8.4.

### Fixed

- Generation now rolls back safely: only the generated migration is executed, and the migration plus every created file is removed when a later step fails. Previously `migrate` ran every pending migration and the cleanup `glob()` could delete an unrelated migration.
- Generated PHP no longer breaks on quotes: enum options, default values, `foreignId` constraints and `max_lengths` are escaped/validated instead of interpolated raw.
- A `foreignId` in the last field position is no longer forced to be non-nullable, and `on_update`/`on_delete` actions are read per field.
- `make:crud --fields` no longer crashes on `enum` and `foreignId` fields (option and table name are now parsed and validated).
- `Rule::exists` on a foreign key now uses the table name, not the namespaced model class.
- `generator:install` publishes `config/generator.php` with the `image.size_max` key, and the simple version publishes `ViewComposerServiceProvider` from the correct stub.
- The full generator refuses to overwrite an existing model, migration or controller, like the simple generator already did.
- A failed generation returns the rollback message and the list of removed files, shown in the form instead of a bare 500.
- Generators no longer crash when the sidebar view, permission config, `ViewComposerServiceProvider`, or a foreign-key table is missing, nor when a table consists of the `id` column only.
- Generator middleware uses `app()->environment('local')` instead of reading `APP_ENV` through `env()`.
- The `About` command reports the installed package version instead of a hardcoded `0.5.0`.
- The full generator appends each route once instead of on every run, and restores the route file when a later step fails.
- Generating the same model twice no longer duplicates the permission group in `config/permission.php` or the relation in `ViewComposerServiceProvider`.
- `make:crud` rejects duplicate and `id` field names before writing any file.
- Relations added for a `foreignId` column are named after the column, so two foreign keys to the same table no longer produce one method.
- `generator:sidebar static` and `generator:sidebar dynamic` are idempotent, and the sidebar menu generator no longer writes duplicate routes or permissions.
- `apiRouteAlreadyExists()` tolerates a missing `bootstrap/app.php` or `composer.json` instead of emitting warnings.

### Changed

- CLI options `--target`, `--events` and `--dry-run` were removed; they never had an implementation. Generation always targets Blade.
- `yajra/laravel-datatables-oracle` constraint widened to `^11.0|^12.0|^13.0`.
- Laravel 11 is no longer supported: Composer blocks all `laravel/framework` 11.x releases through a security advisory. `orchestra/testbench ^10.0` resolves Laravel 12.
- PHPUnit matrix in CI reduced to PHP 8.4, 8.3 and 8.2; the workflow no longer runs `composer require` per Laravel version.

### Internal

- CI: four jobs — PHPUnit matrix, coverage report (not gated), `pint --test`, `phpstan analyse` (level 5, with Larastan model/Octane/uninitialized-property checks enabled).
- Package test suite grew to 103 tests; `PermissionGenerator`, `ExportExcelGenerator`, `ResourceApiGenerator`, `ViewComposerGenerator`, `MenuGenerator` and `SetSidebarType` are covered.
- Pint config added; `phpunit.xml.bak` removed.
- `tests/GeneratorUtilsTest.php` rewritten from `method_exists()` assertions to behaviour tests.

## [0.4.1]

Previous release. See `git log v0.4.0..v0.4.1`.

# Temuan coverage — 2026-12-03 (lanjutan)

> Status: 1–7 SELESAI 2026-12-03 di `d25ee38` (suite `OK (187 tests, 526 assertions)`, Pint passed, PHPStan bersih); item 8 BELUM. Dipilih user dari opsi "Kualitas test" setelah `tests/MiddlewareTest.php` push `7f117c8`. Sumber: audit researcher `del_mx75wwkh_nz17` (read-only, sudah diverifikasi ke src/). Urutan = ranking nilai/usaha researcher.

## 1. `ModelGenerator::setReturnComment` — ✅ SELESAI (`UnitHelpersTest::it_comments_out_only_the_matching_disk_branch` + provider 5 disk)

- `src/Generators/ModelGenerator.php:191` (`switch ($disk)`: `storage.public|storage|s3` vs `storage.local` vs default).
- Tanpa test, rename string disk diam-diam comment-out cabang generated-model yang salah; tak ada HTTP test yang assert matriks ini.
- Murah: pure unit, tanpa HTTP/file.

## 2. `Generator::setDefaultImage` — ✅ SELESAI (`it_prefers_the_explicit_default_image`, `it_falls_back_to_the_configured_default_image`, `it_falls_back_to_the_placeholder_image`)

- `src/Generator.php:12` (duplikat `src/Generators/GeneratorUtils.php:402`): `$default` eksplisit → `config('generator.image.default')` → placeholder URL; bangun string `index_code`/`form_code`.
- Rusak = fallback image di setiap generated index/form pecah; bug concat string tak terlihat sampai app hasil generate di-render.
- Murah: pure unit.

## 3. `convertArraySidebarToString` — ✅ SELESAI + DIPERBAIKI (`454bb13`: helper kembalikan `implode(', ', quoted)` bersih, override `Generator::` delegasi ke implementasi tunggal, `cleanSidebarCode` dihapus; test assert bentuk bersih)

- `src/Generator.php:40` (`implode("', '")`) vs `src/Generators/GeneratorUtils.php:451` (loop append `"', "`); nol test; `SetSidebarType` pakai versi `GeneratorUtils`.
- Rusak = daftar permission `@canany([...])` malformed (quote depan/belakang) di sidebar hasil generate.
- Murah: pure unit. Bonus: putuskan satu sumber kebenaran.

## 4. `isActiveMenu` — ✅ SELESAI (`it_marks_the_current_menu_active`; helper asli tetap dikomen di `HelperTest`, test baru tinggal di `UnitHelpersTest`)

- `src/helper.php:12` → `src/Generator.php:48` / `src/Generators/GeneratorUtils.php:467` (cabang string vs array: `request()->is()`, slug, `segment(2/3)`); `tests/HelperTest.php:9-13` test asli dikomen, hanya `it_helper_file_exists` jalan.
- Rusak = sidebar tak pernah highlight, suite tak beri sinyal.
- Murah: unit + fake request.

## 5. `SetSidebarType` invalid-type + empty-sidebars path — ✅ SELESAI (`it_rejects_an_unknown_sidebar_type`, `it_requires_the_full_version_sidebar_config`)

- `src/Commands/SetSidebarType.php:43` (`validateSidebarType`) / `:54` (`validateEnvironment`); test existing (`tests/SidebarCommandTest.php`) hanya pass `static|dynamic` valid dengan config ada.
- Belum ter-cover: error path tipe invalid, path "requires full version" saat `generator.sidebars` kosong. Typo tipe bisa jatuh ke `$this->{$method}()` error; user simple-install dapat crash alih-alih pesan upgrade.
- Murah: console, tanpa mock (file ini tanpa `ask/choice/confirm`).

## 6. Static sidebar codegen (quote/apostrophe, submenu) — ✅ SELESAI (`it_escapes_apostrophes_in_static_sidebar_titles`, `it_renders_submenu_items_in_the_static_sidebar`)

- `src/Commands/SetSidebarType.php:122` (`generateStaticSidebarCode`), `:225` (`cleanSidebarCode`), `:196` (`generateSubmenuItem`); test static hanya cek `@canany`/`sidebar-title`, tak assert join permission-string, escaping `addcslashes` header/title, branching simple-vs-submenu, cleanup `"', ]"` → `"']"`. Path submenu config kemungkinan tak pernah dieksekusi.
- Rusak = quote/apostrophe di judul menu hasilkan Blade rusak.
- Murah-sedang: console + baca file.

## 7. `PublishAllFiles` invalid-type + run-count idempotence — ✅ SELESAI (`it_rejects_an_unknown_install_type`, `it_starts_from_zero_when_the_run_cache_is_corrupt`, `it_skips_simple_install_when_full_is_already_installed`)

- `src/Commands/PublishAllFiles.php:29` (`handle`), `:88` (`handleSimpleInstallation`), `:199+` (`getRunCounts:221`, `json_decode ?? []`); `tests/CommandTest.php:27,35` hanya cover missing-packages + satu happy simple install.
- Belum ter-cover: error `{type}` invalid, early-return `fullRunCount >= 1`, idempotence `simpleRunCount >= 1`, corrupt/missing cache.
- Rusak = re-install timpa file user atau crash saat cache corrupt.
- Murah-sedang: console + fixture `storage_path('generator.cache')`.

## 8. `PublishApiCommand::handle` — butuh expectsConfirmation, paling mahal

- `src/Commands/PublishApiCommand.php:30` (`handle`) + `:103` (`verifyApiInstallation`) + `:45` (`confirm` user/role) + dedupe blok `Api\AuthController`; seluruh `handle()` belum ter-test.
- Rusak = publish route API tanpa `install:api`, tag set salah saat confirm ditolak, duplikat blok `AuthController` saat rerun.
- Mahal relatif: console + `expectsConfirmation` + fixture `routes/api.php`.

## Rekomendasi batch

1–7 ✅ selesai; sisa item 8 (`PublishApiCommand::handle`, butuh `expectsConfirmation` + fixture `routes/api.php`).

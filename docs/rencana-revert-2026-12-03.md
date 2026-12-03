# Rencana: manifest + `make:crud:revert` (service layer)

Disetujui user 2026-12-03. Optimis untuk CLI **dan** web (manifest ditulis di `GeneratorService::generate()`, revert via artisan).

**Status 2026-12-03: selesai.** `RollbackManager::writeGenerateManifest/readGenerateManifest/forgetGenerateManifest` + hook di `generate()`, command `make:crud:revert` (skip file berubah kecuali `--force`, rollback migration file itu saja, restore diff-aware untuk route + shared files), suite hijau (194 tests).

## 1. Manifest writer

- Lokasi tulis: akhir sukses `GeneratorService::generate()`, sebelum return — bukan di `MakeCrudCommand`, agar path web (`GeneratorController`/`SimpleGeneratorController`) ikut tercakup.
- File: `storage/app/generator-manifests/<Model>.json`.
- Isi: created files + hash isi, baris route yang di-append, diff shared file (sidebar, `config/generator.php`, `config/permission.php`, `ViewComposerServiceProvider.php`, `DatabaseSeeder.php`), nama file migration + nama tabel, daftar permission yang dibuat.
- CLI menulis lebih sedikit (skip menu/permission/sidebar karena `is_simple_generator`); web menulis penuh + view-composer bila ada `foreignId`. Satu format manifest untuk keduanya.

## 2. Command revert

- `php artisan make:crud:revert {model}`.
- Urutan: rollback migration file itu saja (atau `forgetMigration` + `Schema::drop` bila record tak ada) → hapus file bila hash cocok (prompt bila isi berubah) → cabut baris route eksak → restore snippet shared → hapus permission `<model> …`.
- Larangan: jangan rollback `--batch`, jangan restore penuh shared file, file di-rename → warn/skip.
- Web susulan: tampilkan nama manifest/model di halaman sukses generate agar mudah copy; tombol hapus di web belakangan.

## 3. `--dry-run` (susulan)

- `make:crud --dry-run` dan halaman preview web: print manifest yang sama (would-create/would-append/conflict) via `captureCreatedFiles()` + `checkFilesAreSame()`, tanpa tulis/migrate.

## 4. Test

- Generate → manifest ada dan lengkap → revert → file hilang, route bersih, tabel drop, permission hilang.
- Generate → ubah satu file manual → revert → prompt/tolak hapus file itu, sisanya bersih.

# Prioritas Perbaikan Paket Generator — 2026-11-29

Dokumen pendamping: [`audit-2026-11-29.md`](./audit-2026-11-29.md) (temuan lengkap + file:line).
Paket: `evdigiina/generator` @ `dev` `83bf021`. Host: Laravel 13.44.1, PHP 8.4.8.

Urutan di bawah berdasarkan **risiko nyata ke pengguna ÷ effort**, bukan jumlah temuan.

Catatan: autentikasi pada CRUD hasil generate **sengaja tidak ada** (paket `require-dev`, varian simple fokus form). Tidak termasuk prioritas.

---

## P0 — kerjakan dulu (data loss / fitur inti rusak)

| # | Perbaikan | Alasan prioritas | Effort |
|---|---|---|---|
| 1 | **Rollback aman** — `src/Generators/Services/GeneratorService.php:102, 274, 347-352` | Satu-satunya temuan yang bisa **menghapus file pengguna**. `glob('*_create_'.$table.'_table.php')` menghapus migrasi lama yang namanya mirip; `Artisan::call('migrate')` menjalankan semua migrasi pending lalu gagal meninggalkan tabel. Paling sulit di-debug setelah kejadian. | M |
| 2 | **Escape input ke kode PHP** — `MigrationGenerator.php:32, 52-113`, `ModelGenerator.php:120`, `Enums/RequestGeneratorEnum.php:129-139`, `ExportExcelGenerator.php:62-66` | Kasus umum, bukan langka: opsi enum `"Don't"` atau default value berisi kutip langsung merusak file hasil generate. Dampak ganda: bug + celah injeksi. Perbaikan mekanis: `var_export()` + validasi regex. | S–M |
| 3 | **`foreignId` field terakhir** — `MigrationGenerator.php:157-173` | Pola umum (`user_id` di akhir daftar) menghasilkan migrasi yang gagal di MySQL karena `nullOnDelete()` pada kolom non-nullable. Juga `isset` untuk `on_update_foreign`/`on_delete_foreign`. | S |
| 4 | ✅ **`env()` → `app()->environment('local')`** — `src/Http/Middleware/TheGeneratorOnlyWorksInTheLocalEnv.php:16` | Setelah `config:cache`, `env('APP_ENV')` null → generator 403 terus. Satu-satunya pagar karena auth memang tidak dipakai. 1 baris. | XS |
| 5 | ✅ **Hapus bypass `for_test`** — `src/Http/Middleware/OnlyAvailableInTheFullVersion.php:18` | 1 baris, membuka gate full-version untuk siapa pun. Tidak ada alasan mempertahankannya di branch distribusi. | XS |

Alasan 1 di atas 2: escape salah menghasilkan error jelas saat generate; rollback salah menghilangkan file pengguna tanpa jejak.

---

## P1 — fitur yang didokumentasikan tapi tidak jalan

| # | Perbaikan | Alasan | Effort |
|---|---|---|---|
| 6 | **Publish rusak** — tag `generator-config-simple` (`Commands/PublishAllFiles.php:109`), stub `ViewServiceProvider` (`Providers/GeneratorServiceProvider.php:287`), `image.size_max` hilang (`Generators/RequestGenerator.php:158`), `Version 0.5.0` (`GeneratorServiceProvider.php:391`) | Simple install "sukses" padahal config tidak ter-publish. Semua perbaikan kecil dan berdekatan → satu PR. | XS |
| 7 | **`make:crud` enum/FK crash** — `Commands/MakeCrudCommand.php:92-186` + `Generators/Views/FormViewGenerator.php:80` | CLI adalah API unggulan; `--fields=status:enum` langsung TypeError karena `select_options` null. | M |
| 8 | **Rule `exists` pakai tabel, bukan model** — `Generators/RequestGenerator.php:208-214` | Validasi FK hasil generate tidak pernah valid → form tidak bisa submit. | S |
| 9 | **`--dry-run` / `--events` / `--target` menyesatkan** — `MakeCrudCommand.php:34-38, 66` | Pilih satu: implementasi atau hapus dari signature + docs. Paling murah: hapus dulu, implementasi nanti. | XS (hapus) |
| 10 | **Stub factory & test** — `Generators/FactoryGenerator.php:18`, `stubs/shared/test.stub:22-30` | Setiap test hasil generate pasti gagal (`assertCreated()` vs 302, tanpa `actingAs()`), jadi fitur `--tests` tidak berguna. Factory kosong membuat seeder tidak realistis. | S |
| 11 | **Guard 500** — `getSidebarMenus` (`GeneratorService.php:151`), `OnlyAvailableInTheFullVersion.php:29-31`, `Generators/ViewComposerGenerator.php:390-396`, `Generators/PermissionGenerator.php:293-299` | Ubah crash menjadi 404/exception yang jelas; mengurangi laporan bug palsu. | S |

---

## P2 — fondasi supaya perubahan berikutnya aman

| # | Perbaikan | Alasan | Effort |
|---|---|---|---|
| 12 | **Tulis ulang `tests/GeneratorUtilsTest.php`** | 34 dari 37 error PHPStan berasal dari `method_exists()`. Test tidak menguji perilaku, jadi regresi pluralisasi/stub tidak tertangkap. Perbaiki sebelum menambah test generator. | M |
| 13 | **Test `MakeCrudCommand` + `PublishAllFiles`** | Dua jalur paling sering dipakai dan paling rapuh (path, tag publish). | M |
| 14 | **CI + Pint + PHPStan level 8** | Tanpa CI, perbaikan P0/P1 bisa regresi. Level 8 memaksa tipe pada generator berbasis string. | S |
| 15 | **Constraint dependency** — `composer.json` | `yajra/laravel-datatables-oracle ^11\|^12` sementara host memakai 13.3; `illuminate/*`, spatie, fortify, intervention tidak dideklarasikan. | S |
| 16 | **Dedupe rules & `MenuGenerator`** — `StoreSimpleGeneratorRequest` vs `StoreGeneratorRequest`, `Generator` vs `GeneratorUtils`, rewrite config via `var_export` | Sumber bug jangka panjang, bukan darurat. | L |

---

## Bentuk PR yang disarankan

1. **PR "safety"** — item 4, 5, 6 (semua XS, tema: pagar environment + publish).
2. **PR "data safety"** — item 1, 3 + test untuk keduanya.
3. **PR "escaping"** — item 2 + 8.
4. **PR "CLI honesty"** — item 7, 9, 10.
5. **PR "foundation"** — item 12, 13, 14, 15.

## Kalau waktu terbatas

Kerjakan **4 → 5 → 6 → 3**: empat perubahan terkecil dengan dampak terbesar, selesai dalam satu sesi.

## Keputusan yang perlu diambil sebelum item 1

Rollback saat ini hanya menghapus file yang dibuat. Tentukan apakah rollback juga harus mengembalikan:

- `routes/web.php` (route di-append oleh `RouteGenerator`)
- `config/generator.php` (sidebar ditulis ulang oleh `MenuGenerator`)
- `app/Providers/ViewComposerServiceProvider.php`
- baris `Role`/`Permission` di database (`PermissionGenerator`)

Jika tidak, dokumentasikan batas rollback secara eksplisit agar tidak dianggap janji.

## Batasan

- Estimasi effort relatif (XS/S/M/L), belum diukur dari diff nyata.
- Temuan berasal dari review statis; tidak ada perubahan kode yang dilakukan.

## Status implementasi (2026-11-30)

P0 dan P1 sudah dikerjakan di working tree paket (80 → 81 test lulus).

- P0.1 rollback (diperbarui 2026-12-02, lihat `docs/ide-lanjutan-2026-12-01.md`): hanya migration yang digenerate yang dijalankan; rollback memakai `forgetMigrationRecord()` (hapus satu baris `migrations`), bukan `migrate:rollback --path`; tabel baru di-drop bila sebelumnya belum ada. `routes/web.php`, `config/generator.php`, `config/permission.php`, `DatabaseSeeder.php`, `ViewComposerServiceProvider.php`, dan baris permission ikut di-snapshot dan dikembalikan/dihapus.
- P0.2 escaping: `MigrationGenerator`, `RequestGeneratorEnum::in()`, `FactoryGenerator` memakai `var_export()`; tipe kolom divalidasi terhadap `GeneratorUtils::columnTypes()`, `max_lengths` di-cast `(int)`.
- P0.3 foreignId: `->nullable()` mengikuti `on_delete_foreign = null` termasuk untuk field terakhir; action foreign di-cast `(int)` karena form mengirim string.
- P0.4 `app()->environment('local')`; P0.5 bypass `for_test` dihapus, cache invalid → 403 dengan pesan.
- P1.6 publish: tag `generator-simple-config`, stub `ViewComposerServiceProvider`, `image.size_max`, versi dari `InstalledVersions`.
- P1.7 `parseFields()` mengisi null untuk enum/FK; `handleEnumField` null-safe.
- P1.8 rule `exists` memakai nama tabel, bukan path model.
- P1.9 `--target`, `--events`, `--dry-run` dihapus dari command + `docs/usage.md`.
- P1.10 factory mengisi field nyata (FK dilewati), stub test memakai `assertRedirect` + `actingAs`.
- P1.11 guard file/table hilang di `ViewComposerGenerator` dan `PermissionGenerator`.

Test package: `cd packages/evdigi-ina/generator && ./vendor/bin/phpunit`. Test baru: `it_generates_nullable_foreign_id_on_the_last_field`. Test lingkungan memakai `app['env'] = 'local'` + `withoutMiddleware(ValidateCsrfToken)`, dan `tests/CommandTest.php` tidak lagi memakai `--target`.

Sisa: item 16 (dedupe rules & `MenuGenerator`) dan opsi CLI target livewire/inertia yang belum punya stub. PHPStan level 8 selesai 2026-12-02 (lihat `docs/ide-lanjutan-2026-12-01.md`).

### P2 (2026-11-30)

- 12. `tests/GeneratorUtilsTest.php` ditulis ulang: 40 test `method_exists()` diganti 30 test perilaku (pluralisasi, kebab/camel, `setModelName`, `columnTypes`, `getStub`, `replaceStub`, `checkFolder`, `isGenerateApi`). PHPStan paket kembali bersih di level 5.
- 13. Test baru di `tests/CommandTest.php`: `it_generates_enum_and_foreign_id_fields_from_the_command` (enum + FK lewat `--fields`, memeriksa migration dan request hasil generate) dan `it_publishes_the_simple_version_config` (tag publish + `image.size_max`). Test menyingkap dua bug baru yang langsung diperbaiki: `GeneratorUtils::getColumnAfterId()`/`selectColumnAfterIdAndIdItself()` dan `ViewComposerGenerator` mengakses `$allColumns[1]` tanpa cek saat tabel hanya punya kolom `id`; `parseFields()` tidak memetakan `foreignId` ke input type `select` sehingga rule `string` ikut pada kolom FK.
- Test `it_can_generate_module_with_tests` dibuat deterministik (nama file memakai `singularPascalCase`, bukan nama model mentah) — sebelumnya gagal acak bila nama model berakhiran `s`.
- 14. Pint ditambahkan (`laravel/pint ^1.0`, `pint.json` preset laravel) dan seluruh paket diformat; PHPStan tetap level 5 dan bersih. CI (`test.yml`) kini punya tiga job: PHPUnit pada PHP 8.2/8.3/8.4, `pint --test`, dan `phpstan analyse`. **Level 8 belum dinaikkan**: 129 error (102 `missingType.iterableValue`, 34 `argument.type`) tersebar di seluruh generator — pekerjaan mekanis besar, dicatat sebagai item terpisah.
- 15. `yajra/laravel-datatables-oracle` dilonggarkan ke `^11.0|^12.0|^13.0` (host memakai 13.3); `phpunit.xml.bak` dihapus.

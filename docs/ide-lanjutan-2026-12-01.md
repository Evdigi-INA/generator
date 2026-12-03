# Ide lanjutan (batch 2) — 2026-12-01

Daftar ide yang belum dikerjakan dan **belum diverifikasi di kode**; anggap hipotesis kerja, bukan temuan audit.
Batch pertama ada di `docs/rekomendasi-lanjutan-2026-11-30.md`; audit di `docs/audit-2026-11-29.md`.

## A. Kualitas kode yang dihasilkan

1. **Relasi lebih dari satu FK ke tabel sama** — dua `foreignId` ke `categories` menghasilkan dua constraint `constrained('categories')` tanpa nama relasi berbeda di model. Generator kemungkinan menulis dua method `category()`.
2. **Soft deletes** — belum terlihat opsi `deleted_at` di UI/CLI. Nilai tambah besar, perubahan sedang (migration + model + request + view filter).
3. **Policy / ability granular** — sekarang permission dibuat per menu, bukan per aksi (view/create/edit/delete). Banyak user paket pasti menambal ini manual.
4. **`enum` sebagai string vs PHP enum** — string lebih aman untuk user awam, tapi cast `AsEnumCollection` tidak pernah dihasilkan. Kandidat fitur, bukan bug.
5. **UUID/ULID primary key** — tidak ada jalur; semua generator mengasumsikan `id` autoincrement (`getColumnAfterId`, `selectColumnAfterIdAndIdItself`).

## B. UX generator

6. **Pesan error rollback di UI** — `GeneratorRollbackException` menyimpan `createdFiles`, tapi apakah view menampilkannya? Kalau tidak, user hanya melihat "500" tanpa tahu apa yang dibatalkan.
7. **Preview sebelum generate** — `--dry-run` sudah dihapus; versi web yang menampilkan daftar file + migration yang akan dibuat (tanpa menulis) adalah fitur yang sering diminta untuk generator.
8. **Validasi form sisi client** — field dinamis (enum options, FK table) divalidasi hanya setelah submit; kesalahan baru terlihat sebagai 422/500.
9. **Template tersimpan** — generate CRUD berulang dengan set field mirip; belum ada "simpan definisi" / import JSON.

## C. Keamanan & ketahanan

10. **Path traversal di nama model** — regex `^[A-Za-z_\/]+$` menolak traversal pada jalur HTTP (`StoreGeneratorRequest`, `StoreSimpleGeneratorRequest`). ⚠️ Celah sisa: `make:crud` CLI (`MakeCrudCommand::buildRequest()`) tidak memvalidasi nama model yang sama; `GeneratorUtils::setModelName()` hanya `explode('/')` tanpa guard `\`. Perlu test + guard CLI.
11. **Nama tabel bentrok** — generate dua model yang pluralisasinya sama (`Medium`/`Media`) menimpa migration tanpa peringatan.
12. **File yang sudah ada** — generator menimpa controller/route/view user tanpa konfirmasi; `checkSidebarType()` yang lama crash, sekarang diam-diam skip. Perlu keputusan: tanya, atau tulis `.bak`.

## D. Repo & komunitas

13. **CHANGELOG + release otomatis** — versi sekarang dibaca dari `InstalledVersions`; tag terakhir `v0.4.1` padahal commit jauh di depan. Rilis 0.5.0 + changelog membuat "fix apa saja" bisa dilacak user.
14. **Sync dengan situs docs** — `docs/usage.md` sudah diubah (target/events/dry-run dihapus) tapi `zzzul/generator-docs-next` belum. Kalau tidak disinkronkan, situs mengajarkan opsi yang tidak ada.
15. **Issue/PR template + CONTRIBUTING** — halaman kontribusi yang user kirim menyebut alur tertentu; repo belum punya template issue.

## E. Tooling lanjutan

16. **Coverage** — belum ada laporan sama sekali. `--coverage-text` di CI (tanpa gate dulu) akan menunjukkan bagian `src/Generators/Views/*` yang nol test.
17. **larastan rules tambahan** — `phpstan.neon` masih default; menambah `checkModelProperties`, `checkOctaneCompatibility` bisa memunculkan bug tanpa effort besar.
18. **Test pada app host, bukan testbench** — semua test jalan di skeleton testbench. Integrasi nyata (route, sidebar, permission, asset Vite) hanya diuji manual di `C:/laragon/www/new-generator`.

## Pilihan kalau harus mulai dari tiga

**6, 12, 14** — tiga hal yang paling mungkin dilaporkan user sebagai "generator-nya aneh", dan semuanya kecil.
Untuk nilai fitur: **2 (soft deletes)**.

## Yang belum diperiksa

- Apakah view generator menampilkan isi `GeneratorRollbackException`.
- Apakah ada pengecekan bentrok nama tabel/file.
- Apakah `zzzul/generator-docs-next` sudah punya PR untuk perubahan `docs/usage.md`.

## Status eksekusi (2026-12-01)

- **Item 6 — selesai** (commit `2760f72`): kedua controller menangkap `GeneratorRollbackException` dan mengembalikan `message` + `rolled_back_files`; handler error di `views/include/js/create-js.blade.php` dan `views/include/js/api-create-js.blade.php` menampilkannya (sebelumnya `$.parseJSON` pada respons non-JSON bisa melempar error sebelum Swal tampil).
- **Item 12 — selesai** (commit `2760f72`): `GeneratorController::store` kini memanggil `checkFilesAreSame()` seperti versi simple, sehingga model/migration/controller yang sudah ada ditolak dengan 403 + daftar file (tidak lagi menimpa diam-diam). Ditutup test `it_refuses_to_overwrite_an_existing_model`. `checkSidebarType()` sudah tidak crash sejak P0.
- **Item 2 — ternyata sudah ada**: soft delete sudah didukung (`--soft-deletes`, opsi form, test `it_can_generate_module_with_soft_deletes`) sejak commit `9483d96`, jadi catatan "belum terlihat opsi deleted_at" tidak akurat.
- **Item 11 — sebagian tertutup** oleh item 12: nama tabel bentrok (mis. `Medium` vs `Media`) kini ditolak oleh `checkFilesAreSame`, walau pesannya menyebut "model"/"migration" alih-alih bentrok nama.
- **Item 14 — belum bisa dieksekusi**: `zzzul/generator-docs-next` tidak pernah mendokumentasikan `--target`/`--events`/`--dry-run`, jadi tidak ada ajaran yang salah. Yang tertinggal adalah situs belum punya bagian `make:crud` sama sekali (docs situs masih gaya 0.3.x/0.4.1). Ini penulisan dokumen baru, bukan sinkronisasi, dan harus diputuskan lebih dulu: mendokumentasikan fitur yang belum dirilis atau menunggu tag 0.5.0.
- **Item 13 — disiapkan**: `CHANGELOG.md` ditambahkan untuk 0.5.0 (unreleased). Tag dan GitHub release belum dibuat.
- **Item 10 — selesai**: test `it_rejects_model_names_that_could_escape_the_models_directory` memastikan `../Evil`, `Admin/../../Evil`, `..\Evil` dan nama dengan null byte ditolak 422 oleh regex `^[A-Za-z_\/]+$`, tanpa file di luar `app/Models`.
- **Item 17 — diaktifkan**: `phpstan.neon` kini memuat `checkModelProperties`, `checkOctaneCompatibility`, `checkUninitializedProperties`, `checkDynamicProperties`. Tidak ada temuan baru (paket memang tanpa model Eloquent sendiri). `checkUnusedViews` dibuang karena menandai semua view skeleton testbench sebagai "unused" (881 error noise).
- **Tambahan (dari item 11)**: nama field duplikat dan field bernama `id` kini ditolak validasi (`distinct` + `not_in:id` pada `fields.*`, pesan kustom), karena sebelumnya dua kolom `name` sampai ke SQL dan gagal dengan 500.
- **Item 1 — diperbaiki**: nama method relasi kini diambil dari kolom (`category_id` → `category()`, `parent_category_id` → `parentCategory()`), bukan dari nama model terkait. Sebelumnya dua foreign key ke tabel yang sama menghasilkan dua method bernama identik di model hasil generate (fatal error). Test: `it_names_relations_after_the_column_when_two_foreign_keys_share_a_table`.
- **Item 16 — selesai**: job `Coverage` (PHP 8.4 + pcov, `--coverage-text`, tanpa gate) ditambahkan ke CI; `<source>` diarahkan ke `src/` pada `phpunit.xml`. Angka awal: **lines 68.64% (1922/2800), methods 52.88% (119/225), classes 15.38% (6/39)**. Bagian tanpa coverage: `MenuGenerator` 0.96%, `PermissionGenerator` 2.32%, `ExportExcelGenerator` 1.56%, `ResourceApiGenerator` 4.16%, `ViewComposerGenerator`/`ViewGenerator` lain di bawah 10%.

## Status eksekusi item 3, 4, 5, 9 (2026-12-01)

- **Item 9 — selesai**: `.gitattributes` mendapat `* text=auto eol=lf` dan aturan `eol=lf` untuk `*.php`, `*.stub`, `*.json`, `*.md`, `*.yml`, `*.xml`, `*.js`, `*.css`, sehingga diff tidak lagi penuh line ending.
- **Item 4 — selesai**: `GeneratorService::rollbackMigration()` (yang menjalankan `migrate:rollback --path`, dan ternyata tetap menrollback seluruh batch terakhir) diganti `forgetMigrationRecord()` yang hanya menghapus satu baris dari tabel `migrations`. Tabel hasil generate di-drop hanya bila memang belum ada sebelum generate. Dua test baru: `it_runs_only_the_generated_migration` (migrasi lain yang pending tidak ikut jalan) dan `it_keeps_an_existing_table_when_the_generated_migration_fails`.
- **Item 3 — selesai**: `checkFilesAreSame()` kini juga memeriksa request, seeder, factory, test, export, dan seluruh view yang akan ditulis (memakai `captureCreatedFiles()` sehingga tidak ada daftar path duplikat). View hanya diperiksa bila varian bukan `api`; index/show/edit/action hanya untuk varian `default`. Test: `it_refuses_to_overwrite_an_existing_view`.
- **Item 5 — selesai**: `it_generates_the_api_variant` menjalankan varian `api` end-to-end (Resource + Collection di `app/Http/Resources/`, controller di `app/Http/Controllers/Api/`, `Route::apiResource` masuk `routes/api.php`, dan tidak ada direktori view yang dibuat).
- **Bug baru yang ketemu saat item 4**: `MenuGenerator::generateFile()` merusak `config/generator.php`. Konversi `var_export` berbasis regex menghasilkan teks yang salah, penutup array `];` kurang satu, dan file yang rusak membuat aplikasi gagal boot (`ParseError`). Sekarang: renderer rekursif deterministik, blok `sidebars` diganti utuh, dan hasilnya divalidasi dengan `token_get_all(TOKEN_PARSE)` sebelum ditulis — bila tidak valid, generate dibatalkan dengan pesan jelas alih-alih merusak config. `tests/TestCase.php` mengembalikan file config ke stub setiap test karena generator menulis ke file itu.

## Status eksekusi: idempotensi menu (2026-12-01)

- **Sumber data menu**: `MenuGenerator` sebelumnya membaca `config('generator.sidebars')`, yaitu salinan saat boot. Generate kedua dalam satu proses (atau di bawah Octane/antrean) mulai dari data basi, sehingga entri baru pertama bisa hilang atau ganda. Sekarang `currentSidebars()` membaca `config/generator.php` langsung (dengan `opcache_invalidate`) dan jatuh ke `config()` hanya bila file tidak terbaca.
- **Tidak ada lagi entri ganda**: ketiga jalur (`new header`, `new menu` di header lama, submenu) memeriksa `routeAlreadyExists()` lebih dulu dan berhenti tanpa menulis bila route sudah ada. `removeDuplicates()` merapikan route dan permission ganda yang sudah terlanjur ada di file user.
- **Header/menu tak dikenal**: header atau index menu yang tidak ada sekarang melempar `RuntimeException` dengan pesan jelas, bukan `Undefined array key`.
- **Bug route ikut diperbaiki**: `setNewMenu()` memanggil `pluralKebabCase()` untuk kedua kalinya pada route yang sudah berbentuk kebab, jadi menu seperti `DuplicateMenu` menghasilkan `/duplicate-menuses`. Sekarang route dipakai apa adanya.
- **Idempotensi `generator:sidebar`**: perintah ini menimpa `resources/views/layouts/sidebar.blade.php`, dan sekarang `resources/views/layouts` dibuat dulu bila belum ada (`GeneratorUtils::checkFolder`). Test baru `tests/SidebarCommandTest.php`: `dynamic` dua kali byte-identik dan sama dengan stub, `static` dua kali byte-identik, dan pergantian `static` → `dynamic` menghasilkan stub dynamic.
- **Test baru `tests/MenuGeneratorTest.php`**: header baru dua kali, menu di header lama dua kali, submenu dua kali (semua: satu route saja), pembacaan dari file (bukan cache), dan header tak dikenal.

## Status eksekusi item 1b, 2b, 18, 19 (2026-12-01)

- **Route ganda — selesai** (commit `56553ce`): `RouteGenerator` memeriksa baris route sebelum `File::append`, dan `GeneratorService` menyimpan isi `routes/web.php` (atau `api.php`) sebelum menulis sehingga rollback mengembalikan file itu. Test: `it_does_not_add_the_same_route_twice`, `it_restores_the_route_file_when_the_migration_fails`.
- **`apiRouteAlreadyExists()` tanpa guard — selesai** (commit `56553ce`): memakai `readFile()` yang mengembalikan `''` bila file tidak ada, dan langsung `false` bila `bootstrap/app.php` atau `composer.json` tidak terbaca.
- **Generator tipis kini tercakup** (commit `56553ce`): `tests/GeneratorCoverageTest.php` menguji `PermissionGenerator` (grup permission sekali, empat aksi, config hilang), `ViewComposerGenerator` (relasi sekali, provider hilang), `ExportExcelGenerator` (heading, format tanggal, tanpa flag), `ResourceApiGenerator` (resource + collection, dilewati untuk varian blade). Suite paket: 103 test.
- **Rilis 0.5.0 — selesai**: `CHANGELOG.md` diberi tanggal, tag `v0.5.0` dibuat di `dev`, GitHub release https://github.com/Evdigi-INA/generator/releases/tag/v0.5.0.
- **Template kontribusi — selesai** (commit `3ee80d7`): `CONTRIBUTING.md`, `.github/ISSUE_TEMPLATE/{bug_report,feature_request,config}.yml`, `.github/PULL_REQUEST_TEMPLATE.md`.
- **Item 18 — selesai (di app host, bukan di repo paket)**: `C:/laragon/www/new-generator/tests/Feature/GeneratorFlowTest.php` menjalankan generator lewat HTTP di aplikasi Laravel nyata, memastikan tabel + file view terbentuk, lalu me-render `flow-items.index` (`Route::resource` didaftarkan manual karena route yang ditulis saat runtime belum terdaftar di proses yang sama). Ini menangkap kelas bug yang tidak terlihat di skeleton Testbench. Middleware `TheGeneratorOnlyWorksInTheLocalEnv` di-bypass di test, dan `RefreshDatabase` + pembersihan artefak di `beforeEach`/`afterEach` menjaga file aplikasi tetap bersih.

## Status eksekusi: batch bug kecil (2026-12-01, lanjutan)

- **Target tanpa stub — selesai**: `StoreGeneratorRequest` dan `StoreSimpleGeneratorRequest` kini hanya menerima `target=blade`. Sebelumnya `livewire`/`inertia-vue`/`inertia-react` lolos validasi lalu gagal 500 di `GeneratorUtils::getStub()` (`RuntimeException: Stub not found`) karena `stubs/` hanya berisi `blade/`. Test: `it_rejects_a_target_that_has_no_stubs`.
- **Pesan bentrok nama tabel — selesai**: `checkFilesAreSame()` kini menyebut nama tabel dan file migration yang menempatinya. Contoh nyata: `Datum` dan `Data` sama-sama menjadi tabel `data` (bukan `Medium`/`Media` seperti dugaan awal — helper `pluralSnakeCase()` memberi akhiran `s` untuk kata berakhiran `-ia`/`-ium`, jadi `Medium` → `mediums`, `Media` → `medias`). Test: `it_names_the_table_when_the_migration_already_exists`.
- **Dependency stubs — selesai**: `composer.json` mendapat `suggest` untuk `spatie/laravel-permission`, `laravel/fortify`, `intervention/image-laravel`, dan `maatwebsite/excel`. Paket-paket itu tidak dipakai `src/` (Spatie dan Excel dijaga `class_exists`), hanya oleh stub yang di-publish, jadi tidak dinaikkan ke `require`.
- **CI dikeraskan**: `concurrency` dengan `cancel-in-progress`, cache Composer di keempat job, dan `composer validate --strict` di job Pint. Job `--prefer-lowest` belum ditambahkan karena matriks Laravel 11 masih diblokir advisory keamanan.
- Verifikasi paket: 124 test / 286 assertion, PHPStan "No errors", Pint passed.

## Status eksekusi: perbaikan bug batch 2 (2026-12-02)

- **`mimes` crash — selesai**: `RequestGenerator::buildMimesValidation()` memanggil `implode(',', $string)` padahal form web dan command sama-sama mengirim satu string `pdf,docx`, jadi field `file` dengan tipe `mimes` selalu gagal (`TypeError`). Test: `it_generates_a_mimes_file_field_from_the_command`.
- **Unique pada update — selesai**: rule `'unique:tabel,kolom'` tidak mengabaikan record yang sedang diedit, sehingga menyimpan nilai yang tidak diubah selalu gagal "already taken". Sekarang rule mendapat `,{id}` dari `request()->segment(index: 2|3)` untuk setiap field yang dicentang unique (bukan hanya `email`). Test: `it_ignores_the_current_record_on_update_for_unique_fields`.
- **Array paralel pendek — selesai**: request hanya memvalidasi `fields`, sehingga `column_types`/`input_types`/`requireds`/dll yang lebih pendek lolos dan generator membaca index yang tidak ada → 500 setelah sebagian file ditulis. `withValidator()` kini membandingkan panjang setiap array yang dikirim dengan `fields` dan mengembalikan 422. Test: `it_rejects_parallel_arrays_that_are_shorter_than_the_fields`.
- **`generate_variant` tak dikenal — selesai**: sebelumnya string sembarang diterima dan menghasilkan CRUD setengah jadi. Sekarang `Rule::enum(GeneratorVariant::class)`. Test: `it_rejects_an_unknown_generate_variant`.
- **`make:crud` menimpa file lama — selesai**: command tidak memanggil `checkFilesAreSame()`, jadi model/controller yang sudah ada ditimpa dan, bila langkah berikutnya gagal, ikut dihapus saat rollback. Command sekarang berhenti dengan daftar konflik sebelum menulis. Test: `it_refuses_to_overwrite_an_existing_model_from_the_command`.
- **Rollback file bersama — selesai**: `config/generator.php`, `config/permission.php`, `DatabaseSeeder.php`, `ViewComposerServiceProvider.php`, dan `sidebar.blade.php` ditulis ulang tanpa backup sehingga gagal di tengah meninggalkan file setengah jadi. `GeneratorService` kini mengambil snapshot sebelum generate dan mengembalikannya di catch. Test: `it_restores_the_files_that_were_rewritten_when_the_migration_fails`.
- **`PublishApiCommand` — selesai**: tag `generator-request-api` tidak pernah didaftarkan (yang ada `generator-request-auth-api`), jadi memilih "include user and role resources" tidak menyalin request auth. Tag diperbaiki dan append `routes/api.php` (serta `routes/web.php` di `generator:install full`) tidak lagi menggandakan route saat dijalankan ulang. Exit code `Artisan::call()` di dalam progress sekarang dipropagasikan (lihat bagian status di bawah).
- **Validasi input sidebar — selesai**: judul/header berisi kutip tunggal (mis. `What's new`) merusak `sidebar.blade.php` yang di-generate. Nilai kini di-escape dengan `addcslashes()` di `SetSidebarType.php` sebelum masuk string PHP.
- **Route & UI kecil**: `get-sidebar-menus/{index}` diberi `whereNumber('index')`; select menu sidebar di-enable lagi saat ajax gagal; pesan error server dirender dengan `.text()` (bukan HTML); pilihan file type `mimes` di form kini benar-benar bisa dipilih (`class="form-select file-types"` + opsi `mimes`).
- Verifikasi paket: 130 test / 302 assertion, PHPStan "No errors", Pint passed.

### Sisa yang belum dikerjakan

Daftar ini sudah tidak berlaku: PHPStan level 8, job CI `--prefer-lowest`, dan audit generator inti semuanya selesai. Lihat bagian status di bawah untuk kondisi terakhir. Sisa terbuka: guard path traversal CLI (item 10) dan kesepakatan format `--fields` (lihat `docs/rekomendasi-lanjutan-2026-11-30.md` §5).

## Status eksekusi: rollback permission & exit code publish (2026-12-02)

- **Permission DB ikut di-rollback**: `GeneratorService` menyimpan daftar nama permission sebelum generate (`snapshotPermissionNames()`, membaca `config('permission.table_names.permissions')`, default `permissions`) dan, bila generate gagal, menghapus baris yang namanya belum ada saat snapshot (`deletePermissionsCreatedSince()`). Pivot `role_has_permissions`/`model_has_permissions` ikut dibersihkan dan cache Spatie di-flush bila `PermissionRegistrar` tersedia. Semuanya dijaga `Schema::hasTable()` + `try/catch`, jadi paket tetap jalan tanpa spatie/laravel-permission. Test: `tests/GeneratorServiceRollbackTest.php`.
- **Exit code `vendor:publish` di progress bar**: `executeWithProgress()` di `PublishAllFiles` dan `PublishApiCommand` kini mengembalikan `Command::FAILURE` bila ada perintah yang gagal, menyebut perintah dan exit code-nya, dan pemanggil berhenti sebelum menambah route atau menaikkan `generator.cache` counter. `PublishApiCommand::handle()` mengembalikan `int` dan `verifyApiInstallation()` mengembalikan `bool` (tidak lagi `exit(1)` di tengah command). `generator:install full/simple` juga meneruskan hasilnya. Test: `tests/PublishCommandTest.php`; test lama `it_can_run_generator_install_full_command` diganti `it_refuses_the_full_install_when_required_packages_are_missing` karena sekarang dependensi yang hilang benar-benar menghasilkan exit 1.
- Verifikasi paket: 140 test / 318 assertion, PHPStan "No errors", Pint passed.

## Status eksekusi: audit generator inti (2026-12-02)

Audit Model/Migration/View menemukan 12 masalah; 11 diperbaiki, satu sengaja dilewati.

- **Relasi `belongsTo` tanpa `foreignKey`**: `ModelGenerator` hanya memakai nama model relasi, jadi dua foreign key ke tabel yang sama menghasilkan dua method dengan nama identik, dan kolom yang tidak bernama `<model>_id` tidak cocok. Sekarang method dinamai dari kolom (`author_id` → `author()`, `editor_id` → `editor()`) lewat `GeneratorUtils::relationNameFromField()` dan `belongsTo(..., foreignKey: '<kolom>')` selalu eksplisit. Index/Show/Controller/ExportExcel memakai nama relasi yang sama untuk eager load dan `data:` kolom.
- **Path model memakai separator namespace**: `getModelLocation()` mengembalikan `\` yang hanya berfungsi sebagai pemisah direktori di Windows. Ditambah `GeneratorUtils::getModelLocationPath()` (+ `toDirectorySeparators()`), dipakai semua generator yang menulis ke `app_path()`/`resource_path()`/`database_path()` (Controller, Factory, Seeder, ExportExcel, Create/Edit/Index/Show/Action/Form view).
- **Default value hilang**: `FormViewGenerator::getFormattedValue()` menghasilkan ternary yang tidak valid (`{{ $model->x ? {{ ... }} : 'draft' }}`), sehingga default tidak pernah tampil. Sekarang satu ekspresi `(model ? nilai : old()) ?? 'default'`, berlaku juga untuk date/time/week/month, textarea, dan range (atribut `value`).
- **Nilai default `"0"` dibuang migration**: `if ($defaultValue)` menganggap `"0"` kosong. Sekarang dicek `!== null && !== ''`.
- **`max_lengths` dipakai untuk semua tipe kolom**: `decimal(8)`/`date(8)` rusak. Panjang kini hanya dipasang untuk kolom `string`/`char` dan input selain `range`.
- **Kolom unik tidak unik di database**: centang "unique" hanya menambah validasi request, bukan index. Migration kini menambahkan `->unique()` (email tetap otomatis).
- **Migration bertabrakan dalam detik yang sama**: dua modul yang di-generate berurutan menulis nama file yang sama dan file pertama tertimpa. `uniqueMigrationName()` menambahkan sufiks `_1`, `_2`, dst. (memakai `now()` agar bisa diuji dengan `Carbon::setTestNow`).
- **Stub `option-boolean`**: ada kutip penutup nyasar setelah `</option>`, merusak HTML select boolean.
- **Dilewati**: `ImageServiceV2` yang direferensikan generator gambar belum ikut di-publish oleh `generator:install`. Perbaikannya menambah file publish baru — di luar cakupan perbaikan.
- Verifikasi paket: 144 test / 327 assertion, PHPStan "No errors", Pint passed. Test baru: `it_marks_a_migration_unique_and_keeps_a_zero_default`, `it_does_not_treat_a_max_length_as_decimal_precision`, `it_never_overwrites_a_migration_from_the_same_second`, `it_renders_a_default_value_as_a_single_fallback`.

## Status eksekusi: temuan ImageServiceV2 (2026-12-02)

Sisa temuan #10 (dependency model hasil generate) dikerjakan:

- **Import hanya saat ada field file**: `ModelGenerator` dulu selalu menulis `use ...\Casts\Attribute;` + `use App\Generators\Services\ImageServiceV2;` ke setiap model. Sekarang `importCastImage` kosong bila tidak ada field `file`.
- **Default disk disamakan**: fallback di `ModelGenerator` dan `ControllerGenerator` (termasuk `getFormattedValue` dan `publicOrStorage`) kini `'storage.public'` dan tahan terhadap config `null` (`config(...) ?? 'storage.public'`). `ImageServiceV2::delete()` dan `ImageServiceInterfaceV2::delete()` memakai default yang sama dengan `upload()` (`'storage.public'`), tidak lagi `'storage.local'`/`'local'`.
- **Exit code publish command tunggal**: `PublishImageServiceV2Command` dan `PublishUtilsCommand` kini mengembalikan `int`, memeriksa exit code `Artisan::call()`, mencetak `Publishing failed: ... (exit code ...)`, dan tidak lagi menampilkan pesan sukses palsu.
- **Stub mati dihapus**: `stubs/models/cast-image.stub` memakai `ImageService` (v1) dan tidak terjangkau `GeneratorUtils::getStub()`; file itu dihapus. Stub aktif tetap `stubs/shared/model-cast.stub`.
- Catatan: klaim "ImageServiceV2 belum di-publish" sudah tidak berlaku — `generator-utils` memuat `Services/ImageServiceV2` + interface dan dipublish pada instalasi simple maupun full. `intervention/image` tetap hanya `suggest` karena semua pemakaian dijaga `isInterventionAvailable()`.
- Verifikasi paket: 147 test / 339 assertion, PHPStan "No errors", Pint passed. Test baru: `it_imports_the_image_service_only_when_a_model_has_a_file_field`, `it_falls_back_to_the_public_disk_when_the_config_is_missing`, `it_reports_a_failed_vendor_publish_from_the_single_tag_commands`.

## Status eksekusi: CI dan PHPStan level 8 (2026-12-02)

- **Matriks CI hilang di `dev`**: `main` menguji PHP × Laravel, `dev` hanya PHP. Workflow sekarang menulis dimensi `laravel: ["^12.0"]`, sehingga bentuk matriks sama dengan `main` dan merge berikutnya tidak menghapusnya. Job `concurrency`, cache Composer, Pint, PHPStan, dan Coverage dipertahankan.
- **Laravel 11 dibuang dari matriks**: Composer 2.9 memblokir seluruh `laravel/framework` 11.x karena advisory `PKSA-*`, dan Laravel 11 sudah lewat masa security support. `composer.json` tidak pernah mengunci `laravel/framework`, jadi tidak ada constraint yang perlu dihapus.
- **Job `prefer-lowest` ditambahkan**: job terpisah `PHP 8.4 - prefer-lowest` menjalankan `composer update --prefer-lowest --prefer-stable` dengan cache terpisah.
- **PHPStan level 8**: `phpstan.neon` naik dari level 5 ke 8 dan analisis bersih (0 error) tanpa `ignoreErrors`, baseline, atau `@phpstan-ignore` baru. Perbaikan berupa PHPDoc tipe array, guard `false`/`null`, cast eksplisit, dan `use RuntimeException;`. Dua bentuk request yang sebelumnya presisi (`RequestGenerator::generate`, `FormViewGenerator::generate`) dilonggarkan ke `array<string, mixed>` agar sesuai `$request->validated()`.
- **Penjagaan tetap berisik**: file yang gagal dibaca pada `PermissionGenerator`, `SeederGenerator`, dan `ViewComposerGenerator` sekarang melempar `RuntimeException` (dan ikut rollback), bukan dilewati diam-diam. `MenuGenerator` menolak indeks sidebar/menu non-numerik, bukan memakai `0`.
- **Sisa kecil**: token `publicOrStorage` yang mati dihapus; docblock `checkFilesAreSame()` diperbarui.
- Verifikasi paket: 148 test / 431 assertion, PHPStan level 8 "No errors", Pint passed. Test baru: `it_rejects_a_menu_index_that_is_not_numeric`; helper `readFile()`/`artisanCommand()` menambah assertion per pembacaan file.

## Status eksekusi: Dependabot, CI strict, dan jalur gagal (2026-12-02)

- **Dependabot Composer tidak pernah jalan**: `.github/dependabot.yml` memakai `directory: "composer.json"`, nilai yang tidak valid untuk ekosistem `composer`. Semua PR Dependabot yang pernah ada hanya `npm_and_yarn` di `assets/extensions/*`, sehingga update `yajra/laravel-datatables-oracle` dan dev-dependency tidak pernah dibuat. Sekarang `directory: "/"`.
- **Flag strict PHPUnit di CI**: job `test` dan `test-lowest` menjalankan `vendor/bin/phpunit --fail-on-warning --fail-on-deprecation --fail-on-risky --fail-on-notice`. Suite saat ini lolos seluruh flag, jadi deprecation PHPUnit/PHP 8.4 akan menggagalkan PR sejak sekarang.
- **Jalur gagal-senyap ditutup**: `RouteGenerator::routeExists()` melempar `RuntimeException` bila `routes/*.php` gagal dibaca (sebelumnya dianggap "route belum ada" lalu menambah route duplikat), dan `GeneratorUtils::getComposerPackage()` melempar `RuntimeException` bila `composer.json` gagal dibaca (sebelumnya mengembalikan `'{'` yang membuat `installed:check` melaporkan "package not installed").
- Verifikasi paket: 148 test / 431 assertion, PHPStan level 8 "No errors", Pint passed.

## Status eksekusi: stub Blade, payload menu, ambang coverage (2026-12-02)

- **`env()` di layout ter-publish**: `stubs/publish/views/layouts/header.blade.stub` memakai `env('APP_NAME')` untuk judul dan `sidebar.blade.stub` memakai `env('APP_ENV') === 'local'`. Setelah `php artisan config:cache`, `env()` mengembalikan `null`, jadi judul kehilangan nama aplikasi dan menu generator hilang di lokal. Keduanya diganti `config('app.name')` dan `app()->environment('local')`. Test: `it_does_not_read_env_in_the_published_layouts`.
- **Payload `menu` tidak valid**: `StoreGeneratorRequest` hanya mewajibkan `menu` tanpa memeriksa bentuknya; `MenuGenerator` langsung `json_decode()` lalu mengoper hasilnya ke parameter `array` sehingga payload rusak menjadi `TypeError` 500. Aturan `json` ditambahkan dan `MenuGenerator` melempar `RuntimeException('The selected menu payload is invalid.')` bila hasil decode bukan array dengan kunci `sidebar`/`menus`. Test: `it_rejects_a_menu_payload_that_is_not_json`.
- **Ambang coverage**: job `coverage` sekarang menulis `coverage.xml` dan gagal bila line coverage di bawah 80% (sebelumnya hanya mencetak angka). Baseline saat perubahan: 84,15% line, 63,38% method.
- **Dokumentasi lama**: angka "129 error" di `docs/status-2026-12-01.md`, `docs/rekomendasi-lanjutan-2026-11-30.md`, dan `docs/fix-priorities-2026-11-29.md` ditandai selesai.
- **Sampel route**: `stubs/blade/route.stub` tidak lagi memakai `dd()`; route contoh mengembalikan string penjelasan sehingga halaman `/tests` tidak mati.
- Verifikasi paket: 150 test / 438 assertion, PHPStan level 8 "No errors", Pint passed.

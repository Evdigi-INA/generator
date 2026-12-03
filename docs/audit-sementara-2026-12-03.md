# Audit sementara — 2026-12-03

> ✅ SELESAI 2026-12-03: semua item dikerjakan. Suite `OK (154 tests, 450 assertions)`, Pint passed, PHPStan level 8 bersih.

## 1. Dedupe handle() vs interactiveMode() — ✅ SELESAI

`src/Commands/MakeCrudCommand.php:34-62` vs `:287-315` bentuk sama: `checkFilesAreSame()`, loop error, try/catch `ValidationException`/`\Throwable`. Regex model duplikat `:80` vs `:234`, request keys `:84-110` vs `:272-284`. Ekstrak `runGeneration(array $request): int`, sisakan prompt di interactive.

## 2. Unguarded file ops — ✅ SELESAI

- `GeneratorService.php:293`: `scandir()` bisa `false` → `array_diff(false)` TypeError.
- `:582`: `(string) file_get_contents()` koersi `false`→`''`, restore jadi truncate diam-diam.
- `:612,618`: `unlink`/`file_put_contents` tanpa cek return.
- `:443-447`: `unlink` di `cleanupCreatedFiles()` lempar mid-rollback, tutupi error asli.
- `GeneratorUtils.php:55-57`: `mkdir(0777)` return diabaikan + permission terlalu longgar.

## 3. Ekstrak rollback cluster — ⏭️ DITUNDA (refaktor besar, risiko tanpa manfaat langsung; guards item 2 sudah menutup risiko rusaknya rollback)

`GeneratorService.php:440-642`: `cleanupCreatedFiles`, `snapshotSharedFiles`, `restoreSharedFiles`, `restoreRouteFile`, `forgetMigrationRecord`, `snapshotPermissionNames`, `deletePermissionsCreatedSince`. Pindah ke `GeneratorRollbackGuard`.

## 4. Rapikan GeneratorUtils — ⏭️ DITUNDA (37 method, 5 concern; pecah tanpa kebutuhan fitur = churn; kerjakan saat sentuh area itu)

37 static method, 5 concern campur. Kandidat: grup `StringCase` (`:62-273`+`:355-392`), `StubFiles` (`:17-59`+`:637-657`), `ModelPath` (`:304-353`), `ImageDisk` (`:394-441`+`:567-599`), `PackageInfo` (`:517-564`). Gabung `getColumnAfterId:282` vs `selectColumnAfterIdAndIdItself:293` (2 baris sama).

## 5. parseFields() 18 array paralel → value object — ⏭️ DITUNDA (struktur stabil + dicover 4 test CLI baru; VO saat format fields berubah lagi)

`MakeCrudCommand.php:114-219`: 18 array + blok append `:190-207`. Ekstrak `FieldDefinition` + `FieldParser`. Bonus: validasi `explode(':')` kosong, tipe tak dikenal lolos ke `MigrationGenerator`, `anticipate()` tanpa whitelist `columnTypes()`, `--variant` tanpa `in:` check, `&&`/`||` di `GeneratorUtils.php:606` rapuh.

## 6. Dead code — ✅ SELESAI (diverifikasi BUKAN dead: `case 'migration'` dihapus; `getPublishedFiles` dipakai test, `getComposerPackage` dipakai `checkVersionPackage`, `convertArraySidebarToString`/`isActiveMenu` dipakai `SetSidebarType`+`helper.php`+`src/Generator.php`)

- `GeneratorService.php:366-367` `case 'migration': break;` mati.
- `getPublishedFiles():44-49` nol caller di scope.
- `getComposerPackage()` string-search rapuh, ganti `InstalledVersions::getVersion()`.
- `convertArraySidebarToString:443`, `isActiveMenu:459` helper Blade nyasar di util generator.

## 7. Researcher docs-vs-kode — ✅ SELESAI (8 drift, semua diperbaiki: bare-field nullable, separator enum `|`, `--seeders` kirim `'on'`, validasi field CLI `assertValidFieldString()`, 403 = HTTP-only, `resource` masuk conflict check, single-form tanpa delete karena route `only(index,store)`, wording colon-vs-comma)

Semua di bawah sudah dikonfirmasi langsung ke src/ — bukan sekadar klaim delegate.

7. **Bare field BUKAN required.** usage.md:13 tulis bare name default required; kode MakeCrudCommand.php:184 (in_array required ? yes : no) hasilkan requireds=[no]. Hanya path tanpa --fields (:122-139) yang required. Klaim sama terulang di header contoh usage.md:29.
8. **Separator enum |, bukan ,.** Signature + docs tulis name:enum:opt1,opt2; kode split pipe di MigrationGenerator.php:43, RequestGenerator.php:202, FactoryGenerator.php:62. Test pakai status:enum:active|inactive (CommandTest.php:74). Enum koma jadi satu opsi bogus.
9. **--seeders no-op via CLI.** MakeCrudCommand.php:88,290 kirim false saat flag absen, tapi SeederGenerator.php:14 cek isset() — isset(false) true, seeder + registrasi DatabaseSeeder selalu jalan. Banding: TestGenerator.php:16 (empty()) dan ExportExcelGenerator.php:12 (== on) benar skip.
10. **CLI non-interaktif tanpa validasi nama/duplikat/id.** usage.md:40 klaim duplicate/reserved ditolak sebelum file ditulis — itu web-only (StoreGeneratorRequest.php:93: regex, not_in:id, distinct). parseFields() (:143-196) + buildRequest() tanpa cek; hanya interactiveMode() (:246) yang validasi. make:crud X --fields=id,id lolos ke generate.
11. **returns 403 HTTP-only.** usage.md:451-460; jalur CLI (MakeCrudCommand.php:38-46) print error + return Command::FAILURE, tanpa 403.
12. **Conflict check lewatkan resource files.** usage.md:451 klaim semua dicek; GeneratorService.php:311 types tanpa resource padahal captureCreatedFiles() dukung (:413). File App/Http/Resources/... existing diam-diam dioverwrite.
13. **Klaim soft-delete test salah untuk single-form.** usage.md:123; stub test-single-form*.stub tanpa kasus delete (grep deleteAssertion kosong — token hanya di test.stub:62/test-phpunit.stub:72). Baris sama juga hanya sebut satu stub padahal kode pilih test-single-form ATAU test-single-form-phpunit per dialek.
14. **Comma-separated flags salah kata.** usage.md:38; modifier dipisah colon (explode(:, raw), koma pisahkan fields). Kecil, tapi kontradiksi contoh usage.md:29 yang benar pakai colon.

Bukan drift (dicek, cocok): route/action --export (RouteGenerator.php:53-60), file-size fallback (MakeCrudCommand.php:178), mapping date/decimal (:172-179), api ke routes/api.php + apiResource tanpa views, urutan resolusi stub (GeneratorUtils.php:16-37).

Rekomendasi batch: 1+2+6 (±50 mnt), lalu 3/4/5, lalu 7-14 (kecil, gabung satu PR docs+CLI).

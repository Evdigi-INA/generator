# Rekomendasi lanjutan — 2026-11-30

Kontekstual untuk paket `evdigi-ina/generator` setelah P0, P1, dan P2 (item 12–15) selesai.
Menyusul `docs/audit-2026-11-29.md` dan `docs/fix-priorities-2026-11-29.md`.
Status saat dokumen ini ditulis: `dev` @ `c46099b` + commit flaky-test, CI hijau (PHPUnit 8.2/8.3/8.4, Pint, PHPStan level 5).

Urutan di bawah berdasarkan risiko, bukan effort.

## 1. Bug rollback migrasi — XS

Saat `generate()` gagal, rollback menjalankan `migrate:rollback --path=...`. Output nyata dari test:

```
Rolling back migrations.
0001_01_01_000002_testbench_create_jobs_table ... Migration not found
0001_01_01_000001_testbench_create_cache_table ... Migration not found
0001_01_01_000000_testbench_create_users_table ... Migration not found
```

`migrate:rollback` menrollback **seluruh batch terakhir**, bukan hanya file yang digenerate. File lain di batch itu hanya "not found" karena sudah dihapus. Di aplikasi host, bila user menjalankan migration lain sesudah generator di batch yang sama, rollback generator dapat menghapus tabel yang tidak terkait.

Arah perbaikan: `--step=1`, atau catat batch id sebelum migrate lalu rollback batch tersebut. Wajib disertai test: paksa `generate()` gagal, pastikan tabel lama masih ada dan tabel baru hilang.

## 2. Dependency yang dipakai tapi tidak dideklarasikan — S

`composer.json` paket hanya menyatakan `php` dan `yajra/laravel-datatables-oracle`. Padahal `stubs/publish/**` dan `tests/TestCase.php` memakai:

- `spatie/laravel-permission`
- `laravel/fortify`
- `intervention/image-laravel`

CI sekarang hijau karena `composer update` menariknya lewat testbench. Begitu salah satu paket itu mengubah constraint, CI merah tanpa sebab yang jelas. Pilihan: deklarasikan di `require`/`require-dev`, atau pindahkan ke `suggest` + dokumentasi instalasi.

Catatan tambahan: `yajra` hanya dipakai kode yang di-publish (`stubs/blade/controllers/*`, `stubs/publish/controllers/*`), tidak oleh `src/`. Menaruhnya di `suggest` menghentikan pemaksaan paket pada host yang tidak memakai datatables.

## 3. PHPStan level 8 bertahap — M ✅ SELESAI 2026-12-02

Saat dokumen ini ditulis ada 129 error pada level 8 (mayoritas `missingType.iterableValue` dari `array $request`). Kini `phpstan.neon` sudah level 8 dan analisis bersih (0 error); detail di `docs/ide-lanjutan-2026-12-01.md` ("Status eksekusi: CI dan PHPStan level 8"). Bagian di bawah ini arsip kondisi 2026-11-30:

| Identifier | Jumlah |
|---|---|
| `missingType.iterableValue` | 102 |
| `argument.type` | 34 |
| `missingType.return` | 6 |
| `method.nonObject` | 5 |
| `return.type` | 2 |
| `offsetAccess.nonOffsetAccessible` | 2 |
| `foreach.nonIterable` | 1 |
| `missingType.parameter` | 1 |

Mayoritas `missingType.iterableValue` berasal dari `array $request` yang butuh `@param array<string, mixed> $request`. Bisa dibagi per folder dengan satu commit per langkah: `Enums`/`Exceptions` → `Commands` → `Generators` → `Http` → `tests`. Nilai nyata: `argument.type` pada generator berbasis string adalah tempat bug escaping (P0.2) bersembunyi.

## 4. Celah test yang masih terbuka — M

Belum ada test untuk:

- rollback (lihat item 1),
- jalur gagal: field `enum` tanpa opsi, FK ke tabel tidak ada,
- escaping dengan tanda kutip pada opsi enum atau default value,
- varian `api` dan `single-form` (sekarang hanya `default`),
- `generator:install simple` lalu generate (cache simple vs full),
- `MenuGenerator`/`PermissionGenerator` terhadap file yang sudah dimodifikasi user.

## 5. Kesepakatan format `--fields` vs kode — S ✅ DIPUTUSKAN 2026-12-03: token bebas

Keputusan: **token bebas** — parser membaca modifier `required`/`unique` di posisi mana pun (`in_array`, `MakeCrudCommand.php:175-176`). Signature CLI diperbarui menjadi `name:type[:options]` dengan opsi per-tipe: enum → `name:enum:opt1,opt2`, file → `name:file:image[:sizeKB]` / `name:file:mimes:pdf|docx[:sizeKB]`, foreignId → `name:foreignId:RelatedModel`. Dokumen ini (`rekomendasi §5`) dan `docs/ide-lanjutan-2026-12-01.md` yang menyebut format posisi `name:type:params:validation` adalah arsip perdebatan dan tidak berlaku lagi; acuan kini `docs/usage.md` + teks bantuan `make:crud --help`.

Pilih salah satu: perbaiki parser sesuai dokumentasi, atau ubah dokumentasi menjadi `name:type:params` dengan `required`/`unique` sebagai token yang dicari di semua posisi.

## 6. Item 16 — dedupe — L

`StoreSimpleGeneratorRequest` vs `StoreGeneratorRequest`, `Generator` vs `GeneratorUtils`, rewrite `config/generator.php` memakai `var_export`. Mulai dari yang paling sering berubah: satukan aturan validasi generator ke satu trait/abstract class, karena di area itu bug P0.3 (foreignId terakhir) dan P1.7 (enum/FK null) sebelumnya muncul.

## 7. Pengerasan CI — XS

- cache composer (`ramsey/composer-install` atau `actions/cache`),
- `concurrency: cancel-in-progress` agar push berurutan tidak menumpuk run,
- `composer validate --strict`,
- satu job `composer update --prefer-lowest` supaya batas bawah constraint tidak diam-diam rusak.

## 8. Sisa fitur setengah jadi — M

Opsi target livewire/inertia sudah dihapus dari command dan `docs/usage.md`, tetapi UI web belum diperiksa. Kalau form generator masih menampilkan pilihan tersebut, user bisa memilih varian yang stub-nya tidak ada. Perlu diperiksa di `views/generator/**` dan `config/generator.php`.

## Kalau harus pilih tiga

**1, 2, 5** — ketiganya kecil, dan ketiganya bug diam yang tidak terlihat dari status test hijau.

## Yang belum diperiksa

- Apakah UI web masih menawarkan target livewire/inertia.
- Apakah ada perilaku `intervention` yang bergantung pada constraint versi tertentu.
- Perilaku generator pada aplikasi host setelah publish `full` (hanya diuji lewat testbench).

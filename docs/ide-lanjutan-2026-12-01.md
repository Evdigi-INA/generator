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

10. **Path traversal di nama model** — `setModelName()` mengambil segmen terakhir dan `getModelLocation()` menyusun path; input `../../evil` perlu diuji eksplisit.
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

# Rencana Kerja Revisi UAT: Reimbursement per Object

Tanggal: 1 Desember 2026. Status: tahap 1, 2, dan 5 dikerjakan di branch `feature/reimbursement-uat-r2` (lihat bagian 0). Bagian 1 sampai 9 menggambarkan keadaan sebelum pengerjaan.

## 0. Pembaruan setelah pengerjaan

- Selesai di lokal: G1 (Object dikunci setelah diajukan), G2 (pengganti PM terpisah, migrasi `2026_12_01_000001`), G3 (peran milik pemohon dialihkan; langkah PM wajib), G5 (pemohon tidak bisa menyetujui langkah Object, Reimbursement dan Cash Advance), G6, sebagian G8 (`Office Approver`), G9. Ditambah: satu baris Plan Cost hanya untuk satu alokasi, log perubahan dana Office, pilihan Object tanpa nilai bawaan, hint dan bantuan di Settings.
- Keputusan yang dipakai sementara (belum dikonfirmasi pengguna): K2 Fithriya menyetujui menggantikan admin (bila ia pemohon, langkah admin dilewati), K3 pengganti PM terpisah dan wajib, K4 tidak diubah, K5 PR dan PO di luar putaran ini. K1 (CA banyak item) belum dikerjakan.
- Lingkungan uji: `UatReimbursementSeeder` pada database lokal, `docs/HRGA/tools/reimbursement-uat-matrix.php` (18 skenario lulus), panduan `docs/guide/Panduan-Reimbursement-per-Object.docx`.
- Anggaran: Project di Plan Cost project; Support di Plan Cost kontrak (`delivery_support_costs`), belum dibaca aplikasi; Office di Settings.
- Putaran uji pengguna (1 Desember, siang): ditambah izin `general.reimbursement.charge-any` (migrasi `2026_12_01_000002`), tim Delivery Support sebagai tim tiket, dana per kontrak support (`contract`, mengikuti `delivery_support_costs`), pesan saat daftar tiket atau dokumen kosong.
- Bug yang ditemukan lewat uji browser dan diperbaiki: approver dari Object mendapat "Akses ditolak" setelah menyetujui atau menolak (`CheckMenuOrDesignatedApprover`, halaman modul dan halaman My Approvals). Middleware ini juga melayani Cash Advance, CA Report, Purchase Request, Overtime, dan modul Legal.
- Belum: G4, G7, sisa G8, tahap 4 dan 6.

Dokumen terkait: `charged-object-and-auto-signatories.md` (rancangan awal), `ROLLBACK-reimbursement-object-fund.md`, `docs/HRGA/test-guide/Panduan-Pengujian-Objects-and-Funds.docx`.

## 1. Hasil pemeriksaan merge

- Tidak ditemukan isi fitur Object, dana, atau approver otomatis yang hilang atau kembali ke versi lama karena merge. Dari 152 berkas pada rentang commit fitur (`8f0fc404..83710bd7`), 97 identik. Berkas yang berbeda berasal dari perubahan lanjutan (penguncian approval, tema musiman, pengaturan sidebar, dan lainnya).
- Konflik pada merge `0830ae0a` di `ReimbursementService.php` dan `CashAdvanceService.php` diselesaikan dengan benar.
- Migrasi `2026_11_19_000001` sampai `000004` dan `2026_11_20_000001` sudah jalan di database lokal.
- Test otomatis terkait lulus: Reimbursement (feature 29, unit 26), Cash Advance feature 8, konfigurasi bantuan 5. Tampilan belum diuji di browser pada pemeriksaan ini.
- Fitur ini **tidak ada di `eco_new` dan `aldy_eco`**. Server yang dibangun dari `eco_new` tidak akan memilikinya.

## 2. Penyebab tampilan masih versi lama (database lokal)

| Pengaturan | Kondisi |
|---|---|
| Saklar Object untuk Reimbursement dan untuk Cash Advance | Keduanya mati |
| Data `Branch` (dipakai Object Office) | 0 baris |
| Penanggung jawab Office | Belum diisi |
| Fallback approver Project dan Support | Belum diisi |
| Dana, aturan akses | Belum diisi |
| Langkah Approval Workflow | Semua hanya ke role `EC Administrator` (1 orang); `Accounting` dan `Cashier` belum diatur |

Saat saklar mati, aplikasi memang menampilkan form lama (kolom `Branch`, pilihan approver). Ini kesimpulan untuk database lokal. Kondisi server belum diperiksa.

Data project di database lokal: 38 project terbuka, 33 belum punya Project Admin, 23 belum punya Project Manager. Tiket: 1.532 dari 1.571 punya Ticket Lead.

## 3. Status per kebutuhan

| No | Kebutuhan | Reimbursement | Cash Advance | CA Report | PR dan PO |
|---|---|---|---|---|---|
| 1 | Approver dan cashier otomatis, diatur di Settings | Ada, mati | Ada, mati | Ikut CA | PR sebagian; PO belum |
| 2 | Lebih dari 1 item | Ada, tiap item boleh beda Object | Belum: 1 nominal, 1 Object | Banyak baris, tanpa Object | Banyak item |
| 3 | `Branch` menjadi Object (Office, Support, Project) | Ada, mati; masih ada sisa teks `Branch` | Ada, mati | Belum di baris | Belum |
| 4 | Project hanya yang diikuti, tiket hanya yang ditangani, Office umum | Ada, mati | Ada, mati | Belum | Belum |
| 5 | Project lewat Project Admin lalu Project Manager; tanpa admin ke Fithriya | Ada, mati; fallback belum diisi | Sama | Ikut CA | Belum |

Pengaturan fallback sudah tersedia di `Reimbursement Settings` bagian `Objects and Funds`. Data Fithriya ada dan aktif di database lokal. Namanya tidak ditanam di logika aplikasi, dan tetap sebaiknya begitu.

## 4. Celah dan bug

| Kode | Prioritas | Temuan |
|---|---|---|
| G1 | Tinggi | HR mengedit Reimbursement dan mengganti Object: approver tidak disusun ulang dan dana tidak diperiksa ulang. PM project baru tidak pernah menyetujui. Terkonfirmasi di `ReimbursementService::update`. |
| G2 | Tinggi | Fallback admin dan PM memakai satu isian. Bila project tanpa admin dan tanpa PM, orang yang sama digabung menjadi satu langkah, sehingga tidak ada persetujuan PM. |
| G3 | Tinggi | Pemohon yang sekaligus approver dilewati tanpa pengganti. |
| G4 | Sedang | Baris CA Report masih memakai `Branch` atau `Project` lama, sehingga bisa berbeda dari Object CA induknya. |
| G5 | Sedang | Role sebagai fallback atau penanggung jawab Office tidak dikecualikan untuk pemohon, sehingga ada peluang menyetujui dokumen sendiri. |
| G6 | Sedang | Pencarian PM dari anggota project mengabaikan tanggal mulai dan selesai penugasan. |
| G7 | Rendah | Pratinjau approver hanya membaca 50 item pertama. |
| G8 | Rendah | Sisa teks `Branch` (header pengajuan, cetak CA, nama langkah `Branch Approver`, kolom impor `branch_code`). Impor Reimbursement belum bisa Project atau tiket. |
| G9 | Rendah | Belum ada test otomatis untuk penentu approver dan aturan akses Object. |

Temuan G2 sampai G8 berasal dari pembacaan kode dan belum direproduksi. Setiap temuan direproduksi dengan test sebelum diperbaiki.

Ditunda dari rancangan awal: **Purchase Order** (Object dan penandatangan otomatis). Saat ini `Approver` di form PO masih wajib diisi manual. Ini harus diingatkan setelah CA dan Reimbursement selesai.

## 5. Keputusan yang diperlukan

| Kode | Pertanyaan | Rekomendasi |
|---|---|---|
| K1 | "Lebih dari 1 item": apakah Cash Advance juga harus bisa banyak item dengan Object berbeda? | Ya, supaya sama dengan Reimbursement. Ini pekerjaan terbesar (database, form, approval, dana, CA Report). |
| K2 | "Kalau tidak ada admin, yang request Fithriya": Fithriya menyetujui menggantikan admin, atau Fithriya yang membuatkan pengajuan? | Menyetujui menggantikan admin. Dipilih sebagai orang di Settings, bisa diganti tanpa ubah kode. |
| K3 | Bila project tidak punya PM, atau PM adalah pemohon, siapa yang menyetujui? | Fallback PM terpisah dari fallback admin. Persetujuan PM wajib dan tidak boleh hilang. |
| K4 | Cash Advance untuk tiket Support: perlu persetujuan Ticket Lead, atau cukup notifikasi? | Tetap persetujuan (perilaku sekarang), karena memakai dana. |
| K5 | PR dan PO masuk putaran ini? | Tidak. Dikerjakan setelah Reimbursement dan CA lulus UAT. |

## 6. Tahapan pengerjaan

| Tahap | Isi | Bergantung pada | Selesai bila |
|---|---|---|---|
| 0 | Samakan `aldy_merge` dengan remote (fast-forward), buat branch kerja baru | Persetujuan | Test yang ada tetap lulus |
| 1 | Lingkungan uji: database uji terpisah, data contoh, akun tiap peran, saklar dinyalakan di database uji | Tahap 0 | Alur Object bisa dicoba dari awal sampai disetujui |
| 2 | Perbaiki G1, G2, G3, G5, G6, disertai test (G9) | K2, K3 | Test baru gagal sebelum perbaikan dan lulus sesudahnya |
| 3 | CA Report mengikuti Object CA (G4); sisa teks `Branch` (G8); G7 | Tahap 2 | Tidak ada pilihan `Branch` lama saat saklar menyala |
| 4 | Cash Advance banyak item | K1, K4 | Skenario CA multi item lulus, termasuk settlement CA Report |
| 5 | Panduan EN dan ID, panduan uji, naskah konfigurasi server | Tiap tahap | `guide-check` tanpa galat |
| 6 | PR dan PO | K5 | Direncanakan terpisah |

Praktik yang dipakai: perbaikan disertai test, migrasi hanya menambah dan bisa dibatalkan, saklar tetap ada sebagai jalan mundur, dokumen lama tidak diubah alurnya, hak akses diperiksa di server, dan panduan diperbarui di perubahan yang sama.

Jangan menjalankan `demo:object-funds` atau skrip e2e pada `db_hcm`. Skrip e2e hanya untuk `rb_scratch`. Perintah `migrate` pada petunjuknya tidak memiliki pengaman, jadi pastikan nama database aktif sebelum menjalankannya.

## 7. Konfigurasi sebelum UAT (di server uji)

1. Isi data `Branch` untuk Office beserta penanggung jawabnya.
2. Pilih fallback Project (dan Support) di `Objects and Funds`.
3. Atur langkah Approval Workflow untuk Accounting, Cashier, dan penyetuju akhir dengan role yang benar.
4. Lengkapi Project Manager dan Project Admin pada project yang masih kosong.
5. Pastikan setiap approver punya tanda tangan di data induk Employee.
6. Isi dana per Object bila pengecekan dana dipakai.
7. Nyalakan saklar Reimbursement, lalu Cash Advance setelah Reimbursement lulus.

## 8. Rencana pengujian

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| T1 | Form pengajuan saat saklar menyala | Tidak ada isian approver, accounting, cashier; ada pilihan Object `Office`, `Support`, `Project` |
| T2 | Satu dokumen berisi item Office, Support, dan Project | Approver gabungan benar, orang yang sama tidak ganda |
| T3 | Anggota project mencari project | Hanya project yang diikuti; permintaan langsung ke project lain ditolak server |
| T4 | Support mencari tiket | Hanya tiket sebagai lead atau anggota |
| T5 | Office | Semua pemohon bisa memilih branch |
| T6 | Project lengkap | Urutan Project Admin lalu Project Manager, keduanya mendapat notifikasi pada gilirannya |
| T7 | Project tanpa admin | Langkah admin jatuh ke Fithriya, PM tetap menyetujui |
| T8 | Project tanpa PM; PM sebagai pemohon | Sesuai keputusan K3; persetujuan PM tidak hilang |
| T9 | HR mengganti Object setelah diajukan | Approver dan dana dihitung ulang (setelah G1) |
| T10 | Dana kurang, kebijakan `Warn` dan `Block` | `Warn` meminta alasan, `Block` menolak |
| T11 | Setujui sampai selesai, lalu Finance `Void` | Dana berkurang saat disetujui penuh, kembali saat dibatalkan |
| T12 | Dua approver menekan setuju bersamaan | Dana tidak terpotong dua kali |
| T13 | Cash Advance lalu CA Report | Object terbawa, dana menyesuaikan nilai yang dilaporkan |
| T14 | Saklar dimatikan | Alur lama berjalan; dokumen yang sudah dibuat dengan Object tetap memakai Object |

## 9. Isian laporan UAT

| No | Laporan UAT | Penyebab yang ditemukan | Solusi | Status |
|---|---|---|---|---|
| 1 | Approver, cashier, dan lainnya masih diisi manual | Fitur approver otomatis belum diaktifkan dan belum dikonfigurasi | Mengaktifkan penentuan approver otomatis yang diatur di Settings | Perlu konfigurasi dan uji |
| 2 | Pilihan `Branch` perlu menjadi Object dan bisa lebih dari 1 item | Konsep Object belum diaktifkan; Cash Advance masih 1 item | Mengaktifkan Object `Office`, `Support`, `Project` per item pada Reimbursement; Cash Advance multi item menunggu keputusan | Dalam perencanaan |
| 3 | Project dan tiket harus sesuai keterlibatan user | Pembatasan sudah ada, tetapi mengikuti konsep Object yang belum aktif | Mengaktifkan pembatasan di pencarian dan di server | Perlu konfigurasi dan uji |
| 4 | Reimbursement project harus diketahui dan disetujui Admin dan Manager; tanpa admin ditangani Fithriya | Fallback belum diisi; ada celah saat PM kosong atau HR mengganti Object | Mengisi fallback dan memperbaiki celah persetujuan PM | Dalam perencanaan |
| 5 | Support perlu memilih nomor tiket | Pemilihan tiket sudah ada, tetapi belum aktif | Mengaktifkan pencarian tiket sesuai tiket yang ditangani | Perlu konfigurasi dan uji |

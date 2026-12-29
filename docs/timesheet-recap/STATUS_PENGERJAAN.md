# Status pengerjaan Approval TS, Timesheet Recap, dan Master Rate

Diperbarui: 24 Desember 2026. Branch `aldy_ts-approval-recap` (dari `aldy_prd_aws`). Target deploy: Januari 2027. Belum ada yang di-commit.

## Sumber permintaan

`Project Manager Approval 2.docx` dan `Contoh Table Master Rate + Rekap TS (1).xlsx`, ditambah jawaban keputusan lewat percakapan. Peta semua butir dan simulasi menu ada di artifact "Rencana Approval TS dan Rekap Rate".

## Keputusan yang berlaku

- Approval per paket (karyawan + project + periode), level bisa diatur, bawaan Project Manager lalu Project Owner. Tanpa PM, Owner menyetujui. Approve milik sendiri nyala dulu (bisa dimatikan). Cadangan bawaan Project Owner.
- Alur baru untuk submit periode 21 Des 2026 sampai 20 Jan 2027, per project percontohan. Di luar itu alur lama.
- Recap hanya timesheet project Approved. Type manual, terwarisi antar periode untuk karyawan + project + presence yang sama.
- Tipe lembur belum bisa dipilih. Project Name maksimal 42 karakter, Description 1000. Hak per role project ditunda.
- Tanpa Prepared by; satu tanda tangan Approved by (bawaan Arbin, Head RPMO).

## Tahap

| Tahap | Isi | Status |
|---|---|---|
| 0 | Branch dari `aldy_prd_aws` | Selesai |
| 1 | Master Rate: tabel, seed dari Excel, versi, tab, izin, guide | Selesai; migrasi sudah jalan di DB lokal |
| 2a | Tab Recap: data Approved per periode, Type manual dan pewarisan, rate dan total, filter, izin Edit Type | Selesai; menunggu uji tampilan di browser |
| 2b | Settings (simbol, pengali, desimal, Approved by dan jabatan), Preview, Print, Export Excel dan PDF dengan pilihan kolom, blok tanda tangan | Selesai; menunggu uji tampilan. Template kolom tersimpan belum dibuat |
| 3 | Mesin approval bertingkat dan menu Pengaturan alur | Selesai: tabel paket dan langkah, penentuan penyetuju, alur status, halaman Management > Flow > Timesheet Approval. Belum terhubung ke tombol Submit dan Approve (itu Tahap 4) |
| 4 | Antrean approve per paket, Approve semua, integrasi submit/approve/reject, notifikasi | Selesai: halaman Calendar > Timesheet Approval, submit membentuk paket, approve terakhir menjadikan baris Approved, reject dengan alasan, notifikasi lonceng, approve lama diblokir di project pilot. Menunggu uji dengan login sungguhan |
| 5 | Project Name 42 karakter dan Description 1000 karakter | Selesai: batas di server (form, edit, edit cepat, impor), maxlength dan penghitung di form tambah dan ubah, nama lama yang lebih panjang tetap boleh bila tidak diubah |
| 5b | Revisi UI Recap dan Master Rate | Selesai: filter lebar dan otomatis (tanpa tombol Search, hasil dimuat tanpa reload), Export satu menu (Excel, PDF, Preview, Print) memakai pemilih kolom yang sama dengan export lain, Settings dengan pilihan satuan rate, Master Rate dengan penanda sel berubah dan status versi, pesan berbahasa Inggris |
| 6 | Guide lengkap, panduan UAT, rilis dengan saklar | Selesai: `PANDUAN_UJI.md`, seeder `TimesheetApprovalUatSeeder`, `PANDUAN_RILIS.md` (urutan deploy, izin, saklar, uji asap, rollback), tes menyeluruh (669 tes, 2 gagal lama yang tidak terkait). Belum: screenshot di guide (butuh database sementara sesuai `_IMAGES.md`) |

## Berkas Tahap 1 dan 2a

- Migrasi: `2026_12_23_000001` (tabel rate), `000002` (menu), `000003` (pilihan Type dan izin Edit Type), `000004` (izin Export dan Settings).
- `app/Services/TimesheetRecapSettings.php`, `app/Exports/TimesheetRecapExport.php`, `resources/views/reporting/timesheet-recap-report.blade.php` (dipakai Preview, Print, PDF).
- `app/Services/TimesheetRateService.php`, `TimesheetRecapService.php`, `app/Http/Controllers/TimesheetRecapController.php`.
- `resources/views/reporting/timesheet-recap.blade.php`, menu di grup Reporting > Project pada `dashboard.blade.php`.
- Guide `191-report-timesheet-recap.md` (en dan id).
- Tes: `tests/Unit/TimesheetRateServiceTest.php`, `TimesheetRecapServiceTest.php`.

## Tahap 3 dan perbaikan grade

- Migrasi `000005` (tabel `timesheet_approval_batches` dan `timesheet_approval_steps`), `000006` (menu Timesheet Approval).
- `app/Services/TimesheetApprovalFlow.php`, `app/Http/Controllers/TimesheetApprovalFlowController.php`, `resources/views/management/flow/timesheet-approval.blade.php`, guide `192-mg-flow-timesheet-approval.md`, tes `TimesheetApprovalFlowTest.php`.
- Grade: master ada di tabel `grades`, tetapi grade per karyawan hanya kolom `employee_hr_profile.grade_id` yang belum punya layar isian (0 dari 23 profil terisi). Recap sekarang memakai grade profil HR, dan bila kosong memakai Level Certification tertinggi di Employee Qualification (ditandai "from qualification"). Level yang tidak ada di master, mis. "Trainee", tidak ditebak.
- Catatan build: `public/build` ikut di git. Kelas Tailwind baru tidak ada di CSS lama, jadi halaman baru memakai gaya inline. Jalankan `npm run build` saat rilis bila ingin kelas baru ikut.

## Tahap 4 dan data demo

- Migrasi `000007` (menu `calendar.timesheet-approval`). Berkas: `TimesheetPackageApprovalController.php`, `resources/views/calendar/timesheet-approval.blade.php`, guide `193-calendar-timesheet-approval.md`. Kait di `TimesheetController` (submit, approve, reject) dan `TimesheetReviewController` (edit setelah approval).
- Alur: submit satu baris di project pilot membuat atau melanjutkan paket. Baris tetap `submitted` sampai level terakhir menyetujui, lalu semuanya `approved`. Reject membuat baris `rejected` beserta alasan. Penyetuju butuh izin menu `Timesheet Approval` di Menu Access.
- Data demo: seeder `TimesheetDemoSeeder` kini menamai konsultan demo "... - Demo" dan memberi grade bervariasi (Management Trainee sampai Expert). Database lokal sudah disesuaikan, termasuk DEMO41 sampai DEMO43.
- Data nyata lokal: 264 karyawan, 0 grade di profil HR, 105 punya Level Certification (83 bisa dipetakan ke master, 22 hanya "Trainee" atau sejenis).
- Dua tes lama di folder Unit gagal sebelum perubahan ini (env() di partial seasonal, dan kecocokan teks MandaysController), tidak terkait paket ini.

## Tahap 5

- `DeliveryProject::MAX_LENGTHS` name 42 dan description 1000; `lengthRule` kini berlaku untuk semua kolom, dengan teks lama yang tidak diubah tetap lolos. Di data lokal 43 dari 63 project punya nama lebih dari 42 karakter (terpanjang 113), jadi aturan "tidak diubah tetap boleh" wajib. Tidak ada perubahan skema. Guide enam topik diperbarui, tes `DeliveryProjectLengthRuleTest.php`.
- Pemotongan nama lama di form Timesheet Review tetap di 60 (`SOFT_LENGTHS`).

## Cara cek dan uji

1. Tes: `php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/phpunit tests/Unit/TimesheetRateServiceTest.php tests/Unit/TimesheetRecapServiceTest.php tests/Unit/Guide`
2. Tes tambahan: `tests/Unit/TimesheetRecapSettingsTest.php`.
3. Guide: `php docs/HRGA/tools/guide-check.php` (harus 0 galat).
4. Manual: login EC Administrator, buka `Reporting` > `Project` > `Timesheet Recap`. Pilih period yang punya timesheet Approved, pilih Type, cek Rate dan Total. Buka tab `Master Rate`, simpan versi baru, cek riwayat.
5. Catatan data: di DB lokal belum ada karyawan dengan grade di profil HR, jadi Rate tampil `grade not set` sampai grade diisi.

## Rencana lanjutan

Tahap 3 dan 4 dengan saklar fitur, lalu 5 dan 6. Izin menu baru hanya aktif untuk EC Administrator sampai diberikan lewat Menu Access (Josephine, Fithriya, Arbin). Tanda tangan Arbin perlu diunggah sebelum UAT.

## Revisi UI Recap dan Master Rate (24 Des 2026)

- Tampilan: `resources/views/reporting/timesheet-recap.blade.php`, hasil tabel di `resources/views/reporting/partials/timesheet-recap-results.blade.php` (dimuat lewat permintaan AJAX, controller mengembalikan partial itu).
- Jenis export baru `timesheet_recap` di `app/Support/ExportColumns.php` (kolom diambil dari `TimesheetRecapController::COLUMNS`).
- Audit query: `TimesheetRecapService::rows` hanya membaca, jumlah query tetap (tanpa N+1), tidak menyentuh tabel timesheet selain SELECT. Menu dan izin baru terpisah dari menu lain.
- Data uji: `php artisan db:seed --class=TimesheetApprovalUatSeeder`. Panduan: `docs/timesheet-recap/PANDUAN_UJI.md`.

## Revisi lanjutan (24 Des 2026)

- Pewarisan Type: kini juga memeriksa grade. Kolom baru `timesheet_recap_types.grade_id` (migrasi `2026_12_24_000001`), diisi saat Type dipilih; Type periode lama hanya ikut bila grade karyawan masih sama. Project beda tetap kosong. Tes baru di `TimesheetRecapServiceTest`.
- Export: PDF, Preview, Print memakai header merah, Rate dan Total satu baris rata kanan, tanpa tulisan "Approved project timesheets only", A4 landscape dengan margin sendiri, toolbar tidak ikut tercetak. Excel: header merah, Days/Rate/Total angka berformat uang, baris Grand total.
- Data uji: `TimesheetApprovalUatSeeder` kini juga membuat riwayat November 2026 (kasus pewarisan Type: sama, beda project, beda grade). Panduan: `PANDUAN_UJI.md`.

## Revisi 28 Des 2026

- Audit approval timesheet project lama vs baru: tidak tumpang tindih (API approve/reject lama menolak baris project pilot). Daftar approval lama kini menandai baris pilot (ikon lapis, tanpa checkbox): `via_package` di `TimesheetController::submittedForApproval` dan `public/js/calendar-timesheets.js`.
- Plan Cost urut otomatis menurut kode: `app/Services/PlanCostOrganizer.php`, dipakai `DeliveryProjectCostController` (index, export, monthly, store, update), perintah `php artisan plancost:tidy [--apply] [--move] [--project=]`, tes `PlanCostOrganizerTest`.
- Catatan pembaruan User Guide (belum diterapkan): `CATATAN_PANDUAN_PENYESUAIAN.md`.

## Revisi lanjutan 28 Des 2026 (inbox approval, uji klik)

- Halaman `Calendar` > `Timesheet Approval`: lebar penuh dan kartu bergaya sama dengan Timesheet Review; filter Search (nama, ECI, project, IO), Project, Period, Result (History), Clear filters, daftar berganti langsung, History 25 paket per halaman. Lencana "waiting for you" ikut diperbarui lewat header `X-Waiting-Count`. Alasan penolakan kosong kini pesan di jendela (bukan alert).
- Performa: antrean set-based (sekitar 11 query per muat), ringkasan massal, persetujuan akhir dan perubahan status baris dalam satu transaksi, submit serentak diserialkan (kunci baris karyawan).
- Halaman Timesheets lama: petunjuk menuju Timesheet Approval; kolom Period tidak terpotong.
- Seeder `TimesheetApprovalUatSeeder` kini bisa diulang setelah uji klik (baris kembali submitted, paket lama dibersihkan). `PlanCostUatSeeder` untuk Plan Cost acak di TSDEMO-02.
- Uji klik di browser (data demo lokal): search, filter, Approve, Reject (kosong dan berisi alasan), Approve selected, Details, History, Plan Cost (urut, pindah induk lewat edit kode, sub-item 102). Tes otomatis: 680 tes, 678 lulus, 2 gagal lama tidak terkait.
- Panduan PDF: `docs/timesheet-recap/PANDUAN_PENGGUNA_TIMESHEET_V2.pdf` (25 halaman, memuat alasan alur, Plan Cost, data uji, skenario A sampai C). Versi pertama dipertahankan.
- User Guide di aplikasi belum diubah (menunggu perintah akhir); catatan di `CATATAN_PANDUAN_PENYESUAIAN.md`.

## Data uji berlapis dan lencana menunggu (29 Des 2026)

Rencana kerja: data uji approval bertingkat yang beragam, akun penyetuju demo dan akun asli, lencana jumlah menunggu di sidebar, dan pengamanan query serta performa.

Selesai:
- `TimesheetApprovalScenarioSeeder` (dipanggil otomatis oleh `TimesheetApprovalUatSeeder`): 7 project TSAPR (normal 2 level, tanpa PM, PM sama dengan Owner, PM mengisi sendiri, level 1 selesai, ditolak lalu submit ulang, penyetuju belum lengkap). Menolak berjalan di production, aman diulang, dibersihkan juga oleh `TimesheetDemoCleanupSeeder`.
- Akun penyetuju: DEMOPM, DEMOFER, DEMOREV, DEMOADMIN (role demo "Demo Timesheet Approver", hanya izin lihat menu Timesheet Approval). Akun asli: variabel `DEMO_PM_ECI` dan `DEMO_OWNER_ECI`. Volume: `DEMO_APPROVAL_VOLUME=N`.
- Lencana kuning di sidebar (Calendar dan Timesheet Approval), satu query berindeks, hanya untuk pemegang menu, tidak pernah merusak halaman (`waitingBadge`), ikut turun saat Approve atau Reject.
- Antrean dibagi 50 paket per halaman (`queuePage`), ringkasan paket memakai satu query timesheet untuk semua period (sebelumnya satu per period), Approve selected maksimal 50.
- Hasil ukur dengan 304 paket menunggu: 15 query dan sekitar 20 ms di sisi server per halaman antrean (sebelumnya 65 query dan HTML 728 KB).

Uji: `TimesheetApprovalFlowTest` 21 tes lulus; seluruh `tests/Unit` 682 tes, 680 lulus, 2 gagal lama yang tidak terkait; guide-check 0 galat. Uji klik di browser: lencana 9 turun ke 8 lalu hilang, paging, pencarian, Approve, Approve selected.

Berikutnya: Anda menjalankan skenario A sampai D di `PANDUAN_PENGGUNA_TIMESHEET_V2.pdf`. User Guide dalam aplikasi diperbarui saat Anda menyatakan pekerjaan selesai (lihat `CATATAN_PANDUAN_PENYESUAIAN.md`). Belum ada commit untuk pekerjaan ini.

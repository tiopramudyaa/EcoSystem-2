# Status pengerjaan Timesheet Review dan Delivery Project

Diperbarui: 15 Desember 2026. Branch `aldy_prd_aws`. Target: upload ke domain dev untuk testing dan UAT. Belum ada yang di-commit.

## Sumber permintaan

| Kode | Sumber |
|---|---|
| R1 | `Report TS 2.docx` (tim) |
| R2 | `Revisi lagi 2.docx` (tim) |
| T | Tambahan lewat percakapan |

## Tahap

| Tahap | Isi | Status |
|---|---|---|
| 1 | Judul `Onsite/Remote` menjadi `Presence` | Selesai |
| 2 | `Generate signature` di Timesheet Review | Selesai |
| 2b | Menu `Timesheet Signature` dihapus; `Settings`, pencarian, dan filter dirapikan; akun demo | Selesai |
| 3 | R2-3 sampai R2-7 Delivery Project | Selesai |
| 4 | R2-9 sampai R2-11 aturan Location di form isi timesheet | Selesai |
| 5 | R1-2, R1-4, R1-6, R1-7 header report, margin R1-12, kota GPS R1-10 | Selesai |
| 6 | R2-1 baris standar Plan Cost 210 sampai 250, R2-8 role `Coordinator Project` | Selesai |
| Akhir | User Guide semua perubahan (termasuk Delivery Project dan tampilan daftar baru), lalu panduan UAT lengkap | Selesai; menunggu uji pengguna |

## Aturan yang berlaku sekarang

- Tanda tangan diambil dari master data karyawan. `Prepared By` terisi kecuali ada entri rejected. `Approved By` terisi bila semua entri approved.
- `Approved By` = Project Owner; PM default Ferdinand Maruahal Halomoan (bisa diatur di `Settings`), dipakai juga sebagai default `Project Owner` project baru.
- Batas: `Project Name` 65, `Description` 40, `IO Number` 20, `Location Name` 28. Data lama yang lebih panjang tetap tersimpan selama teksnya tidak diubah. Berlaku juga pada import Excel.
- `Assignment Type` anggota tim: Main (bawaan), Additional, SubCon.
- Header report: `SAP Module` = level kualifikasi + modul anggota tim (mis. "Junior - FI"), `SAP Project Role` = role + Assignment Type, project = nama & deskripsi, customer = kode - nama. Tidak ada yang dipotong.
- Margin export dalam inci: kiri kanan 0,75, atas bawah 0,25.
- Location timesheet Project: Remote memilih `Rumah` atau `Kantor EC`; On-site memakai `Location Name` project dan terkunci. Project tanpa `Location Name` diisi bebas, maks 28. Diperiksa juga di server. Entri lama yang tidak diubah dibiarkan.
- Kota dari GPS ditambahkan di belakang isian karyawan pada report ("Rumah, Surabaya"), tidak menggantikan. Alamat yang tidak dikenali diabaikan.
- Batas Location 28 kini aktif bawaan. Bila `Settings` pernah disimpan, centang pemaksaan Location di `Settings` (di database lokal sudah dicentang).

## Keputusan 15 Desember (sudah diterapkan)

- `Coordinator Project` adalah pilihan role anggota tim tanpa hak akses tambahan (role tim memang tidak mengatur akses; akses diatur role akun di Control Center). Tidak mengisi kolom Project Manager. Bila tim ingin diperlakukan sebagai Project Manager, ubah di `DeliveryProjectController::PROJECT_ROLE_COLUMNS`.
- Plan Cost: baris 210 sampai 250 ditambahkan ke semua project tanpa mengubah baris lama. Nama yang sama tidak digandakan. Di data lokal 22 project lama kini punya kode ganda (mis. dua baris 210); dirapikan manual bila tim mau.
- Aturan Location berlaku juga di form koreksi Timesheet Review, kecuali On-site boleh diganti reviewer. Timesheet Non Project tidak terkena.
- Activity Detail tetap 130, tanpa potongan, tidak dipaksakan saat mengisi (bisa dicentang di `Settings`). Teks 130 karakter wajar muat di A4.

## Perbaikan 15 Desember

- Kotak `Period` di detail Timesheet Review menampilkan periode yang salah (selalu yang terbaru) walau datanya periode lain. Sudah diperbaiki; dropdown di `Settings` yang berpola sama ikut diperbaiki.

## Revisi berikutnya (feedback review, 15 Desember) - A1 sampai A4 selesai di lokal, belum commit

| No | Permintaan | Kondisi sekarang | Pekerjaan |
|---|---|---|---|
| A1 | `Presence` hanya `On-site` dan `Remote`, `Hybrid` dihapus | `Hybrid` ada di form isi dan form koreksi | Hapus dari kedua form, tolak di server, sesuaikan label, tes, guide, panduan UAT. Data lokal: 1 entri lama `hybrid`, dibiarkan |
| A2 | Remote: `Rumah` / `Kantor EC`; On-site: lokasi project; GPS tetap ada | Sudah berlaku; GPS wajib saat mengisi dan kota ditambahkan di report untuk keduanya | Tidak ada perubahan, cukup diuji ulang |
| A3 | Reviewer bisa menghapus lokasi GPS | Belum ada | Tombol hapus di Timesheet Review, izin `Edit`, wajib alasan, koordinat lama dicatat di audit log, tanda tangan periode hangus |
| A4 | Reviewer bisa mengubah lokasi | Remote bisa dipilih; On-site terkunci | Buka kunci On-site di form koreksi saja (disetujui; kosong tetap terisi lokasi project) |
| B1 | `Approved By` = Project Owner dulu; nanti bisa Project Manager project; tanpa nama pakai Ferdinand | Sudah ada di `Settings` (`Project Owner`, default PM, `Project team`), bawaan `Project Owner` | Tidak ada perubahan sekarang. Saat pindah ke Project Manager, putuskan apakah Co PM dan Lead tetap ikut urutan |

Di luar cakupan: `Delivery Method` project (`Hybrid` di data project) dan metode Support tidak diubah.

## Responsivitas dan performa (15 Desember, sore)

- Tombol konfirmasi di Timesheet Review kini langsung menampilkan `Saving...` / `Deleting...` / `Removing...`, mencegah klik ganda, lalu menutup jendela begitu server menjawab. Tombol `Remove all GPS` ditambahkan.
- Save di Create Timesheet lambat karena mencari alamat GPS ke layanan luar sebelum menjawab (1 sampai 2 detik, kadang lebih). Pencarian dipindah ke tugas terjadwal `timesheets:geocode-missing` tiap menit; Save kini sekitar 0,55 detik, sama dengan waktu dasar server lokal. Server dev wajib menjalankan scheduler (`schedule:work`).
- Terukur di lokal: semua endpoint Timesheet Review 410 sampai 530 ms, dengan 15 query untuk membuka satu form; waktu dasar satu request kosong sudah 490 ms. `/api/timesheets` mengirim seluruh timesheet yang boleh dilihat tanpa halaman (283 baris 660 ms untuk DEMOPM); untuk approver di data produksi yang besar ini perlu dibuat berhalaman (belum dikerjakan).

## Akun demo (password di `5-data-uji/BACA_DULU.md`)

`php artisan db:seed --class=TimesheetDemoSeeder`: DEMO11/12, DEMO21/22, DEMO31/32 (konsultan, satu pasang per tahap demo), DEMOPM, DEMOFER, DEMOREV, DEMOADMIN. Panduan demo dan UAT: `6-uat/Panduan_UAT.html`.

Data uji lama (TEST01 sampai 03, TESTMAX, project DEMO-0001 dan IO-MAX) sudah dihapus dari database lokal. Data asli tidak diubah.

## Panjang Project Name dan Description (2026-12-15)

Project Name disarankan 40 karakter dan Description 60, hanya sebagai peringatan (penghitung berubah oranye); teks lebih panjang tetap tersimpan (batas keras 255 dan 1000). Di report, keduanya dipotong di batas kata terakhir dengan `...` (`cutWords`), dan baris terakhir yang dipotong juga tidak lagi memotong kata. Ukuran huruf kolom Project menyesuaikan panjang teks.

## Tampilan detail Project dan Support disamakan (2026-12-16)

Hanya tampilan yang berubah; endpoint, export, tanda tangan, dan izin tidak disentuh. Detail Project dan Support sama-sama punya `Daily review` dan `Form preview`. Daily review diubah langsung di baris. Project menampilkan semua hari (termasuk kosong), Support hanya hari yang punya entri (tambah lewat `Add entry`). `Remove GPS` hanya di Project. Tabel Daily review dirapikan: kolom dan tinggi isian seragam, nama hari di bawah tanggal, tombol `+` selalu di kolom paling kanan, judul tabel menempel saat digulir.

## Sebelum uji di server dev

- `php artisan migrate` (menambah `2026_12_18_000001`, `000002`, dan `000003`; `000003` menambah baris Plan Cost ke project lama, backup database dulu), lalu `php artisan optimize:clear`.
- Unggah tanda tangan PM default lewat `Master` > `Employee Signatures`.
- Tanda tangan lama milik PM atau Lead project menjadi tidak berlaku bila approver sekarang Project Owner; generate ulang.
- `1-panduan/Panduan_Go_Live_Timesheet` dan contoh export di `2-contoh-hasil-export` belum memuat perubahan ini.

## Timesheet Review tab Support (2026-12-16, fase 1)

Tab `Support` di `Calendar` > `Timesheet Review` (tab `Project` tidak diubah). Form per karyawan per periode (21 sampai 20), satu baris per entri timesheet yang terhubung ke tiket, format "Timesheet Tiket - Internal EC", Excel dan PDF A4 landscape, bisa lebih dari satu halaman. Koreksi entri Support (tambah, ubah, hapus lewat tampilan Daily review) ikut dikerjakan pada 2026-12-16 atas permintaan. User Guide ditulis setelah fitur selesai diuji.

| Bagian | Berkas |
|---|---|
| Izin | migrasi `2026_12_19_000002`: menu `calendar.timesheet-review.support` (View, Create, Edit, Delete lewat Menu Access) dan fungsi `.export`, `.sign`, `.settings`; role `Timesheet Support Reviewer` |
| Tabel | migrasi `2026_12_19_000001`: `timesheet_support_signatures`, `timesheet_support_forms`, tiga indeks (`timesheets`, `delivery_support_activities`) |
| Data form | `TimesheetSupportFormService` (satu pencarian per jenis data, tanpa query per baris) |
| Tanda tangan | `TimesheetSupportSignatureService` (konsep sama dengan Project: master data karyawan, `data_hash`) |
| Halaman | `TimesheetReviewSupportController`, partial `calendar/partials/timesheet-review-support.blade.php`, route `calendar/timesheet-review/support/*` |
| Export | `TimesheetSupportFormExport`, `calendar/timesheet-review-support-pdf.blade.php` |
| Settings | Approved By, SAP PM / Coordinator (bawaan Antonius Cahyadi), panduan karakter per kolom, nomor form (mati bawaan, naik otomatis) |
| Data uji | `TimesheetSupportDemoSeeder` dan `TimesheetSupportDemoCleanupSeeder` (tiket TSSUP-, akun DEMO yang sama) |
| Tes | `tests/Unit/TimesheetSupportFormTest.php` |

Sebelum uji di server dev: `php artisan migrate`, `php artisan optimize:clear`, unggah tanda tangan Approved By lewat `Master` > `Employee Signatures`, beri role `Timesheet Support Reviewer` ke pengguna yang boleh memakai tab ini.


Tambahan 2026-12-16: tab Support punya tampilan `Daily review` (tiap hari periode, entri per hari, tombol lihat/ubah, tambah, hapus) dan `Form preview`. Izin Create, Edit, Delete memakai menu `calendar.timesheet-review.support`. Entri baru berstatus Submitted; mengubah entri Approved mengikuti pengaturan `approved_edit` Project (kirim ulang atau tetap Approved). Waktu tidak boleh bentrok dengan entri lain karyawan itu (Support maupun Project). Alasan wajib dan tercatat di Audit Log. Periode tertutup memakai status Support. Akun uji: `SUPPORT`, `SUPPORTAPP`, `SUPPORT1` sampai `SUPPORT4` (`TimesheetSupportDemoSeeder`).

Pembaruan 2026-12-16 (sore): export Support diubah ke A4 portrait (margin kiri kanan 0,75 inci, atas bawah 0,25 inci), tabel tidak lagi terpotong dan bisa lebih dari satu halaman. Entri Support memakai aturan menu Timesheets: bentrok jam hanya terhadap entri Project atau Non Project, jatah MD (`checkResolutionQuota`) dan batas MD per entri berlaku, kolom MD Consumed ada di form entri. Notifikasi memakai toast dashboard (kanan atas). Konfirmasi muncul sebelum simpan, hapus, export, generate signature, dan simpan Settings. `checkResolutionQuota` dan `checkPersonnelSubareaDayLimit` di `TimesheetController` diubah dari private ke public (isi tidak berubah).

Tambahan 2026-12-18: unggah tanda tangan punya dialog pratinjau sekaligus konfirmasi (`partials/signature-preview.blade.php`) dengan `Remove background`, `Sensitivity`, dan pilih warna latar; hasil dihitung ulang di server (`ImageSanitizer`, opsi dari `App\Support\SignatureOptions`), tanpa layanan luar. Unggah massal punya kotak `Remove background`. Jendela gambar tanda tangan menjadi popup. Perbaikan: dialog konfirmasi dan notifikasi `ts-dialogs` dipindah ke `body` supaya selalu di tengah layar. Teruji lewat tes unit dan halaman uji di browser; belum diuji di aplikasi lokal dengan login. Lanjutan hari yang sama: diuji di aplikasi lokal (admin dan karyawan demo di My Profile); saat menyimpan dialog tetap terbuka berlabel `Saving...`, `Remove` berlabel `Removing...`, notifikasi pindah ke toast dashboard (kanan atas), dan jawaban tanpa `success` dianggap gagal.

Temuan production 2026-12-18: unggah tanda tangan JPG menghasilkan `Server Error` (500), PNG berhasil. Penyebab: `Dockerfile` memasang ekstensi `gd` tanpa dukungan JPEG. Diperbaiki di `Dockerfile` (`libjpeg62-turbo-dev`, `libwebp-dev`, `docker-php-ext-configure gd --with-jpeg --with-webp`); baru berlaku setelah image dibangun ulang dan di-deploy. Pesan penolakan jenis dan ukuran berkas diperjelas. Build Docker belum diuji.

Uji izin lokal 2026-12-18 (My Profile): tanda tangan sendiri bisa disimpan tanpa izin menu apa pun. Memberi Basic Data `update` membuat karyawan bisa mengubah position, division, manager miliknya dan menghapus Basic Data sendiri lewat API (temuan, belum diubah).

My Signature 2026-12-18: halaman baru `/my-signature/manage` (menu di bawah nama), kartu di My Profile menjadi view only. Izin terpisah `my-profile.section.basic_data.signature.{view,create,update,delete}`, nonaktif kecuali EC Administrator. Deploy: build ulang image, `php artisan migrate`, lalu aktifkan izin di Menu Access.

Uji menyeluruh lokal 2026-12-18 (akun Putra): tanda tangan, submit, approve, generate, PDF/Excel berhasil; CRUD profil ditolak. Belum diuji: build Docker, production, tab Support. Halaman Management > Employee per bagian memuat satu permintaan per karyawan (lambat, sudah ada sebelumnya).

Revisi export 2026-12-21: nama berkas bisa diubah di dialog konfirmasi (default Nama_IONumber_Periode; Support: Nama_Support_Periode). PDF Project: margin atas tetap 0,25 inci dan baris harian mengisi halaman sehingga sisa bawah sekitar 0,17 sampai 0,21 inci (form sangat padat bisa sampai 0,40). Margin kanan terukur 0,72 inci karena lebar kolom tidak diubah. Belum di-commit.

Revisi PDF Project 2026-12-21 (sesudah pratinjau disetujui): baris harian kembali rapat, satu baris per hari periode (28 sampai 31), baris header SAP Module dan Timesheet Period dirapatkan, margin atas 0,25 inci serta kiri dan kanan 0,75 inci (kolom Activity dikurangi 0,7 mm). Ini menggantikan catatan baris yang membesar di atas. Excel tidak diubah. Belum di-commit.

Opsi Print 2026-12-21: tombol Print di tab Project dan Support mencetak PDF yang sama dengan tombol PDF tanpa mengunduh. Format, margin, dan PDF/Excel tidak berubah; baris tombol tab Project kini boleh turun baris. Dialog cetak nyata dan ponsel belum diuji. Belum di-commit.

QA 2026-12-21 (lokal): 287 halaman GET, alur dan hak akses Timesheet Review, tes 640 (2 kegagalan lama). Alur Timesheet Review sesuai. Temuan di luar fitur: export karyawan di Backup & Export galat 500 (sudah diperbaiki, AdminBackupController, 264 baris sesuai jumlah karyawan); /api/timesheets mengirim semua baris dan export tiket ZIP ribuan query (belum diubah).

Kota GPS 2026-12-22: awalan Kota, Kabupaten, Kab, Kab. dan sejenisnya dibuang dari nama kota (GpsCity), jadi Kota Bekasi dan Kabupaten Bekasi sama-sama Bekasi.

Project ID dan alasan 2026-12-22: form preview, PDF, dan Excel hanya menampilkan Project ID (nama project), label PROJECT ID; batas saran nama project di report naik dari 40 ke 60 karakter dan deskripsi tidak dicetak lagi. Settings baru Corrections per entry: Require a reason dan Ask for confirmation (default dua-duanya aktif) untuk Save, Add entry, Delete, Remove GPS satu entri; Save all changes dan Remove all GPS selalu wajib alasan; entri approved tetap menampilkan dialog. Revisi Location bebas dan Restore dibatalkan (tidak jadi diterapkan). Tes 642, 2 kegagalan lama. User Guide menyusul. Belum di-commit.

User Guide 2026-12-22: topik 117 (EN dan ID) diperbarui untuk Project ID saja (batas saran 60), kota tanpa Kota dan Kabupaten, Settings Corrections per entry (wajib alasan dan konfirmasi), serta topik 160 dan 161 untuk batas Project Name. guide-check 0 galat, tes Guide 42 lulus. QA ulang 2026-12-22: 287 halaman GET tanpa galat baru, alur Timesheet Review dan hak akses sesuai.

Rapikan header PDF 2026-12-22: baris ECLECTIC ID, PERSONAL NAME, PROJECT ID kini setinggi baris SAP Module (kelas rp di timesheet-review-pdf.blade.php, 3 baris berubah). Margin, font, kolom, Excel, dan preview tidak diubah (Excel dan preview sudah sama tinggi). Satu halaman untuk 28, 30, 31 hari. Tes 642, 2 kegagalan lama. Belum di-commit.

Judul dan Undo GPS 2026-12-22: judul form Project (preview, PDF, Excel, Print) menjadi Timesheet Project tanpa - Internal EC (tab Support tidak diubah). Remove GPS kini bisa dibatalkan: titik disimpan di timesheets.gps_original (migrasi 2026_12_22_000002, perlu php artisan migrate), tombol Undo (restore GPS) per entri dan Restore all GPS. Alasan restore satu entri mengikuti Settings, Restore all GPS selalu wajib alasan. Guide 117 EN dan ID diperbarui. Tes 644, 2 kegagalan lama. Belum di-commit.

Judul 2026-12-22 (lanjutan): judul form Project ditulis TIMESHEET PROJECT (huruf kapital) dan diletakkan di tengah area abu-abu di kanan logo, di preview, PDF, Print, dan Excel. Margin dan bagian lain tidak berubah. Seeder demo: hari Remote (Rumah) kini berGPS dengan kota (DEMO11 Yogyakarta, DEMO12 Sleman, DEMO21 Jakarta Selatan, DEMO22 Semarang, DEMO31 Bandung, DEMO32 Surabaya).

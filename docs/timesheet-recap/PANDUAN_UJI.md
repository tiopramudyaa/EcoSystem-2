# Panduan uji: Approval Timesheet, Timesheet Recap, Master Rate

Dipakai untuk UAT di database lokal atau dev. Semua langkah memakai data demo (nama berakhiran "- Demo"), jadi aman dan bisa diulang.

## 1. Persiapan

1. Siapkan data uji (aman diulang, menolak jalan di production):

   ```
   php artisan db:seed --class=TimesheetDemoSeeder
   php artisan db:seed --class=TimesheetApprovalUatSeeder
   ```

   Seeder kedua mengaktifkan approval bertingkat untuk 3 project demo (PM lalu Project Owner, mulai 21 Des 2026), membuat 6 paket approval dari timesheet demo yang berstatus submitted, dan mengisi Type pada 4 baris Recap periode Desember 2026 (sisanya sengaja kosong).
2. Akun demo ada di `TimesheetDemoSeeder` (ECI dan konstanta `PASSWORD` di file itu). Peran yang dipakai:

   | ECI | Nama | Peran di uji |
   |---|---|---|
   | DEMOPM | Rina Kartika - Demo | Project Manager (level 1 approval) |
   | DEMOFER | Ferdinand Demo | Project Owner (level 2 approval) |
   | DEMOADMIN | Agus Setiawan - Demo | Admin demo |
   | DEMO11, DEMO12, DEMO21, DEMO22, DEMO31, DEMO32 | Konsultan demo | Pemilik timesheet |

3. Izin menu (Control Center > Menu Access). Administrator EC sudah punya semuanya. Untuk role lain centang:
   - Reporting > Timesheet Recap, lalu `Master Rate`, `Edit Type`, `Preview, Print and Export`, `Settings`.
   - Management > Flow > Timesheet Approval (pengaturan alur).
   - Calendar > Timesheet Approval (untuk PM dan Project Owner).
4. Tanda tangan Approved by: unggah gambar tanda tangan Head RPMO di data karyawan, lalu pilih orangnya di Timesheet Recap > Settings. Tanpa ini laporan tetap jalan, hanya tanda tangannya kosong.

Project demo: **Implementasi SAP S/4HANA Finance (Demo 1 Pribadi)**, **Rollout SAP MM dan Warehouse (Demo 2 Tim)**, **Upgrade SAP S/4HANA Nasional (Demo 3 Atasan)**. PM semuanya Rina Kartika, Project Owner semuanya Ferdinand Demo.

## 2. Master Rate (tab Master Rate)

| No | Langkah | Hasil yang benar |
|---|---|---|
| M1 | Buka Reporting > Project > Timesheet Recap, tab Master Rate. | Ada 1 versi "Effective 01 Jan 2026", tanda In effect, catatan "Initial version, from the Excel template". Baris di atas tabel: "thousands of Rp. Example: 15 shows as Rp 15.000". |
| M2 | Ubah satu sel (mis. Project Remote, Middle: 15 jadi 16). | Sel berwarna kuning, bilah bawah "1 cell changed", tombol Save aktif. Kembalikan ke 15: tombol nonaktif lagi. |
| M3 | Ubah sel, isi Effective from tanggal yang sama dengan versi lama (01 Jan 2026), Save. | Ditolak: "A version with the effective date 01 Jan 2026 already exists." |
| M4 | Ubah sel, Effective from 21 Jan 2027, Note "uji", Save. | Versi baru tersimpan, muncul di daftar bertanda Scheduled. Versi lama tetap In effect. |
| M5 | Klik versi lama. | Read only, ada tulisan membaca versi lama dan tautan ke versi terbaru. |
| M6 | Ketik nilai negatif atau huruf. | Browser menolak negatif. Nilai di atas 99.999.999,99 ditolak server. |
| M7 | Kosongkan satu sel yang tadinya terisi, Save. | Tersimpan. Di Recap, baris yang memakai sel itu bertanda "no rate", tidak dianggap 0. |

## 3. Recap (tab Recap), periode December 2026

Nilai acuan (rate versi awal, satuan ribuan Rupiah). Baris nyata (K21011, K22013, C26061) ikut tampil karena datanya ada di database lokal.

| ECI | Project | Presence | Days | Grade | Type (dari seeder) | Rate | Total |
|---|---|---|---|---|---|---|---|
| DEMO11 | Demo 1 | onsite | 8 | Middle | Project Onsite Jawa | Rp 30.000 | Rp 240.000 |
| DEMO11 | Demo 1 | remote | 12 | Middle | kosong | | |
| DEMO21 | Demo 2 | remote | 12 | Senior | Project Remote | Rp 15.000 | Rp 180.000 |
| DEMO22 | Demo 2 | onsite | 8 | Associate | Project Onsite Luar Jawa | Rp 60.000 | Rp 480.000 |
| DEMO32 | Demo 3 | remote | 12 | Principal | Role Project (Integrator) | Rp 25.000 | Rp 300.000 |
| DEMO12 | Demo 1 | onsite | 8 | Junior | Project Onsite Jawa (dari November) | Rp 20.000 | Rp 160.000 |
| DEMO12 | Demo 1 | remote | 12 | Junior | Project Remote (dari November) | Rp 10.000 | Rp 120.000 |
| K21011 | IMP_PMA_Integrasi SAP - LINFOX | remote | 3 | Middle (dari qualification) | Role Project (Team Leader, Co-PM, PC, Advisor) | Rp 15.000 | Rp 45.000 |

Grand total awal: **Rp 1.525.000**. Baris lain kosong Type-nya.

| No | Langkah | Hasil yang benar |
|---|---|---|
| R1 | Buka tab Recap. | Kartu: Rows 16, Without Type 9, Without rate 0, Grand total Rp 1.525.000. Filter tidak terpotong, semua nama project terbaca. |
| R2 | Ganti Project lewat dropdown (ketik untuk mencari). | Tabel berganti sendiri tanpa tombol Search dan tanpa memuat ulang halaman. Alamat halaman ikut berubah. |
| R3 | Ketik "andi" di Search name. | Setelah jeda singkat, hanya Andi Pratama - Demo (2 baris). Ketik cepat berturut-turut tidak menimbulkan data tertukar. |
| R4 | Klik Clear filters. | Semua filter kosong, data penuh kembali. Tombolnya hilang. |
| R5 | Filter Type "Not chosen". | Hanya baris tanpa Type (9 baris). Filter Grade "Not set" menampilkan yang gradenya belum ada. |
| R6 | Pilih Type pada DEMO11 remote: "Project Remote". | Tersimpan, Rate Rp 15.000 dan Total Rp 180.000, Grand total naik Rp 180.000. Kartu Without Type turun 1. |
| R7 | Hapus pilihan Type itu (Choose type). | Rate dan Total kosong lagi, Grand total kembali. |
| R8 | Buka periode November 2026 (21 Okt - 20 Nov). | 4 baris dengan Type sudah terisi: Sari (Demo 1) onsite dan remote, Dimas (Demo 2) remote, Citra (Demo 2) remote. |
| R8a | Kembali ke Desember 2026, lihat Sari (DEMO12) di Demo 1. | Onsite dan remote sudah terisi Type yang sama dengan November, berlabel "from 2026-11" (project dan grade sama). Ubah satu: tersimpan sebagai pilihan Desember dan November tidak berubah. |
| R8b | Lihat Dimas (DEMO31) di Desember. | Type kosong: bulan November ia di project Demo 2, bulan Desember di Demo 3 (project beda). |
| R8c | Lihat Citra (DEMO22) remote di Demo 2, Desember. | Type kosong: Type November dipilih saat gradenya Junior, kini Associate (grade berubah). |
| R9 | Export > Excel (.xlsx). | Muncul pemilih kolom yang sama dengan export lain (ikon hijau, tombol merah). Pilih sebagian kolom, Export. File hanya berisi kolom itu, nama tidak dipotong. Header merah, Days/Rate/Total berupa angka (bisa di-SUM) berformat Rp, ada baris Grand total. |
| R10 | Export > PDF (A4), Preview, Print. | Header tabel merah seperti export lain. Rate dan Total satu baris ("Rp 15.000") dan rata kanan. Tidak ada tulisan "Approved project timesheets only". Print membuka tab baru dan dialog cetak A4 landscape tanpa tombol toolbar, tabel utuh tidak terpotong. Satu blok "Approved by". |
| R11 | Simpan template di pemilih kolom, buka lagi. | Template muncul dan bisa dipakai ulang. |
| R12 | Login sebagai pengguna tanpa izin Edit Type / Export / Settings. | Type hanya teks, menu Export dan tombol Settings tidak ada. Mengakses alamat langsungnya memberi 403. |

## 4. Settings

| No | Langkah | Hasil yang benar |
|---|---|---|
| S1 | Klik Settings (kanan atas, tersedia di kedua tab). | Pilihan satuan: Thousands of Rupiah (default), Full Rupiah, Millions of Rupiah, Custom, dengan pratinjau langsung "15 in the matrix shows as Rp 15.000". |
| S2 | Pilih Full Rupiah. | Pratinjau "Rp 15" dan kotak peringatan: semua nilai dan total berubah dengan faktor yang sama. Jangan disimpan kecuali untuk uji, kembalikan ke Thousands. |
| S3 | Tampilkan custom fields, ubah Symbol jadi "IDR". | Pilihan otomatis jadi Custom, pratinjau berubah. |
| S4 | Pilih Approved by dan Job title, Save. | Kembali ke tab yang sama dengan pesan "Settings saved". Nama tampil di bawah filter dan di laporan. |

Saran: pertahankan default ribuan Rupiah karena angkanya sama dengan Excel tim, sehingga mudah dicocokkan. Mengubah satuan tidak mengubah angka tersimpan, hanya cara membacanya, jadi ubah hanya sebelum rate dipakai.

## 5. Approval bertingkat

Pengaturan alur: Management > Flow > Timesheet Approval. Setelah seeder, harus terlihat aktif, mulai 21 Des 2026, level 1 Project Manager (approve), level 2 Project Owner (approve), 3 project demo siap (Ready).

| No | Langkah | Hasil yang benar |
|---|---|---|
| A1 | Login Rina (DEMOPM), buka Calendar > Timesheet Approval. | Antrean berisi 6 paket (Andi, Sari, Budi, Citra, Dimas, Eka) periode 2027-01, level 1 menunggu Rina. |
| A2 | Buka detail satu paket. | Terlihat baris hari, jam, aktivitas, dan langkah: PM menunggu, Owner menunggu. |
| A3 | Approve paket Andi. | Status pindah ke level 2. Baris timesheet masih submitted. Notifikasi masuk ke Ferdinand. |
| A4 | Login Ferdinand (DEMOFER), antrean. | Paket Andi muncul. Paket lain belum, karena Rina belum approve. |
| A5 | Ferdinand Approve paket Andi. | Paket selesai (Approved), semua baris timesheet Andi jadi approved, tercatat di History. |
| A6 | Rina Reject paket Sari tanpa alasan. | Ditolak: alasan wajib. Dengan alasan: baris jadi rejected, Sari mendapat notifikasi berisi alasan. |
| A7 | Rina pilih beberapa paket, Approve all (bulk). | Semua yang gilirannya ada pada Rina maju ke level 2. |
| A8 | Ferdinand coba approve paket yang belum sampai ke levelnya. | Ditolak (422), karena bukan gilirannya. |
| A9 | Coba approve baris project demo lewat jalur lama (tombol approve per baris). | Ditolak dengan pesan memakai Calendar > Timesheet Approval. |
| A10 | Pilih project yang bukan project uji (non pilot). | Alur lama tetap jalan: kepala approve per baris seperti biasa. |
| A11 | Setelah A5, buka Recap periode January 2027. | Baris Andi muncul (hanya yang sudah Approved). Type diwarisi dari Desember bila orang, project, presence, dan grade sama. |

## 6. Cek kerusakan fungsi lain

- Timesheet Review (Calendar): buka dan cetak formulir member, kolom Approved By berisi PM, satu halaman A4.
- Project: tambah atau ubah project. Project Name maksimal 42 karakter dan Description 1000, ada penghitung di bawah kolom. Nama project lama yang lebih panjang tetap bisa disimpan bila tidak diubah.
- Export lain (Timesheet, Delivery Project, Employee): pemilih kolom tetap berfungsi dan Timesheet Recap hanya menambah satu jenis.
- Sidebar dan Menu Access menampilkan menu baru di tempat yang benar.

## 7. Mengulang atau membersihkan

- Ulang dari awal: `php artisan db:seed --class=TimesheetDemoSeeder` lalu `TimesheetApprovalUatSeeder`.
- Hapus data demo: `php artisan db:seed --class=TimesheetDemoCleanupSeeder`.
- Matikan alur baru tanpa menghapus data: Management > Flow > Timesheet Approval, ubah Activation menjadi nonaktif.

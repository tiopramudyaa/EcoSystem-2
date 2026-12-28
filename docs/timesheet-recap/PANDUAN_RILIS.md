# Panduan rilis: Approval Timesheet, Timesheet Recap, Master Rate

Target: Januari 2027. Branch `aldy_ts-approval-recap`. Dokumen ini untuk orang yang melakukan deploy dan UAT akhir.

## 1. Isi rilis

| Fitur | Menu | Aktif otomatis? |
|---|---|---|
| Approval bertingkat per paket | Management > Flow > Timesheet Approval (pengaturan), Calendar > Timesheet Approval (antrean) | **Tidak.** Pengaturan `Activation` mati dan daftar project percontohan kosong, jadi alur lama tetap berjalan sampai dinyalakan. |
| Timesheet Recap | Reporting > Project > Timesheet Recap | Menu hanya terlihat oleh role yang diberi izin (awalnya hanya EC Administrator). |
| Master Rate | tab di Timesheet Recap | Sama, izin terpisah `Timesheet Recap - Master Rate`. |
| Batas Project Name 42 dan Description 1000 | Delivery Project | Ya, langsung berlaku. Nama lama yang lebih panjang tetap boleh selama tidak diubah. |

Saklar rilis yang sudah ada, tanpa kode tambahan:
- **Approval:** `Activation` di Management > Flow > Timesheet Approval, ditambah daftar project percontohan dan tanggal mulai (21 Des 2026). Mematikannya mengembalikan semua project ke alur lama. Paket yang sudah menunggu tetap ada di antrean dan masih bisa disetujui atau ditolak oleh penyetuju.
- **Recap dan Master Rate:** izin menu di Control Center > Menu Access. Tanpa izin, menunya tidak muncul dan alamatnya memberi 403.

## 2. Urutan deploy

1. Cadangkan database.
2. Deploy kode branch ini, lalu `php artisan migrate`. Urutan migrasi baru:
   - `2026_12_23_000001` tabel Master Rate (dengan isi awal dari Excel, catatan "Initial version, from the Excel template").
   - `000002` menu Timesheet Recap, `000003` pilihan Type dan izin Edit Type, `000004` izin Export dan Settings.
   - `000005` tabel paket dan langkah approval, `000006` menu pengaturan alur, `000007` menu antrean approval.
   - `2026_12_24_000001` kolom grade pada pilihan Type.
   Semua menu baru otomatis aktif hanya untuk EC Administrator. Migrasi menu tidak berbahaya bila diulang.
3. Bersihkan cache izin bila menu belum terlihat: `php artisan cache:clear` (izin disimpan 60 menit).
4. **Jangan** menjalankan `TimesheetDemoSeeder` atau `TimesheetApprovalUatSeeder` di production (keduanya menolak berjalan di production).
5. Tidak ada perubahan aset front-end: tampilan baru memakai CSS di halaman sendiri, jadi `public/build` tidak perlu dibuat ulang.

## 3. Pengaturan setelah deploy (oleh administrator)

1. Menu Access: beri izin sesuai kebutuhan.
   - Josephine, Fithriya, Arbin: Timesheet Recap beserta `Master Rate`, `Edit Type`, `Preview, Print and Export`, `Settings` sesuai tugas masing-masing.
   - PM dan Project Owner project percontohan: Calendar > Timesheet Approval.
   - Pengelola alur (misalnya RPMO): Management > Flow > Timesheet Approval.
2. Timesheet Recap > Settings: pilih Approved by (Arbin, Head RPMO) dan pastikan tanda tangannya sudah diunggah di data karyawan. Satuan rate biarkan Thousands of Rupiah.
3. Master Rate: cek angka versi awal dengan Excel tim. Bila ada rate baru, simpan sebagai versi baru dengan tanggal berlaku yang tepat.
4. Isi grade karyawan nyata di profil HR. Karyawan tanpa grade tampil "not set" dan tidak dihitung. Sementara itu grade cadangan diambil dari Level tertinggi di Employee Qualification (tipe Certification) dan diberi label "from qualification".
5. Alur approval: pilih project percontohan, cek tabel "Who approves each pilot project" semuanya Ready, lalu nyalakan `Activation`. Berlaku untuk submit periode 21 Des 2026 sampai 20 Jan 2027.

## 4. Uji asap setelah deploy

1. Sidebar menampilkan Timesheet Recap, Timesheet Approval (Calendar), dan Timesheet Approval (Management > Flow) untuk yang berizin.
2. Recap periode berjalan terbuka, filter berganti otomatis, Export Excel dan PDF berhasil.
3. Master Rate menampilkan versi awal.
4. Satu karyawan project percontohan men-submit timesheet: paket muncul di antrean PM, approve PM lalu Owner, baris menjadi approved, lalu muncul di Recap.
5. Project non percontohan: approve per baris di Timesheet Review tetap berjalan seperti biasa.
6. Formulir Timesheet Review member dicetak satu halaman A4, Approved By berisi PM.

## 5. Bila ada masalah

- **Approval bermasalah:** matikan `Activation`. Submit baru kembali ke alur lama. Paket yang sudah menunggu tetap di antrean dan sebaiknya diselesaikan penyetuju (belum ada tombol batalkan paket di layar).
- **Recap atau Master Rate bermasalah:** cabut izin menunya di Menu Access. Data tidak berubah.
- **Kembali penuh ke versi sebelumnya:** `php artisan migrate:rollback` per migrasi bila diperlukan (tabel baru dihapus, tidak menyentuh tabel timesheet lama). Lakukan hanya bila data baru boleh hilang. Rollback tidak diperlukan untuk sekadar menonaktifkan fitur.
- Data timesheet yang sudah approved tidak diubah oleh fitur ini kecuali lewat approve paket terakhir, yang hanya mengubah status baris submitted menjadi approved.

## 6. Catatan dan keterbatasan yang diketahui

- Hak per role di project (butir 3 dan 4 pada dokumen permintaan) belum dikerjakan.
- Tipe lembur ada di matriks tetapi belum bisa dipilih di Recap.
- Dua tes lama gagal sebelum dan sesudah perubahan ini dan tidak terkait (`NoEnvOutsideConfigTest`, `RoleAccessEnforcementTest`).
- Screenshot di guide: lihat `resources/guide/_IMAGES.md`. Hanya boleh dari database sementara berisi data karangan.

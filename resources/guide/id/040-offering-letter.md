---
key: offering-letter
chapter: human-capital
order: 40
title: Offering Letter
summary: Tulis, tandatangani, dan kirim Offering Letter, lalu buat Employee saat penawaran diterima.
requires: [general.offering-letter, general.recruitment.offers, general.recruitment.offers.settings]
updated: 2026-12-01
---
`Offering Letter` mengubah kandidat di tahap penawaran menjadi surat bertanda tangan, mengirimkannya, dan mencatat keputusannya. Saat diterima, akun Employee dibuat.

## Siapa yang menggunakan

Staf HR yang menyiapkan penawaran dan mengelola komponen kompensasi.

## Sebelum Anda mulai

- Buka `Human Capital` › `Offering Letter`. Ada dua tab: `Offering Letter Table` dan `Offering Settings`.
- Penandatangan harus Employee yang tanda tangannya sudah tersimpan di profilnya. Tanpa itu, surat tidak dapat ditandatangani.
- Atur dahulu penomoran dan komponen kompensasi di `Offering Settings` (lihat di bawah).

## Langkah demi langkah

### Menulis surat

1. Di `Offering Letter Table`, pilih `Add Offering Letter`.
2. Pilih `Letter Language`, lalu periksa `Offer Date` dan `Letter No.`.
3. Pilih kandidat di `Candidate Data`. Hanya kandidat di tahap `Offer` yang ditampilkan, dan memilihnya akan mengisi nama, email, telepon, dan posisi. Anda juga dapat mengisi data secara manual.
4. Isi `Job Description`, `Benefits`, dan `Start Date`. Tanggal mulai menjadi tanggal bergabung saat penawaran diterima.
5. Di `Compensation`, pilih `Salary Type` (gross atau nett) dan masukkan nilai untuk tiap komponen. `Total Compensation` dan `Base Salary Percentage` diperbarui saat Anda mengetik.
6. Pilih `Signatory`, tambahkan `Notes`, lalu pilih `Save`.

> [!NOTE]
> Gaji pokok di bawah persentase minimum diberi tanda saat Anda menulis, tetapi tidak menghalangi penyimpanan.

### Menandatangani, mengirim, dan mencatat keputusan

1. Pilih aksi tanda tangan pada baris untuk menandatangani dengan tanda tangan tersimpan milik penandatangan. Status menjadi `Signed`.
2. Unduh PDF untuk memeriksanya.
3. Pilih `Send to candidate`, periksa `Subject` dan `Message`, centang konfirmasi, lalu kirim. Status menjadi `Sent`.
4. Ketika kandidat menjawab, pilih `Candidate accepted` atau `Candidate rejected`.

Statusnya adalah `Draft`, `Signed`, `Sent`, `Accepted`, dan `Rejected`. Hanya surat yang sudah ditandatangani yang dapat dikirim.

### Menerima dan membuat Employee

1. Pilih `Candidate accepted` pada baris surat. Jendela `Offer Accepted - Create Employee` terbuka. Di layar kecil, geser isi di dalam jendela; judul serta tombol `Cancel` dan `Accept & Create Employee` tetap terlihat.
2. Isi `Employee ID (ECI)`, `Full Name`, `Login Email`, `Home Base`, dan `Default Password` (minimal 8 karakter, atau pilih `Generate`).
3. Periksa `Join Date`, yang diisi dari tanggal mulai pada surat.
4. Pilih `Accept & Create Employee`.

Kata sandi awal dikirim lewat email kepada kandidat bersama nama penggunanya; kata sandi itu hanya berlaku sampai mereka membuat kata sandi sendiri.

### Mengekspor ke Excel

1. Di `Offering Letter Table`, buka tombol `Excel`.
2. Pilih `Export to Excel`, lalu buka berkas yang terunduh.

### Offering Settings

Atur `Letter Number Format`, jumlah digit nomor urut, `Signing City`, `Days to Respond`, dan persentase gaji pokok minimum. Tambahkan komponen kompensasi beserta nama Inggrisnya, apakah dihitung sebagai gaji pokok atau tunjangan, dan nilai bawaan (opsional).

## Apa yang terjadi selanjutnya

Employee baru muncul di [[employee-data]] dan di [[onboarding]], dan kandidat berstatus `Hired`.

## Aturan yang perlu diketahui

**Akses**

- Hak melihat menu cukup untuk melihat daftar, membuka PDF, dan mengekspor ke Excel. `Create` untuk menambah surat dan mengimpor dari Excel. `Edit` diperlukan untuk mengubah, menandatangani, mengirim, menerima, dan menolak.

**Menulis dan mengirim**

- Surat wajib berisi bahasa, tanggal penawaran, nama kandidat, posisi, tanggal mulai, jenis gaji, nama dan jabatan penandatangan, serta gaji pokok di atas 0. Nomor surat hanya bisa dipakai sekali; kosongkan untuk mengambil nomor berikutnya.
- Hanya surat yang belum diputuskan yang dapat diubah. Bila surat yang sudah ditandatangani berubah, tanda tangannya dihapus dan surat harus ditandatangani lagi.
- Menandatangani memerlukan penandatangan dari daftar Employee yang tanda tangannya sudah tersimpan. Mengirim memerlukan surat yang sudah ditandatangani dan email kandidat.

**Keputusan**

- `Candidate accepted` dan `Candidate rejected` tersedia pada semua surat yang belum diputuskan, termasuk `Draft` yang belum pernah ditandatangani atau dikirim. Periksa status sebelum memilih.
- Keputusan bersifat final. Penolakan juga mengubah kandidat terkait menjadi `Rejected`.

**Menerima penawaran**

- `Employee ID (ECI)` wajib, maksimal 50 karakter, dan belum dipakai Employee atau nama pengguna lain. Nilai ini menjadi nama pengguna.
- `Full Name` wajib (maksimal 150 karakter). `Login Email` harus alamat yang sah dan belum dipakai akun lain.
- `Default Password` wajib, 8 sampai 100 karakter. `Home Base` dan `Join Date` wajib diisi.
- Employee baru disimpan di kelompok Internal apa pun `Home Base` yang dipilih, termasuk `Others`, walaupun keterangan di bawah isian menyatakan lain. Periksa kelompoknya di data induk Employee.
- Saat pertama kali masuk dengan kata sandi awal, orang tersebut menerima email berisi tautan untuk membuat kata sandi sendiri.
- Nilai pada surat disalin ke komponen gaji Employee. Bila penyalinan atau pengiriman email gagal, akun tetap dibuat dan muncul peringatan berisi langkah yang harus dikerjakan manual.

**Excel**

- `Excel` › `Export to Excel` mengunduh semua surat. Filter di judul kolom tabel tidak diterapkan pada berkas.
- Kolom tunjangan yang tidak dipakai surat mana pun di hasil ekspor tidak disertakan. `Gaji Pokok` selalu disertakan. Pada kolom yang disertakan, `-` berarti 0.
- Empat kolom pertama, sampai `Candidate Name`, tetap terlihat saat Anda menggeser ke samping.
- Hanya komponen kompensasi yang aktif yang diekspor.
- `Import from Excel` memperbarui surat yang belum diputuskan bila nomornya cocok, dan tidak mengubah surat yang sudah diterima atau ditolak. Unduh template impor bila Anda memerlukan semua kolom komponen.

**Pengaturan**

- `Letter Number Format` wajib memuat `{seq}`. Komponen gaji pokok tidak dapat dihapus. Komponen yang dipakai pada surat tersimpan tidak dapat dihapus; nonaktifkan saja.

## Pertanyaan umum

**Mengapa saya tidak bisa menandatangani?** Pilih penandatangan dari daftar Employee dan pastikan ia memiliki tanda tangan di profilnya.

**Bagaimana bila penandatangan belum punya tanda tangan?** Sistem memberi tahu bahwa tanda tangan belum ada. Minta orang tersebut menambahkannya di profilnya, lalu tandatangani suratnya.

**Mengapa ada kolom tunjangan yang tidak muncul di berkas Excel?** Tidak ada surat hasil ekspor yang memakainya. Template impor tetap memuat semua komponen aktif.

## Topik terkait

- [[recruitment]]
- [[onboarding]]
- [[contracts]]

<!-- sources: routes/hr-general.php, resources/views/hr-general/offering/index.blade.php, resources/views/hr-general/offering/components/offer-modal.blade.php, resources/views/hr-general/offering/settings.blade.php, app/Http/Controllers/HR_General/RecruitmentOfferController.php, app/Models/Recruitment/Offer.php -->

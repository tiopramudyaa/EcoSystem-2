---
key: calendar-timesheet-signature
chapter: my-workspace
order: 118
title: Timesheet Signature
summary: Tambahkan tanda tangan, tandatangani timesheet Anda sebagai Prepared By, dan yang menunggu Anda sebagai Approved By.
requires: [calendar.timesheets, calendar.timesheet-review]
updated: 2026-12-14
---
`Calendar` › `Timesheet Signature` adalah tempat form timesheet ditandatangani. Anda menandatangani timesheet sendiri sebagai `Prepared By`, dan approver project menandatanganinya sebagai `Approved By`.

## Siapa yang menggunakan

Setiap employee yang mengisi timesheet project, dan setiap orang yang menjadi approver sebuah project.

## Sebelum mulai

- Tambahkan tanda tangan Anda sekali di `My Profile`, tab `Basic Data`, kartu `Signature`. Tanda tangan adalah bagian dari data karyawan Anda. Halaman ini hanya untuk menandatangani timesheet dan menyediakan tombol menuju ke sana.
- Isi dan periksa timesheet Anda lebih dulu. Tanda tangan berlaku untuk isi pada saat Anda menandatangani.

## Langkah demi langkah

### Menambahkan tanda tangan

1. Buka `My Profile`, tab `Basic Data`, kartu `Signature`. Pilih `Draw signature` lalu gambar dengan mouse atau jari, kemudian `Save drawing`. Atau pilih `Upload image`.
2. Konfirmasi di jendela. Sebuah pesan memberi tahu tanda tangan sudah disimpan.
3. Pilih `Remove signature` untuk menghapusnya.

### Menandatangani timesheet sendiri (Prepared By)

1. Di `My timesheets`, cari periode dan project.
2. Pilih `View PDF` dan baca form-nya.
3. Pilih `Sign` lalu konfirmasi. Kolom `Prepared By` menampilkan tanggal tanda tangan.

### Menandatangani sebagai approver (Approved By)

1. Di `Waiting for my approval signature`, cari employee. Timesheet muncul di sini setelah employee menandatanganinya.
2. Pilih `View PDF`, lalu `Sign` dan konfirmasi.

## Yang terjadi berikutnya

Export timesheet itu dari `Timesheet Review` menampilkan gambar tanda tangan di atas nama. Kotak tanpa tanda tangan tetap kosong.

## Aturan yang perlu diketahui

- Anda menambah atau mengubah tanda tangan sendiri. Administrator yang berhak di `Employee Signatures` juga bisa mengunggah atau menghapusnya, tetapi tidak bisa menandatangani atas nama Anda. Berkasnya disimpan privat dan tidak bisa dibuka lewat tautan publik.
- `Prepared By` hanya bisa ditandatangani employee pemilik timesheet. `Approved By` hanya bisa ditandatangani approver yang tertulis di form, tidak pernah oleh employee untuk timesheet miliknya sendiri.
- Approver adalah Project Manager, lalu Co Project Manager, lalu Lead, lalu fallback approver. Employee pemilik timesheet dilewati.
- `Approved By` membutuhkan tanda tangan `Prepared By` yang berlaku dan semua entri periode itu berstatus `Approved`.
- Saat menandatangani, salinan tanda tangan Anda disimpan. Mengganti atau menghapus tanda tangan setelahnya tidak mengubah timesheet yang sudah ditandatangani.
- Tanda tangan tidak berlaku lagi bila tanggal, jam, `Presence`, `Location`, atau `Activity Description` periode itu berubah, atau ada entri yang ditambah atau dihapus. Periksa lalu tandatangani ulang. Untuk `Approved By`, juga tidak berlaku bila approver project berganti.
- `Approved By` juga tidak berlaku selama ada entri periode itu yang tidak lagi `Approved`. Bila timesheet berubah saat Anda membacanya, tanda tangan ditolak; muat ulang lalu periksa lagi.
- Anda hanya bisa mencabut tanda tangan sendiri. Mencabut `Prepared By` ikut mencabut `Approved By`.
- Daftar menampilkan periode 12 bulan terakhir yang memiliki entri project.

## Pertanyaan umum

**Mengapa tombol `Sign` untuk seorang employee nonaktif?** Masih ada entri yang belum approved, atau employee harus menandatangani ulang setelah ada perubahan. Arahkan kursor ke tombol untuk melihat alasannya.

**Mengapa tertulis timesheet berubah setelah ditandatangani?** Ada entri yang dikoreksi setelah Anda menandatangani. Baca form yang baru lalu tandatangani lagi.

**Mengapa approver saya bukan Lead project?** Project Manager atau Co Project Manager lebih didahulukan. Bila Anda satu-satunya kandidat, dipakai fallback approver.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetSignatureController.php, app/Http/Controllers/MySignatureController.php, app/Services/TimesheetSignatureService.php, app/Services/MasterSignatureService.php, app/Services/HrProfile/ImageSanitizer.php, resources/views/calendar/timesheet-signature.blade.php, resources/views/master/employee/sections/signature.blade.php -->

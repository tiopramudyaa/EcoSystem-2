---
key: calendar-timesheet-review
chapter: my-workspace
order: 117
title: Timesheet Review
summary: Lihat siapa yang mengisi timesheet project, tinjau dan koreksi formulirnya, lalu export ke Excel atau PDF satu halaman A4.
requires: [calendar.timesheet-review]
updated: 2026-12-14
---
`Calendar` › `Timesheet Review` lebih dulu menampilkan daftar semua employee yang mengisi timesheet project, beserta project dan periodenya. Buka satu baris untuk melihat formulir, mengoreksi entri, dan meng-export ke Excel atau PDF.

## Siapa yang menggunakan

Orang yang memiliki `Timesheet Review` di bawah `Calendar` pada `Menu Access`, misalnya orang yang meninjau timesheet dan project manager yang menyetujuinya. Role `Timesheet Reviewer` dibuat untuk ini. Apa yang bisa dilakukan di halaman ini bergantung pada fungsi yang dicentang untuk role Anda: `Timesheet Review - Create`, `Timesheet Review - Edit`, `Timesheet Review - Delete`, `Timesheet Review - Export`, dan `Timesheet Review - Settings`.

## Sebelum mulai

- Employee harus menjadi anggota tim project, dan entrinya harus timesheet project. Entri Non Project, Support, dan Office tidak ditampilkan.
- Periode berjalan dari tanggal 21 satu bulan sampai tanggal 20 bulan berikutnya.
- Jika sebuah tombol tidak ada, minta administrator memberi fungsi yang sesuai di `Menu Access`.

## Langkah demi langkah

### Mencari timesheet

1. Buka `Calendar` › `Timesheet Review`. Daftar langsung menampilkan semua timesheet: satu baris untuk setiap employee, project, dan periode, lengkap dengan hari, jam, jumlah entri per status, dan waktu update terakhir. Periode terbaru di atas.
2. Untuk mempersempit daftar, pakai filter di header kolom, sama seperti di `Timesheets`: pilih `Employee` untuk mencari ECI atau nama, `Project` (punya kotak pencarian sendiri), `Period`, atau `Status of entries`. Ikon corong filter yang aktif berwarna merah dan tag kecil di atas daftar menampilkannya. Pilih tanda silang pada tag untuk menghapus satu filter, atau `Reset Filter` untuk menghapus semuanya.
3. Pilih ikon panah di header `Employee`, `Project`, `Period`, `Days`, `Hours`, atau `Last updated` untuk mengurutkan. Klik pertama naik, klik kedua turun, klik ketiga kembali ke urutan bawaan.
4. Gunakan `Rows`, `Prev`, dan `Next` di atas daftar untuk berpindah pada daftar yang panjang.
5. Pilih sebuah baris atau tombol `Review` untuk membukanya.

### Meninjau formulir

1. Setelah baris dibuka, halaman menampilkan formulir seperti yang akan di-export: data personal, data project, satu baris untuk setiap hari dalam periode, `Total Days & Hours`, `Prepared By`, dan `Approved By`. Akhir pekan dan hari libur diberi warna.
2. Periksa baris di atas formulir. Baris itu menunjukkan total hari dan jam, status entri, dan siapa yang tertulis di `Approved By`. Gunakan kotak `Period` di bagian atas untuk melihat periode lain dari orang dan project yang sama.
3. Pilih `Back to list` untuk kembali ke daftar. Daftar dimuat ulang, jadi koreksi langsung terlihat pada hitungannya. Tombol Back pada browser berfungsi sama, dan filter Anda tetap ada.

### Mengoreksi entri

1. Di bawah `Entries`, ubah tanggal, jam, `Presence`, `Location`, atau `Activity Description` pada sebuah baris. Pilih `Add entry` untuk menambah hari yang terlewat. Setiap aksi hanya tampil bila role Anda memilikinya.
2. Baris yang diubah diberi warna dan tanda `Unsaved`, dan `Save` aktif hanya untuk baris yang berubah. `Undo` mengembalikan baris ke nilai tersimpan. Kolom `Hours` ikut berubah saat jam diubah.
3. Untuk menyimpan satu baris, pilih `Save` pada baris itu. Untuk menyimpan banyak baris sekaligus, ubah semuanya lalu pilih `Save all changes` pada bilah di atas tabel. Bilah menunjukkan jumlah perubahan yang menunggu, dan `Discard all` membuangnya. Baris baru dari `Add entry` ikut tersimpan pada langkah yang sama.
4. Jendela konfirmasi menampilkan apa yang berubah (nilai lama dan baru) dan meminta `Reason for correction`, satu alasan untuk semua baris. Pilih alasan cepat atau tulis sendiri, lalu konfirmasi (atau tekan Ctrl+Enter).
5. Jika ada entri yang sudah `Approved`, jendela juga menanyakan pilihan: `Send for approval again` (status menjadi `Submitted`) atau `Keep it Approved`.
6. Untuk menghapus baris, pilih `Delete`. Jendela konfirmasi menampilkan entrinya, meminta alasan, dan baru menghapus setelah Anda konfirmasi. Pesan di bagian bawah halaman memberi tahu bila simpan atau hapus berhasil. Bila Anda berpindah orang, mengganti periode, atau menutup halaman dengan perubahan yang belum disimpan, halaman meminta konfirmasi dulu.

### Export

1. Buka baris employee, project, dan periode yang dibutuhkan.
2. Pilih `Excel` atau `PDF`. Sebuah jendela meminta konfirmasi orang, project, dan periode. Setelah dikonfirmasi, file diunduh dan sebuah pesan memberi tahu bila selesai, atau mengapa gagal. Nama file memuat ID employee, nomor project, dan periode. File hanya memuat data yang sudah tersimpan, jadi simpan dulu perubahan Anda (halaman memberi peringatan bila masih ada yang belum tersimpan).

### Mengubah pengaturan

1. Pilih `Settings`.
2. `Activity Detail` dan `Location` masing-masing punya kotak sendiri: `Layout on the export`, `Character limit`, dan `Apply the limit when employees fill in a timesheet`. Di bawahnya ada `Allow corrections in closed periods`, perlakuan saat entri approved diubah, dan `Fallback approver`.
3. Pilih `Save settings`.

## Yang terjadi berikutnya

Entri yang dikoreksi langsung tampil di formulir dan di export. Entri yang dikirim untuk persetujuan ulang menunggu di daftar persetujuan biasa pada `Timesheets`. Setiap perubahan tercatat di audit log, dan alasan yang Anda tulis ikut tersimpan.

## Aturan yang perlu diketahui

### Daftar

- Daftar hanya menampilkan timesheet project, dikelompokkan per employee, project, dan periode (tanggal 21 sampai 20). Entri tanpa project tidak ditampilkan.
- Filter `Status of entries` menyisakan baris yang punya minimal satu entri dengan status itu. Satu baris bisa menampilkan beberapa status sekaligus.
- Filter periode dimulai pada `All periods`. Pencarian mencocokkan ECI atau nama.

### Satu halaman

- Export selalu satu halaman A4 portrait dengan 31 baris, termasuk untuk periode 28 sampai 30 hari. Tidak ada kolom yang dipotong: teks yang terlalu panjang dicetak dengan huruf lebih kecil atau ditambah baris. Hanya teks yang sangat panjang, melebihi daya tampung satu halaman (sekitar 250 karakter untuk satu activity), yang diakhiri "...".
- Nama tidak pernah disingkat atau dijadikan inisial. `Personal Name`, `SAP Project Manager / Coordinator`, `Prepared By`, dan `Approved By` menampilkan nama lengkap; bila ruang sempit hurufnya mengecil, dan di kotak bagian atas nama boleh menjadi dua baris.
- Batas awal 130 karakter untuk `Activity Detail` dan 28 untuk `Location`. Batas bisa diatur 20 sampai 130 dan 8 sampai 28.
- Bila sebuah entri punya titik GPS perangkat, alamatnya (atau koordinat) tampil di bawah `Location` pada daftar entri. Klik untuk membuka Google Maps di tab baru. Jarak dari lokasi project tampil bila project memilikinya. Export tidak mencetak tautan ini.
- `Quick choice` mengisi tata letak dan batas sekaligus. Untuk `Activity Detail`: satu baris 60 karakter, dua baris 130, atau show everything 130 (awal). Untuk `Location`: satu baris 28, satu baris 20, atau show everything 28 (awal). Mengetik angka lain atau mengganti tata letak melepas pilihan cepat, dan nilai Anda sendiri yang disimpan.
- `Layout on the export` diatur per kolom. `Show everything` (awal) memakai baris dan ukuran huruf sebanyak yang dibutuhkan. `One line` tetap satu baris dengan huruf mengecil; uraian muat sekitar 70 karakter di ukuran normal dan sekitar 95 di huruf terkecil, dan teks yang lebih panjang diakhiri "..." di PDF. `Up to two lines` tidak pernah memakai baris ketiga. Di Excel, `One line` mengecilkan huruf dan teks tetap lengkap.
- `Apply the limit when employees fill in a timesheet` awalnya mati. Bila dinyalakan, timesheet `Project` menampilkan penghitung karakter dan tidak bisa disimpan melebihi batas. Entri lama yang teksnya tidak diubah tetap diterima.
- Pengaturan menerima batas yang lebih kecil tetapi tidak pernah lebih besar dari batas bawaan ini, karena batas yang lebih besar tidak muat dalam satu halaman.
- Baris dengan teks di atas batas diberi garis tepi pada pratinjau, dan penghitung di bawah kolom berubah oranye. Perpendek teksnya untuk memperbaiki. Entri lama yang lebih panjang dari batas tetap tersimpan apa adanya; batas hanya diperiksa saat teks itu Anda ubah.

### Cara satu hari menjadi satu baris

- Satu baris untuk setiap tanggal. Jika seseorang punya beberapa entri pada satu hari, `From` adalah jam mulai paling awal, `To` adalah jam selesai paling akhir, `Total` adalah jumlah durasi, dan aktivitasnya digabung dengan titik koma.
- `Onsite/Remote` menampilkan `Onsite` jika ada entri onsite pada hari itu. Entri `hybrid` tampil `Hybrid`, dan nilai lain tampil `Remote`.
- `Total Days` menghitung tanggal yang punya minimal satu entri. `Total Hours` adalah jumlah semua durasi.

### Siapa yang tertulis di Approved By

- Project Manager project itu, dan bila tidak ada, Co Project Manager, lalu Lead project. Employee pemilik timesheet dilewati, jadi tidak ada yang menyetujui formnya sendiri.
- Bila project tidak punya satu pun dari mereka, dipakai `Fallback approver` dari pengaturan.
- Kop menampilkan logo Eclectic dan judul `Timesheet Project - Internal EC`. Halaman diberi watermark tipis `DATA CONFIDENTIAL TIMESHEET From ECLECTIC CONSULTING`; di Excel watermark hanya tampil pada print preview, hasil cetak, dan tampilan Page Layout.
- Di bawah setiap nama, export mencetak jabatannya. `Prepared By` menampilkan `SAP Consultant`, kecuali employee adalah `Project Manager`, `Co Project Manager`, atau `Project Admin` di tim project. `Approved By` menampilkan `Project Manager` atau `Co Project Manager` bila orang itu yang menyetujui, `Project Lead` untuk Lead project, dan untuk approver cadangan `Fallback approver role` dari `Settings` (maksimal 40 karakter, `Project Lead` bila kosong).
- Kotak `SAP Project Manager / Coordinator` memakai Project Manager, atau Co Project Manager bila tidak ada Project Manager. Nama diambil dari data project dahulu, lalu dari tim project. Lead project tidak ditampilkan di sini, jadi kotaknya kosong bila project tidak punya Project Manager atau Co Project Manager. Nama belakang yang hanya berupa tanda baca tidak dicetak.

### Koreksi

- Setiap aksi punya fungsi sendiri di `Menu Access`: menambah entri butuh `Timesheet Review - Create`, mengubah butuh `Timesheet Review - Edit`, menghapus butuh `Timesheet Review - Delete`. Tanpa itu permintaan ditolak, bahkan bila dikirim langsung.
- Alasan minimal 3 karakter wajib untuk setiap simpan dan hapus. Pada `Save all changes`, alasan yang sama dicatat untuk setiap baris di audit log.
- `Save all changes` bersifat semua atau tidak sama sekali. Bila satu baris ditolak (misalnya tumpang tindih atau tanggal di luar periode), tidak ada yang tersimpan, pesan menyebut barisnya, dan Anda bisa memperbaikinya lalu mencoba lagi. Maksimal 60 baris sekali simpan. Baris yang disimpan bersamaan boleh bertukar jam tanpa bentrok satu sama lain, tetapi tidak boleh saling tumpang tindih.
- Tanggal harus berada di dalam periode yang dipilih, jam selesai harus lebih lambat dari jam mulai, dan employee harus anggota project.
- Jam tidak boleh tumpang tindih dengan entri Project atau Non Project lain milik employee yang sama pada hari yang sama. Jam memakai format 24 jam, misalnya `09:00`.
- Pengaturan `Allow corrections in closed periods` menentukan apakah periode yang belum dibuka RPMO untuk project masih boleh dikoreksi. Bawaannya aktif. Bila dimatikan, menambah, mengubah, dan menghapus ditolak untuk periode itu. Aturan late access untuk employee tidak berlaku di sini.
- Entri baru yang ditambah di sini dimulai sebagai `Submitted`.
- Mengedit entri `Approved` mengikuti pilihan Anda di jendela. Bawaan di pengaturan adalah `Send for approval again`: status menjadi `Submitted` dan approver dikosongkan. Dengan `Keep it Approved`, status dan approver tetap.
- Ini berbeda dari halaman `Timesheets`, tempat entri submitted atau approved tidak bisa diedit.

### Tanda tangan

- Export menampilkan gambar tanda tangan `Prepared By` dan `Approved By` hanya bila sudah ditandatangani di `Timesheet Signature` dan masih sesuai isinya. Baris di atas formulir menunjukkan status keduanya.
- Bila ada tanda tangan yang belum tersedia, export meminta konfirmasi lebih dulu dan menyebut siapa yang belum menandatangani beserta alasannya. Export tetap bisa dilanjutkan; kotaknya kosong.
- Mengoreksi, menambah, atau menghapus entri di sini membuat tanda tangan periode itu tidak berlaku lagi.

### Export dan pengaturan

- Export butuh `Timesheet Review - Export`, pengaturan butuh `Timesheet Review - Settings`. Role `Timesheet Reviewer` memiliki semua fungsi kecuali `Settings`. Fungsi itu bisa diberikan ke role mana pun di `Menu Access`.
- Export memuat entri dengan semua status, jadi periksa baris status sebelum mengirim file.
- Halaman hanya terbuka untuk role yang diberi aksesnya di `Menu Access`. Menu baru aktif hanya untuk EC Administrator sampai dicentang untuk role lain.

## Pertanyaan umum

**Mengapa teks di export diakhiri "..."?** Teksnya terlalu panjang untuk `Layout on the export` yang dipilih, atau sangat panjang sekali. Ringkas entri, atau pilih `Show everything` di `Settings`.

**Mengapa `Approved By` menampilkan nama yang tidak saya duga?** Project tidak punya Project Manager, Co Project Manager, atau Lead, jadi dipakai fallback approver. Tambahkan manajer ke project atau ubah fallback di `Settings`.

**Mengapa seorang employee tidak muncul di daftar?** Daftar hanya memuat orang yang punya minimal satu entri timesheet project pada periode yang dipilih. Periksa filter `Period` dan `Project`, atau pilih `Reset filters`.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetReviewController.php, app/Services/TimesheetFormService.php, app/Exports/TimesheetProjectFormExport.php, resources/views/calendar/timesheet-review.blade.php, resources/views/calendar/timesheet-review-pdf.blade.php, database/migrations/2026_12_14_000001_add_timesheet_review_menu.php -->

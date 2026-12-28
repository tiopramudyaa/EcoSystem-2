---
key: calendar-timesheet-approval
chapter: my-workspace
order: 118
title: Timesheet Approval
summary: Setujui atau tolak paket timesheet project yang menunggu Anda, satu level demi satu level.
requires: [calendar.timesheet-approval]
updated: 2026-12-23
---
`Calendar` › `Timesheet Approval` menampilkan timesheet project yang menunggu persetujuan Anda. Halaman ini dipakai untuk project pilot yang mengikuti alur bertingkat. Satu paket adalah satu karyawan, satu project, dan satu period.

## Siapa yang menggunakan

Project Manager, Project Owner, dan siapa pun yang ditunjuk sebagai penyetuju di `Management` › `Flow` › `Timesheet Approval`. Anda memerlukan izin `Timesheet Approval` di Menu Access untuk membuka halaman ini.

## Sebelum Anda mulai

- Anda hanya melihat paket yang level aktifnya adalah level Anda. Paket untuk level berikutnya muncul setelah level sebelumnya menyetujui.
- Buka `Details` lebih dulu bila ingin memeriksa entri dalam paket.

## Langkah demi langkah

1. Buka `Calendar` › `Timesheet Approval`. Tab `Waiting for me` menampilkan paket. Kolom `Progress` menunjukkan tiap level dan statusnya.
2. Pilih `Details` untuk melihat semua entri paket per tanggal, jam, durasi, presence, lokasi, dan aktivitas.
3. Pilih `Approve` untuk menyetujui level Anda. Atau pilih `Reject`, tulis alasannya, lalu konfirmasi.
4. Untuk menyetujui banyak sekaligus, centang paketnya lalu pilih `Approve selected`. Setiap paket diproses sendiri-sendiri. Paket yang tidak dapat Anda setujui dilewati dan ditampilkan.
5. Tab `History` menampilkan paket yang pernah Anda setujui atau tolak beserta hasilnya.

## Aturan yang perlu diketahui

- Hanya penyetuju level yang sedang berjalan yang dapat menyetujui atau menolak. Level berikutnya tidak dapat bertindak sebelum level sebelumnya.
- Saat Anda menyetujui level terakhir, entri berstatus submitted dalam paket menjadi `Approved`. Entri itu lalu muncul di `Timesheet Recap`.
- Menyetujui level yang bukan terakhir membuat entri tetap `Submitted` dan memindahkan paket ke level berikutnya. Penyetuju berikutnya mendapat notifikasi lonceng.
- Menolak memerlukan alasan. Entri submitted menjadi `Rejected` beserta alasan Anda, paket ditutup, dan karyawan mendapat notifikasi lonceng. Setelah diperbaiki, karyawan melakukan submit lagi dan paket baru dimulai dari level 1.
- Bila Anda juga karyawan yang mengajukan, level Anda dapat disetujui otomatis, tergantung pengaturan `Allow approving your own timesheet`.
- Level `Inform only` tidak pernah muncul di daftar tunggu Anda.
- Pada project pilot, tombol approve dan reject lama di daftar timesheet diblokir, dan pesannya mengarahkan ke halaman ini.
- Entri yang di-submit kemudian pada period yang sama bergabung ke paket yang masih menunggu. Setelah paket disetujui, entri yang diperbaiki memulai paket baru dari level 1, kecuali alur diatur agar timesheet yang disetujui tetap disetujui.

## Apa yang terjadi selanjutnya

Entri yang disetujui penuh dihitung di `Timesheet Recap`. Entri yang ditolak kembali ke karyawan untuk diperbaiki dan di-submit lagi.

## Pertanyaan umum

**Saya tidak melihat paket yang saya harapkan.** Kemungkinan paket masih di level sebelumnya, atau penyetuju level aktifnya orang lain. Minta administrator memeriksa project itu di `Management` › `Flow` › `Timesheet Approval`.

**Saya salah menyetujui.** Persetujuan suatu level tidak dapat dibatalkan di sini. Minta penyetuju berikutnya menolaknya dengan alasan, supaya karyawan dapat memperbaiki dan mengajukan ulang.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetPackageApprovalController.php, app/Services/TimesheetApprovalFlow.php, app/Http/Controllers/TimesheetController.php, resources/views/calendar/timesheet-approval.blade.php -->

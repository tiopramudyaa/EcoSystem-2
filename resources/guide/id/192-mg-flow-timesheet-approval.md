---
key: mg-flow-timesheet-approval
chapter: management
order: 19
title: Timesheet Approval
summary: Atur level persetujuan, aturan, dan project pilot untuk approval bertingkat timesheet project.
requires: [management.flow.timesheet-approval]
updated: 2026-12-23
---
`Management` › `Flow` › `Timesheet Approval` mengatur bagaimana timesheet project disetujui bertingkat. Satu paket adalah satu karyawan, satu project, dan satu period. Setiap paket melewati level yang Anda atur, dari atas ke bawah.

## Siapa yang menggunakan

Administrator, dan role yang diberi `Management` › `Flow` › `Timesheet Approval` di Menu Access. Saat halaman pertama dipasang, hanya EC Administrator yang memilikinya.

## Sebelum Anda mulai

- Tentukan project pilot. Alur baru hanya berlaku untuk project itu. Project lain tetap memakai approval yang berjalan.
- Pastikan tiap project pilot punya Project Manager atau Project Owner. Project Owner dibaca dari nama, jadi namanya harus cocok dengan tepat satu karyawan aktif.
- Tentukan siapa yang menyetujui bila suatu level kosong. Bawaannya Project Owner dari project tersebut.

## Langkah demi langkah

1. Buka `Management` › `Flow` › `Timesheet Approval`.
2. Di `1. Activation`, centang `Use the multi-level flow` dan periksa `Start date`.
3. Di `2. Approval levels`, pilih penyetuju tiap level: `Project Manager`, `Project Owner`, atau `Specific person`. Atur `What they do` menjadi `Approve` atau `Inform only`. Pakai `Add level` hingga 3 level, atau ikon tong sampah untuk menghapus.
4. Di `3. Rules`, pilih apakah orang boleh menyetujui timesheet sendiri, siapa yang dipakai bila level tidak punya penyetuju, dan apa yang terjadi bila timesheet yang sudah disetujui diedit.
5. Di `4. Pilot projects`, centang project. Pakai kotak pencarian untuk menemukannya.
6. Pilih `Save flow`. Kartu `5. Who approves each pilot project` lalu menampilkan hasilnya per project. Project bertanda `Needs attention` punya level tanpa penyetuju. Perbaiki sebelum orang melakukan submit.

## Aturan yang perlu diketahui

- Maksimal 3 level. Minimal satu level harus menyetujui. Alur yang seluruhnya `Inform only` ditolak.
- Level `Specific person` wajib punya orang. Bila cadangan adalah orang tertentu, orangnya harus dipilih.
- Tanpa Project Manager, Project Owner yang menyetujui level Project Manager.
- Dua level berurutan yang jatuh ke orang yang sama menjadi satu langkah. Contohnya saat Project Owner juga Project Manager.
- Bila penyetuju suatu level adalah orang yang melakukan submit: dengan `Allow approving your own timesheet` aktif, level itu disetujui otomatis. Bila nonaktif, penyetuju cadangan yang mengambil alih.
- Level tanpa penyetuju memakai cadangan. Jika tetap kosong, level ditandai di halaman ini, dan paket tidak dapat di-submit sampai alurnya dilengkapi.
- Level berjalan berurutan. Level berikutnya tidak dapat menyetujui sebelum level sebelumnya. Hanya penyetuju level yang sedang berjalan yang dapat menyetujui atau menolak.
- Menolak memerlukan alasan. Paket lalu ditutup sebagai ditolak dan level sesudahnya dilewati.
- Level `Inform only` tidak pernah menahan paket.
- Alur baru hanya berlaku bila diaktifkan, project adalah project pilot, dan tanggalnya sama dengan atau setelah `Start date`.
- Paket tetap memakai level saat paket dibuat. Menyimpan pengaturan baru tidak mengubah paket yang sedang menunggu.
- Pilihan edit setelah approval dapat mengikuti pengaturan Timesheet Review saat ini, atau meminta approval ulang dari level 1, atau membiarkan timesheet tetap disetujui.

## Apa yang terjadi selanjutnya

Penyetuju melihat paket yang menunggu mereka di `Calendar` › `Timesheet Approval`. Mereka memerlukan izin `Timesheet Approval` di Menu Access. Halaman ini menunjukkan siapa yang akan menyetujui tiap project pilot.

## Pertanyaan umum

**Project pilot saya bertanda `Needs attention`. Apa yang harus dilakukan?** Isi Project Manager atau Project Owner project tersebut, atau pilih orang cadangan tertentu di `3. Rules`.

**Bisakah dimatikan?** Bisa. Hapus centang `Use the multi-level flow` lalu simpan. Project kembali ke approval yang berjalan.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetApprovalFlowController.php, app/Services/TimesheetApprovalFlow.php, resources/views/management/flow/timesheet-approval.blade.php, database/migrations/2026_12_23_000005_create_timesheet_approval_tables.php -->

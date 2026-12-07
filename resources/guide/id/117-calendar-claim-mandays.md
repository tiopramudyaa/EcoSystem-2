---
key: calendar-claim-mandays
chapter: my-workspace
order: 117
title: Claim Mandays
summary: Ubah timesheet Support Anda menjadi klaim mandays terhadap kuota ticket, dan setujui atau tolak klaim sebagai Head.
requires: [calendar.claim-mandays]
updated: 2026-12-06
---
`Calendar` › `Claim Mandays` adalah tempat pekerjaan Support menjadi mandays. Anda mencatat jam kerja di `Timesheets`, lalu mengklaimnya di sini terhadap kuota yang disetujui Head pada ticket. Head menyetujui klaimnya, bukan timesheet satu per satu.

## Siapa yang menggunakan

Employee yang mencatat timesheet Support dan memegang `Claim Mandays` di `Menu Access`, serta Head yang menyetujui timesheet Support. Head dengan fungsi `Approve or Reject Support Timesheet` melihat semua klaim beserta tombol `Approve` dan `Reject`. Yang lain hanya melihat klaim miliknya sendiri.

## Sebelum Anda mulai

- Catat dulu pekerjaan Support Anda di `Calendar` › `Timesheets`. Hanya entri berstatus `Not claimed` yang bisa diklaim.
- Head harus sudah menyetujui mandays untuk Anda pada ticket (lihat proposal mandays di ticket). Tanpa kuota, tidak ada yang bisa diklaim.
- Tentukan berapa MD yang Anda gunakan. Boleh lebih besar dari hari pada timesheet yang dipilih, tetapi tidak boleh melebihi `Remaining`.

## Langkah demi langkah

### Membuat klaim

1. Buka `Calendar` › `Claim Mandays` lalu pilih `New Claim`. Tombol ini hanya tampil bila role Anda boleh membuat klaim.
2. `Submit Date` adalah hari ini dan tidak dapat diubah.
3. Pilih `Ticket`. Hanya ticket yang punya timesheet Support Anda yang belum diklaim yang ditampilkan. `Customer`, `Quota MD`, dan `Remaining` terisi dari ticket itu.
4. Centang timesheet yang dicakup klaim ini. Setiap baris menampilkan `Activity Date`, `Time`, `Duration`, dan `Days`, yaitu durasi dibagi 8 jam. `Total Days Selected` menjumlahkannya.
5. Isi `MD Consumed`. `Notes` bersifat opsional.
6. Pilih `Submit Claim`. Klaim langsung berstatus `Submitted`, dan timesheet di dalamnya ikut menjadi `Submitted`.

### Memeriksa klaim (Head)

1. Buka `Calendar` › `Claim Mandays`. Kartu `Pending Review` menghitung klaim yang menunggu Anda.
2. Pilih satu baris untuk membuka klaimnya. Anda melihat karyawan, ticket, kuota, sisa, `MD Consumed`, `Total Days Selected`, catatan, dan semua timesheet di dalamnya.
3. Pilih `Approve`, atau pilih `Reject`, tulis alasannya, lalu pilih `Confirm Reject`.

### Mengikuti klaim Anda

Kartu menghitung klaim per status. Pilih kartu untuk menyaring daftar, atau ketik di kotak pencarian untuk mencari ticket, customer, atau nama. Di `Timesheets`, kolom `Claim` pada entri Support menautkan ke klaimnya.

## Aturan yang perlu diketahui

Aturan ini diperiksa di server saat Anda mengirim, menyetujui, atau menolak.

### Siapa boleh apa

- Membuat klaim memerlukan fungsi `Create Claim Mandays` di `Menu Access` dan hak mencatat timesheet Support. Tanpa keduanya permintaan ditolak, meskipun dikirim langsung.
- Menyetujui atau menolak memerlukan fungsi `Approve or Reject Support Timesheet`. Tidak ada aturan tambahan yang menghentikan orang yang memegang kedua fungsi untuk menyetujui klaimnya sendiri.
- Tanpa fungsi menyetujui, Anda hanya melihat klaim milik sendiri, dan membuka klaim orang lain ditolak.
- Timesheet Support tidak lagi dikirim, disetujui, atau ditolak satu per satu. Semuanya dilakukan pada klaim.

### Syarat sebuah klaim

- Minimal satu timesheet dipilih. Semuanya harus milik Anda, berupa entri Support dari ticket yang dipilih, dan berstatus `Not claimed`. Entri yang sudah ada di klaim yang menunggu atau disetujui tidak dapat diklaim lagi.
- `MD Consumed` harus lebih dari 0 dan paling banyak 9999, serta tidak boleh melebihi `Remaining` Anda pada ticket itu. Boleh lebih besar dari `Total Days Selected`. Gunakan `Notes` untuk menjelaskannya.
- `Quota MD` adalah hari yang disetujui Head untuk Anda pada ticket, termasuk additional yang disetujui. `Remaining` adalah kuota dikurangi klaim Anda yang berstatus `Submitted` atau `Approved`. Klaim yang ditolak mengembalikan MD-nya.
- Anda memerlukan kuota yang disetujui pada ticket, bila tidak klaim ditolak dan Anda diminta menghubungi Head.
- Bila personnel subarea Anda `Project`, satu klaim paling banyak 1 MD. Pecah jumlah yang lebih besar menjadi beberapa klaim.
- `Submit Date` selalu hari ini. Bila role Anda termasuk domain Project atau Support, tanggal itu harus jatuh di periode yang terbuka: periode berjalan, atau periode sebelumnya selama masih terbuka. Bila tidak, klaim ditolak dan Anda dapat meminta akses `Closed Period`. EC Administrator dan RPMO Head tidak dibatasi aturan ini.
- Catatan paling banyak 1000 karakter.

### Akibat sebuah keputusan

- Hanya klaim `Submitted` yang dapat disetujui atau ditolak.
- `Approve` memeriksa kuota sekali lagi, tanpa menghitung klaim itu sendiri. Bila kuota diturunkan setelah Anda mengirim dan klaim tidak lagi muat, persetujuan ditolak. Menyetujui membuat klaim dan semua timesheet-nya `Approved` serta mencatat penyetuju dan waktunya. Klaim yang disetujui bersifat final.
- `Reject` memerlukan alasan tertulis, paling banyak 1000 karakter. Klaim menjadi `Rejected`, MD-nya kembali ke `Remaining`, dan timesheet-nya kembali menjadi `Not claimed` dan menampilkan `Returned from` klaim ini di `Timesheets`. Klaim yang ditolak tidak dapat diubah: pilih timesheet itu lagi di klaim baru.
- Karyawan mendapat notifikasi tentang keputusannya, dan approver mendapat notifikasi saat klaim dikirim.

### Pengaruh ke halaman lain

- Laporan `MD Validation`, `MD Recap`, dan export timesheet menghitung hari dari klaim yang berstatus `Submitted` atau `Approved`. Bila sebuah klaim mencakup beberapa timesheet, MD-nya dibagi ke timesheet itu sebanding dengan durasinya.
- Timesheet dalam klaim yang menunggu atau disetujui tidak dapat diubah atau dihapus, bahkan dengan `Delete Timesheet in Any Status`.

## Apa yang terjadi selanjutnya

Klaim yang disetujui memakai MD-nya pada ticket secara permanen. Klaim yang ditolak menampilkan alasannya: perbaiki yang diminta lalu klaim timesheet yang sama lagi. Notifikasi tentang klaim membuka halaman ini.

## Pertanyaan umum

**Mengapa sebuah ticket tidak ada di daftar?** Ticket itu tidak punya timesheet Support Anda yang belum diklaim, atau Anda belum punya kuota yang disetujui di sana.

**Bisakah saya mengklaim MD lebih banyak dari jam yang saya catat?** Bisa, sampai `Remaining`. Hari pada timesheet yang dipilih hanya panduan, ditampilkan sebagai `Total Days Selected`.

**Bisakah saya mengubah klaim setelah dikirim?** Tidak. Minta approver menolaknya, lalu klaim timesheet itu lagi.

**Mengapa klaim saya ditolak karena periode?** Periode hari ini belum terbuka untuk domain Anda. Hubungi RPMO atau minta akses `Closed Period`.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/CalendarController.php, app/Http/Controllers/MandaysClaimController.php, app/Services/MandaysClaimService.php, app/Models/MandaysClaim.php, resources/views/calendar/claim-mandays.blade.php, public/js/calendar-claim-mandays.js -->

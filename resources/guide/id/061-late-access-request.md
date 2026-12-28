---
key: late-access-request
chapter: work-service
order: 61
title: Akses Terlambat Timesheet
summary: Minta akses Closed Period atau Back Date saat ada timesheet terlewat, dan cara Head lalu RPMO memutuskannya.
requires: [calendar.timesheets, rpmo.periods]
updated: 2026-12-28
---
`Request Late Access` memberi izin sementara untuk mengisi timesheet yang terlewat. Setiap permintaan diputuskan dua tahap: Head tim Anda, lalu RPMO. Ada dua tipe.

| Request Type | Yang dibuka | Berlaku |
|---|---|---|
| `Closed Period` | Satu periode penuh yang sudah lewat atau ditutup untuk tim Anda | 2 hari (48 jam) sejak RPMO menyetujui, kecuali pengaturannya diubah RPMO |
| `Back Date` | Paling banyak 5 tanggal lampau pada satu project, untuk timesheet `Project` | Sama dengan `Closed Period` |

## Siapa yang menggunakan

| Peran dalam alur | Yang dilakukan | Siapa |
|---|---|---|
| Pemohon | Mengirim permintaan dan menulis alasan | Konsultan tim Project dan tim Support |
| Persetujuan 1 | Menyetujui atau menolak permintaan timnya sendiri | Pemegang izin `Manage Project Domain` atau `Manage Support Domain` (bawaan: Delivery Project Head dan Delivery Support Head) |
| Persetujuan 2 | Menyetujui atau menolak setelah Head | Pemegang izin `Manage Global` (bawaan: Delivery RPMO Head) |

EC Administrator memegang ketiga izin itu. Izin dapat diatur di `Control Center` › `Menu Access`.

## Sebelum Anda mulai

- Tentukan tipe yang Anda butuhkan. Untuk mengisi timesheet `Project` pada hari lampau Anda perlu `Back Date`. Bila hari itu ada di periode yang sudah lewat, Anda perlu `Closed Period` lebih dulu, baru `Back Date`.
- `Back Date` memerlukan fungsi `Create Timesheet` dan `Log Project Timesheet`, serta project aktif yang timnya Anda ikuti.
- Hanya anggota tim Project dan tim Support yang dapat meminta. Role lain ditolak.

## Langkah demi langkah

### Back date hari di periode yang masih terbuka

![Jendela Request Late Access pada tipe Back Date dengan satu tanggal terpilih, daftar project, dan alasan](images/guide/late-access-backdate-request.png)

*Tangkapan layar dengan data contoh.*

1. Buka `Calendar` › `Timesheets` lalu pilih `Request Late Access`.
2. Pada `Request Type`, pilih `Back Date`.
3. Pilih `Date`. Tanggalnya ditambahkan di bawah isian. Tambahkan tanggal lain bila perlu.
4. Pilih `Project`, tulis `Reason / Notes`, lalu pilih `Submit Request`.
5. Pantau di `My History`: menunggu Head, lalu RPMO. Setelah disetujui statusnya `Active` beserta sisa waktunya.
6. Pilih `Create Timesheet`, pilih `Project`, lalu pada `Submit Date` pilih hari bertanda `(back date)`.
7. Lengkapi isian, pilih `Save Timesheet`, lalu kirim draft sebelum akses berakhir.

![Formulir Log Working Hours dengan Submit Date back date, label Back dated, dan batas akses](images/guide/timesheets-log-backdate.png)

*Tangkapan layar dengan data contoh.*

### Bila periodenya sudah lewat

![Pemberitahuan bahwa periode sudah lewat dan perlu permintaan Closed Period dulu, dengan tombol Request Closed Period](images/guide/late-access-passed-notice.png)

*Tangkapan layar dengan data contoh.*

1. Bila Anda memilih tanggal di periode yang sudah lewat, muncul pesan: "This period has already passed, so you can't back date yet." Tanggal itu tidak ditambahkan.
2. Pilih `Request Closed Period`. Periodenya sudah terpilih. Tulis alasan lalu pilih `Submit Request`.
3. Tunggu sampai Head dan RPMO menyetujui.
4. Buka `Back Date` lagi. Tanggal itu sekarang diterima. Lanjutkan seperti di atas.

### Sebagai Head (persetujuan 1)

1. Tim Project: buka `Calendar` › `Timesheets`, pilih tab `Project`, lalu `Review Late Access`. Tim Support: buka `RPMO` › `Period Management` lalu pilih `Exception Requests`. Jendelanya berjudul `Late Access Requests`.
2. Di tab `Pending`, periksa `Requester`, `Type`, `Period / Date`, dan `Project`. Pilih `View reason` untuk membaca alasan pemohon.
3. Pilih `Approve`, lalu konfirmasi. Untuk menolak, pilih `Reject` dan tulis `Reason`.
4. Untuk menyetujui beberapa sekaligus, centang barisnya lalu pilih `Approve Selected`, atau pilih `Approve All` tanpa mencentang. Konfirmasinya cukup sekali.

### Sebagai RPMO (persetujuan 2)

1. Buka jendela yang sama. Baris itu menampilkan nama Head. `View reason` membuka alasan dan catatan Head.
2. Pilih `Approve`, `Approve Selected`, atau `Approve All`, lalu konfirmasi. Dialognya menampilkan sampai kapan akses aktif.
3. Untuk menolak, pilih `Reject` dan tulis `Reason`. Penolakan dilakukan satu per satu.
4. Tab `Approved` dan `Rejected` menyimpan riwayatnya.

### Mengubah pengaturan (RPMO)

1. Buka jendela `Late Access Requests` lalu pilih `Settings`.
2. Di `Access duration`, pilih jumlah hari atau batas waktu tetap. Batas waktu tetap yang sudah lewat diganti jumlah hari.
3. Pilih apakah `Reason when requesting` dan `Notes when approving` wajib, opsional, atau tidak diminta. Bawaannya alasan wajib dan catatan tidak diminta.
4. Di `Reason and notes in the approval list`, pilih `Show` untuk kolom `Reason`, `Hide, open with View reason` (bawaan), atau `Hide`. Teks yang disembunyikan tetap tersimpan.
5. Atur kapan karyawan diingatkan mengisi timesheet, paling banyak 5 pengingat. Contohnya menampilkan jam yang dihasilkan.
6. Pilih `Save settings`. Akses yang sudah disetujui tidak berubah batas waktunya.

## Aturan yang perlu diketahui

### Kedua tipe

- Pemohon diingatkan selama aksesnya aktif dan timesheet-nya belum diajukan. Bawaannya: 2 jam setelah disetujui, pukul 17:30 di hari yang sama, dan pukul 09:00 besoknya. Pengingat yang dihitung dalam jam dilewati bila jatuh di luar pukul 08:00 sampai 17:00.
- Head memutuskan lebih dulu, lalu RPMO. Catatan wajib saat menolak, dan saat menyetujui hanya bila diatur wajib oleh RPMO. Penolakan mengakhiri alur dan pemohon membaca alasannya.
- Secara bawaan alasan wajib diisi, paling banyak 1000 karakter. RPMO dapat membuatnya opsional atau tidak diminta.
- Seorang Head hanya melihat permintaan tim yang dikelolanya.
- Project Head memutuskan di `Calendar` › `Timesheets` bila memegang `Manage Project Domain`, bisa membuka `Timesheets`, dan memegang `Approve or Reject Project Timesheet`. Bila tidak, ia memutuskan di `Period Management`. Notifikasi permintaan baru membuka tempat yang sesuai.

### Closed Period

- Satu permintaan per orang per periode. Selama masih menunggu atau aksesnya aktif, permintaan lain ditolak. Setelah ditolak atau berakhir, mengirim lagi memulai persetujuan dari awal.
- Daftar menawarkan periode yang sudah ditutup, ditutup untuk tim Anda, atau lebih lama dari periode sebelumnya.
- `Closed Period` saja belum membuat Anda bisa back date timesheet `Project`. Anda juga perlu `Back Date`.

### Back Date

- Hanya untuk timesheet `Project`. `Non Project` selalu bertanggal hari ini.
- Hanya tanggal lampau, 1 sampai 5 per permintaan, semuanya untuk satu project.
- Tanggalnya harus ada di periode yang bisa Anda isi: terbuka untuk tim Anda, atau tercakup akses `Closed Period` yang aktif. Periode berjalan atau sebelumnya yang belum dibuka tidak bisa diminta: tunggu sampai dibuka.
- Permintaan kedua untuk tanggal dan project yang sama ditolak selama yang pertama masih menunggu atau aktif.
- Anda tidak dapat memutuskan permintaan `Back Date` milik sendiri.
- Akses berlaku selama pengaturan Late Access, dihitung sejak persetujuan RPMO. Akses berakhir lebih cepat bila akses `Closed Period` untuk tanggal itu berakhir lebih dulu. Bila tanggal yang diminta tidak bisa diisi lagi saat RPMO memutuskan, persetujuan ditolak.
- Selama akses aktif Anda dapat menyimpan, mengubah, dan mengirim entri pada tanggal dan project itu. Jam tidak boleh bertumpuk, dan aktivitas harus berjalan pada tanggal itu. Lokasi yang dipakai adalah lokasi saat Anda menyimpan.
- Bila periode ditutup setelah persetujuan, menyimpan entri baru dan mengirim ditolak sampai Anda juga punya akses `Closed Period`. Draft yang sudah ada masih bisa diubah pada tanggal yang sama.
- Setelah akses berakhir, draft tidak dapat diubah atau dikirim. Kirim permintaan baru untuk tanggal dan project yang sama, atau hapus draft itu.
- Entri back date tetap timesheet `Project`. Memindahkannya ke project lain memerlukan akses untuk project itu.
- EC Administrator dan RPMO Head tetap dapat mengubah atau mengirim entri back date yang sudah ada setelah akses berakhir, selama project tidak diganti.

## Apa yang terjadi selanjutnya

Anda diberi tahu pada setiap keputusan. Akses yang disetujui hanya berlaku untuk Anda, untuk yang Anda minta, sampai berakhir. Timesheet yang dikirim mengikuti persetujuan biasa.

## Pertanyaan umum

**Saya memilih tanggal lalu muncul pesan periode sudah lewat.** Minta `Closed Period` untuk bulan itu dulu. Setelah disetujui, minta `Back Date`.

**`Closed Period` saya sudah disetujui tetapi `Submit Date` tetap hanya hari ini.** Untuk timesheet `Project`, minta juga `Back Date`.

**Tombol `Request Late Access` tidak ada.** Tombol ini muncul untuk orang yang membuat timesheet sendiri, bukan di halaman persetujuan.

**Akses saya habis sebelum sempat mengirim.** Kirim permintaan baru dan jelaskan alasannya.

<!-- sources: app/Services/PeriodService.php, app/Services/TimesheetBackdateService.php, app/Http/Controllers/PeriodManagementController.php, app/Http/Controllers/TimesheetBackdateController.php, app/Http/Controllers/TimesheetController.php, resources/views/calendar/timesheets.blade.php, resources/views/rpmo/periods/index.blade.php -->

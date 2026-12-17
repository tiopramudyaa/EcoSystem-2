---
key: calendar-claim-mandays
chapter: my-workspace
order: 117
title: Claim Mandays
summary: Ubah timesheet Support Anda menjadi klaim mandays terhadap kuota ticket, saring dan ekspor klaim, serta setujui atau tolak klaim sebagai Head.
requires: [calendar.claim-mandays]
updated: 2026-12-16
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

1. Buka `Calendar` › `Claim Mandays` lalu pilih `New Claim`. Tombol ini hanya tampil bila role Anda boleh membuat klaim. Untuk kembali ke entri Support Anda, pilih `Back` di kiri atas halaman. Tombol ini tampil bila Anda boleh membuka `Timesheets`.
2. `Submit Date` adalah hari ini dan tidak dapat diubah. Baris di bawahnya menyebut periode pelaporan klaim ini.
3. Pilih `Ticket`. Semua ticket yang punya timesheet Support Anda ditampilkan; yang bertanda `nothing left to claim` tidak punya entri bebas. `Customer`, `Quota MD`, dan `Remaining` terisi otomatis.
4. Semua timesheet Anda pada ticket itu tampil, terbaru di atas dan bernomor di kolom `No`. Centang yang dicakup klaim ini. Baris abu-abu bergembok tidak bisa dicentang: kolom `Claim` menyebut klaim yang memegangnya beserta statusnya. `Days` adalah durasi dibagi 8 jam.
5. Isi `MD Consumed`. `Notes` opsional. `After Claim` menunjukkan sisa `Remaining` setelah klaim ini. Catatan kuning muncul bila MD melebihi `Total Days Selected`: jelaskan di `Notes`.
6. Pilih `Submit Claim`. Klaim langsung berstatus `Submitted`, dan timesheet di dalamnya ikut menjadi `Submitted`.

### Memeriksa klaim (Head)

1. Buka `Calendar` › `Claim Mandays`. Kartu `Pending Review` menghitung klaim yang menunggu Anda.
2. Pilih satu baris untuk membuka klaimnya. Banner kuning di atas muncul bila `MD Consumed` melebihi `Total Days Selected`. Di bawahnya ada ticket (judul, tipe, status; pilih nomornya untuk membuka), data klaim, kuota karyawan itu di ticket, dan catatan.
3. `Timesheets in this claim` memuat semua entri, terbaru dulu dan bernomor di kolom `No`. `Where` berisi `On Site` atau `Remote`, lokasi, dan alamat GPS (tautan ke peta). `Work Description` menyertakan catatan entri.
4. `Other claims on this ticket` menunjukkan siapa lagi yang mengklaim MD di ticket itu.
5. Pilih `Approve`, atau pilih `Reject`, tulis alasannya, lalu pilih `Confirm Reject`.

### Mengikuti klaim Anda

Kartu menghitung klaim per status. Pilih kartu untuk menyaring daftar. Di `Timesheets`, kolom `Claim` pada entri Support menautkan ke klaimnya. Baris di bawah daftar menjumlahkan klaim yang tampil: `Total MD Consumed` (`Approved` dan `Waiting`) serta `Total Days Selected`. MD yang ditolak disebut terpisah. Segitiga kuning menandai klaim menunggu yang MD-nya melebihi harinya.

### Menyaring daftar

1. Saring dan urutkan dari header tabel, sama seperti di daftar Ticket. Pilih judul kolom untuk membuka panelnya. `Claim` dan `Ticket` menerima teks. `Submit Date` menerima tanggal `From` dan `To`. `Customer` dan `Name` (khusus Head) berupa dropdown dengan kotak pencarian: ketik beberapa huruf untuk menemukan customer atau orangnya, lalu pilih. `Period` dan `Status` juga dropdown. `Period` adalah periode pelaporan klaim. Ikon corong pada judul berarti kolom itu sedang disaring.
2. Setiap panel juga punya `Sort Ascending` dan `Sort Descending`. Daftar dimulai dengan klaim terbaru di atas. Klaim yang nilainya kosong pada kolom yang diurutkan ditaruh di akhir.
3. Kartu status bekerja bersama filter ini. Untuk menghapus satu filter, pilih `Clear` di panelnya atau pilih `All` di dropdown-nya.

### Memilih beberapa klaim

Hanya Head yang melihat kotak centang. Kotak hanya muncul pada klaim yang masih `Submitted`. Klaim yang sudah `Approved` atau `Rejected` menampilkan ikon gembok dan tidak bisa dicentang.

1. Centang kotak di awal baris, atau centang kotak di header untuk memilih semua klaim `Submitted` yang ditampilkan filter. Sebuah bar muncul dengan jumlah yang dipilih.
2. Pilih `Approve` atau `Reject` di bar itu untuk memutuskan sekaligus semua klaim terpilih. Untuk `Reject`, tulis satu alasan. Alasan itu dikirim ke setiap karyawan yang klaimnya ditolak.
3. Bar menyebutkan berapa klaim terpilih yang sedang menunggu keputusan.
4. Bila ada klaim yang tidak dapat diputuskan, misalnya karena sudah tidak muat di kuotanya, jendela tetap terbuka dan mendaftar tiap klaim itu beserta alasannya. Klaim lainnya sudah diputuskan.
5. Pilih `Clear` untuk membatalkan semua centang.

### Mengekspor klaim

1. Pilih `Export Claims` di atas daftar. Bila Head mencentang baris, tombolnya menjadi `Export Selected` dengan jumlahnya, dan hanya baris itu yang diekspor. Bila tidak, semua klaim yang ditampilkan filter diekspor, apa pun statusnya.
2. Jendela berjudul `Export Claim Mandays` terbuka. Pilih `Template` dan centang `Fields` yang diinginkan, sama seperti pada export timesheet. Lihat [[calendar-timesheet]].
3. Pilih `Export`. Berkasnya punya dua sheet. `Claims` berisi satu baris per klaim. `Timesheets` berisi satu baris per timesheet, termasuk `MD Share` (MD klaim dibagi menurut durasi), lokasi, alamat GPS, uraian, dan catatan. Pilihan `Fields` hanya berlaku untuk sheet `Claims`.

## Aturan yang perlu diketahui

Aturan ini diperiksa di server saat Anda mengirim, menyetujui, atau menolak.

### Siapa boleh apa

- Membuat klaim memerlukan fungsi `Create Claim Mandays` di `Menu Access` dan hak mencatat timesheet Support. Tanpa keduanya permintaan ditolak, meskipun dikirim langsung.
- Menyetujui atau menolak memerlukan fungsi `Approve or Reject Support Timesheet`. Tidak ada aturan tambahan yang menghentikan orang yang memegang kedua fungsi untuk menyetujui klaimnya sendiri.
- Tanpa fungsi menyetujui, Anda hanya melihat klaim milik sendiri, dan membuka klaim orang lain ditolak.
- `Approve` dan `Reject` massal memerlukan fungsi yang sama dengan memutuskan satu klaim, dan tiap klaim diperiksa sendiri-sendiri: aturan kuota dan status yang sama berlaku, dan satu klaim yang ditolak tidak menghentikan yang lain.
- Di jendela klaim, approver melihat klaim lain semua karyawan di ticket itu. Yang lain hanya melihat klaim miliknya.
- Peringatan MD melebihi hari tidak memblokir apa pun, dan hanya tampil pada klaim `Submitted`, termasuk sebelum `Approve` massal.
- Di blok kuota, `Already Approved` dan `Other Claims Waiting` adalah klaim lain karyawan yang sama di ticket itu. `Remaining After` adalah kuota dikurangi itu dan klaim ini; klaim ditolak tidak dikurangkan.
- Semua orang yang dapat membuka halaman ini boleh mengekspor, tetapi berkas hanya berisi klaim yang boleh Anda lihat. Tanpa fungsi menyetujui itu berarti klaim milik Anda sendiri, meskipun permintaan dikirim langsung.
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
- `Approve` memeriksa kuota sekali lagi, tanpa menghitung klaim itu sendiri. Bila kuota diturunkan setelah Anda mengirim dan klaim tidak lagi muat, persetujuan ditolak. Menyetujui membuat klaim dan semua timesheet-nya `Approved` serta mencatat penyetuju dan waktunya di klaim dan timesheet (lihat `Action By`). Klaim yang disetujui bersifat final.
- `Reject` memerlukan alasan tertulis, paling banyak 1000 karakter. Klaim menjadi `Rejected`, MD-nya kembali ke `Remaining`, dan timesheet-nya kembali menjadi `Not claimed` dan menampilkan `Returned from` klaim ini di `Timesheets`. Klaim yang ditolak tidak dapat diubah: pilih timesheet itu lagi di klaim baru.
- Karyawan mendapat notifikasi tentang keputusannya, dan approver mendapat notifikasi saat klaim dikirim.

### Pengaruh ke halaman lain

- Laporan `MD Validation`, `MD Recap`, dan export timesheet menghitung hari dari klaim yang berstatus `Submitted` atau `Approved`. Bila sebuah klaim mencakup beberapa timesheet, MD-nya dibagi ke timesheet itu sebanding dengan durasinya.
- Timesheet dalam klaim yang menunggu atau disetujui tidak dapat diubah atau dihapus. Klaim yang ditolak melepaskannya kembali.

## Apa yang terjadi selanjutnya

Klaim yang disetujui memakai MD-nya pada ticket secara permanen. Klaim yang ditolak menampilkan alasannya: perbaiki yang diminta lalu klaim timesheet yang sama lagi. Notifikasi tentang klaim membuka halaman ini.

## Pertanyaan umum

**Mengapa sebuah ticket tidak ada di daftar?** Anda belum punya timesheet Support di ticket itu. Ticket yang sudah dihapus hanya tampil selama masih ada entri yang bisa diklaim.

**Bisakah saya mengklaim MD lebih banyak dari jam yang saya catat?** Bisa, sampai `Remaining`. `Total Days Selected` hanya panduan.

**Bisakah saya mengubah klaim setelah dikirim?** Tidak. Minta approver menolaknya, lalu klaim lagi.

**Mengapa klaim saya ditolak karena periode?** Periode hari ini belum terbuka untuk domain Anda. Hubungi RPMO atau minta akses `Closed Period`.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/CalendarController.php, app/Http/Controllers/MandaysClaimController.php, app/Services/MandaysClaimService.php, app/Models/MandaysClaim.php, resources/views/calendar/claim-mandays.blade.php, public/js/calendar-claim-mandays.js -->

---
key: accommodation
chapter: my-workspace
order: 118
title: Accommodation
summary: Ajukan pesawat, kereta, dan hotel untuk employee pada ticket support atau project. Email langsung terkirim dan penerima menyetujui atau menolak dari email.
requires: [accommodation]
updated: 2026-12-16
---
`Accommodation` adalah tempat permintaan akomodasi dibuat dan dikirim. Satu permintaan berisi daftar employee, tiap baris berupa pesawat, kereta, atau hotel, untuk ticket support atau project. Saat Anda mengajukan, EcoSystem langsung mengirim email beserta lampirannya. Email itu punya tombol `Approve` dan `Reject`, jadi penerima dapat memutuskan tanpa login, atau memutuskan di halaman permintaan.

## Siapa yang menggunakan

Siapa pun yang rolenya memegang menu `Accommodation` di Menu Access. Anda melihat permintaan yang Anda buat, yang memuat nama Anda di sebuah baris, dan yang diemailkan ke Anda.

- Dengan fungsi `Create Accommodation Request`, `Create Accommodation` tampil dan Anda dapat menyimpan, mengedit, mengajukan, dan menghapus draft.
- Dengan fungsi `Manage All Accommodation Requests`, Anda melihat semua permintaan dan dapat membatalkan, mengirim ulang, serta menghapus note apa pun.

## Sebelum Anda mulai

- Ketahui siapa yang memutuskan (orang dengan `Manage All Accommodation Requests`) dan ticket atau project-nya.

## Langkah demi langkah

### Membuat permintaan

1. Buka `Accommodation` di sidebar lalu pilih `Create Accommodation`.
2. Pilih `Type`. Untuk `Support`, buka daftar `Ticket` dan pilih satu. Untuk `Project`, pilih `Project`.
3. Ketik `Description` singkat. Di `To`, serta `CC` atau `BCC` bila perlu, ketik alamat lalu tekan Enter: alamat menjadi chip.
4. Tambahkan `Notes` dan `Attachment` bila perlu.
5. Di `Employees` isi satu baris per employee dan jenisnya: `Employee` (ketik untuk mencari), `Start Date` dan `Finish Date` (kalender, tanggal dahulu), `Leave From`, `Destination`, `Accommodation Type` (`Plane`, `Train`, atau `Hotel`), dan `Notes`. `Add row` menyalin baris di atasnya.
6. Pilih `Save as Draft` untuk menyimpan secara pribadi, atau `Submit and Send Email` untuk mengirim sekarang.

Permintaan tampil sebagai `Submitted`. Email dikirim sesudah halaman menjawab: `Email` menampilkan `Sending`, lalu `Sent` atau `Failed` tanpa memuat ulang halaman.

### Yang dilakukan penerima

Setiap alamat di `To` mendapat email dan tautannya sendiri. Salah satu tombol di email membuka halaman berisi rincian. Penerima mengonfirmasi `Approve` (catatan opsional) atau `Reject` (alasan wajib untuk menolak), lalu memilih `Send reply`. Hanya `Send reply` yang memutuskan. Di HP halaman langsung bergulir ke balasan bila Anda datang dari tombol di email.

### Menyetujui atau menolak di halaman

Bila email dikirim ke Anda, atau Anda memegang `Manage All Accommodation Requests`, dan perjalanan itu bukan untuk Anda, buka permintaannya selama masih `Submitted`. `Approve` membuka jendela untuk catatan (opsional) dan diakhiri `Confirm Approve`; `Reject` meminta alasan dan diakhiri `Confirm Reject`.

### Memantau permintaan

Klik baris untuk membuka halamannya. Percakapan menampilkan email permintaan seperti yang terkirim, dan kemudian email keputusan (disetujui, ditolak, atau dibatalkan) sebagai gelembung email sendiri lengkap dengan `To` dan `CC`, sama seperti di chat ticket. Gelembung menyimpan isi yang terkirim: membatalkan permintaan yang sudah disetujui menambah gelembung `Cancelled` dan gelembung persetujuannya tetap. Halaman menunjukkan `Waiting for a reply` atau alasan pengiriman gagal. Semua yang terlibat mendapat notifikasi saat diajukan, ada pesan, diputuskan, atau dibatalkan (juga oleh pembuatnya), kecuali yang melakukannya. Persetujuan, penolakan, atau pembatalan juga mengirim email ke pembuat dan orang di baris, dengan salinan ke `To` dan `CC`.

### Membatalkan permintaan

Selama masih `Submitted` atau `Approved` (perjalanan batal), pembuat atau pemegang `Manage All Accommodation Requests` dapat memilih `Cancel Request`, menulis alasan di jendela yang muncul, lalu memilih `Confirm Cancel` (`Keep Request` untuk mundur). Permintaan tampil sebagai `Cancelled`, bukan `Rejected`, dengan `Cancelled By`.

### Mengirim ulang email

Selama permintaan `Submitted`, `Resend Email` tersedia. Perbaiki alamat di atas kotak pesan bila perlu, lalu pilih tombolnya. Jika tautan lama masih berlaku, Anda diminta konfirmasi. Setelah pengiriman yang gagal di tengah jalan, kirim ulang hanya ke alamat yang belum menerima email, dan tautan alamat lain tetap berlaku. Jika sistem email melaporkan alamat tidak terjangkau, permintaan berstatus `Failed` dengan alamat itu, supaya Anda bisa memperbaikinya dan mengirim ulang ke alamat itu saja.

Setelah diputuskan, `Resend Email` hanya tampil bila email keputusan gagal atau dilaporkan tidak terjangkau. Tombol itu mengirim ulang email keputusan ke pembuat dan orang di baris, dengan salinan ke `To` dan `CC`. Alamat pembuat dan orang di baris diambil dari data karyawan, jadi perbaiki di sana dulu bila salah.

### Pengingat

Bila 3 hari belum ada jawaban, alamat di `To` dikirimi email sekali lagi, dan sekali lagi 2 hari sebelum tautan kedaluwarsa. Mereka juga mendapat notifikasi di EcoSystem, dan pembuat diberi tahu pada pengingat kedua. Pengingat dikirim tiap hari pukul 08:00, hanya untuk permintaan yang emailnya berstatus `Sent`.

### Berdiskusi tentang permintaan

Buka permintaan yang bukan draft untuk memakai chat-nya. Di atas kotak pesan ada `To`, `CC`, dan `BCC` yang dapat Anda ubah kapan saja. Tulis, lalu pilih `Send via Email` untuk mengirim email ke alamat itu, atau `Internal Note` untuk menyimpannya di EcoSystem saja. Pada permintaan `Support`, `Internal Note` juga tampil di chat ticket.

### Dari ticket

Di halaman ticket, `View Requests` pada panel `Accommodation` membuka tabel permintaan support ticket itu. `New Request` di sana membuka form dengan ticket terpilih.

### Membaca daftar

Cari daftar dan gunakan tab status. Setiap header kolom membuka panel untuk mengurutkan dan menyaring. `Clear filters` mereset semuanya. Di HP daftar menampilkan `Request For`, `Desc`, dan `Status` (nama project, deskripsi ticket, dan deskripsi yang panjang dibungkus sampai dua baris), sedangkan kolom lain diurutkan atau disaring lewat menu `Sort or filter by...` di atas kotak pencarian; buka permintaan untuk selebihnya, dan formulir menampilkan tiap baris karyawan sebagai kartu.

## Aturan yang perlu diketahui

### Siapa boleh melakukan apa

- Membuka halaman perlu menu `Accommodation`. Membuat, mengedit, dan mengajukan draft perlu `Create Accommodation Request`. Melihat permintaan semua orang, membatalkan, mengirim ulang, dan menghapus note apa pun perlu `Manage All Accommodation Requests`.
- Draft milik pembuatnya. Orang lain tidak dapat melihat, mengedit, mengajukan, atau menghapusnya. Permintaan yang sudah diajukan dilihat oleh pembuatnya, orang di barisnya, orang di `To`, `CC`, atau `BCC` (dicocokkan dengan email login atau email kerja), dan manager.
- Menyetujui atau menolak untuk orang di `To` dan manager, tidak pernah pembuatnya dan tidak pernah orang yang menjadi tujuan perjalanan (baris), bahkan bila ia manager atau lewat tautan ke alamatnya sendiri. Tautan email memutuskan atas nama alamat tujuannya, jadi jangan diteruskan.
- Permintaan `Support` hanya boleh menunjuk ticket yang ditugaskan ke Anda; `Manage All Accommodation Requests` dapat memilih ticket terbuka mana pun.
- Alamat `BCC` hanya terlihat oleh pembuat dan manager.

### Syarat sebuah permintaan

- Wajib: `Type`, `Description`, `To`, `Ticket` (support) atau `Project` (project), dan 1 sampai 30 baris. Draft memerlukan hal yang sama.
- Ticket harus ada dan tidak `Closed` atau `Cancelled`. Daftar `Ticket` menawarkan ticket terbuka yang ditugaskan ke Anda, atau semua ticket terbuka bagi administrator. Mengetik hanyalah pencarian. Project harus ada dan belum ditutup.
- Setiap baris memerlukan `Employee` aktif, `Destination`, dan `Accommodation Type`. `Start Date` tidak boleh di masa lalu atau lebih dari 2 tahun ke depan, dan satu menginap tidak boleh lebih dari satu tahun. `Leave From` wajib untuk `Plane` dan `Train`, dan tidak dipakai untuk `Hotel`.
- Untuk `Plane` dan `Train`, `Finish Date` boleh sama dengan `Start Date` tetapi tidak lebih awal. Untuk `Hotel` harus lebih akhir, sehingga menginap minimal satu malam.
- Hanya malam hotel yang diperiksa: satu employee tidak boleh punya malam hotel yang bertumpuk dalam satu permintaan atau dengan permintaan lain yang `Submitted` atau `Approved`. Check out di hari menginap lain dimulai tidak masalah. Draft serta permintaan yang ditolak atau dibatalkan tidak pernah menghalangi.
- `To` memerlukan 1 sampai 10 alamat valid, dan tiap alamat harus milik karyawan aktif yang boleh menyetujui permintaan accommodation (memegang `Manage All Accommodation Requests`). Ia yang memutuskan, jadi alamat luar ditolak di sini; taruh orang lain di `CC` atau `BCC`. Permintaan yang sudah terkirim dengan alamat lain tetap berjalan; aturan berlaku saat Anda mengajukan atau mengubah `To`. `CC` dan `BCC` masing-masing maksimal 10, dan orang di baris masuk `CC` selama masih muat. Satu alamat hanya berada di satu baris.
- `Description` serta tiap `Destination` atau `Leave From` maksimal 200 karakter, `Notes` 2000, dan catatan baris 500.
- Lampiran: maksimal 5 file, tiap file sampai 2 MB dan total 2,5 MB. File yang isi aslinya halaman web atau program ditolak walau ekstensinya diizinkan.

### Status

- Permintaan dimulai sebagai `Draft`, atau `Submitted` bila langsung diajukan. Pengajuan memeriksa semuanya lagi dan mengirim email.
- Penerima atau manager memindahkan `Submitted` ke `Approved` atau `Rejected`. Balasan pertama bersifat final, walau beberapa orang menerima email. Penolakan perlu alasan; catatan persetujuan opsional. Keduanya maksimal 1000 karakter. Catatan persetujuan tampil sebagai `Approval Note`, di chat, notifikasi, dan email keputusan, dan tetap ada bila permintaan kemudian dibatalkan.
- Permintaan yang sudah diajukan tidak dapat diedit atau dihapus. Batalkan lalu buat yang baru.
- Nomor permintaan berbentuk `RA-YYMMXXXX`: tahun, bulan, dan urutan empat digit yang mulai lagi tiap bulan (`RA-26120001`), tidak pernah dipakai ulang. Permintaan lama sudah diberi nomor baru.

### Email dan tautannya

- Email dikirim dari mailbox support bersama lewat Microsoft Graph, ditandatangani nama pengirimnya. Baris dikelompokkan per orang: satu kartu singkat per karyawan dengan satu baris untuk tiap perjalanan atau menginap (label `Plane`, `Train`, atau `Hotel` dengan kotak ikon berwarna yang sama seperti di daftar request (pesawat biru, kereta kuning tua, hotel ungu), rute, tanggal, dan untuk hotel jumlah malam), sehingga daftar peserta yang banyak tetap pendek dan enak dibaca di HP. Subjek permintaan `Support` adalah `Accommodation Ticket`, nomor ticket, deskripsi ticket, dan nomor permintaan; permintaan `Project` memakai `[Accommodation Request]`, nomor, dan deskripsi. Keputusan dan pesan membalas dengan `Re:`. Alamat `CC`, `BCC`, dan pembuat mendapat satu salinan tanpa tombol.
- Portal customer tidak menyalin email-email ini ke chat ticket yang dilihat customer.
- Permintaan `Support` yang ticket-nya punya percakapan email dikirim di dalamnya, sebagai satu email lagi dari ticket itu (misalnya ticket A): subject tetap milik ticket, email ticket sebelumnya tidak dikutip, dan ticket tetap punya satu thread email. Ini berlaku untuk permintaan, `Resend Email`, `Send via Email`, dan email keputusan. Ticket tanpa percakapan email (misalnya dibuat di aplikasi) dan permintaan `Project` dikirim sendiri.
- Tiap tautan berlaku 14 hari dan untuk satu keputusan bagi seluruh permintaan. Tautan berhenti setelah ada balasan, pembatalan, atau kedaluwarsa, dan bila kirim ulang ke alamat itu berhasil; kirim ulang yang gagal membiarkan tautan lama tetap berlaku. Alamat yang dikeluarkan dari `To` kehilangan tautannya saat itu juga. Pengingat menambah tautan baru dan yang lama tetap berlaku.
- Jika pengiriman gagal, permintaan tetap `Submitted` dengan `Failed` beserta alasannya. Gunakan `Resend Email`. Email keputusan yang gagal juga tampil `Failed` tetapi tidak membatalkan keputusan.

### Percakapan

- Siapa pun yang dapat membuka permintaan dapat membaca dan menulis pada status apa pun kecuali `Draft`. Pesan maksimal 2000 karakter.
- Membalas email accommodation lewat email menambahkan balasan ke percakapan atas nama pengirimnya dan memberi notifikasi yang lain. Balasan dikenali dari email yang dibalas, nomor `RA-` di subject, atau baris `Reference: RA-` (email lama memakai `ACC-`). Hanya orang di permintaan itu yang dihitung; yang lain dan balasan kosong diabaikan. Membalas email tidak menyetujui atau menolak. Balasan dibaca dari mailbox support dan dari relay email. Tautan keputusan yang ikut terkutip dibuang.
- Balasan rekan kerja atas email permintaan `Support` tetap `Staff only` di ticket: customer tidak melihatnya dan `CC`-nya tidak ditambahkan ke ticket.
- Pesan chat yang mental tidak membuat permintaan `Failed` bila sistem bisa mengenalinya sebagai pesan chat (terkirim di percakapan ticket).
- `Send via Email` memerlukan minimal satu alamat `To` yang valid, dan setiap alamat harus sudah ada di permintaan atau milik pengguna sistem. Dibatasi 30 pesan per menit, dan `Resend Email` 10 per menit. Pesan masuk ke chat hanya bila email diterima, dan alamatnya berlaku untuk pesan itu saja. `Internal Note` tidak mengirim apa pun. Pada permintaan `Support`, note itu disalin ke ticket sebagai internal note khusus staf, dan mengedit atau menghapusnya di sini ikut mengubah salinan itu. Perubahan yang dibuat di sisi ticket tidak ikut kembali.
- Hanya note yang dapat diedit atau dihapus, oleh penulisnya dalam 10 menit. Manager dapat menghapus note apa pun. Note yang dihapus meninggalkan baris abu-abu.
- Balasan mengutip pesan pada permintaan yang sama, tidak pernah note yang sudah dihapus.

### Pengaruh ke fitur lain

Permintaan `Support` menambahkan internal note ke ticket-nya saat diajukan, disetujui, ditolak, atau dibatalkan, berisi nomor permintaan, deskripsi, jumlah baris, status, dan siapa yang bertindak. Email permintaan juga muncul di chat yang sama: siapa yang menerima permintaan (juga saat `Resend Email`), email keputusan, dan tiap pesan `Send via Email`, dengan isi yang dikirim. Setiap email permintaan `Support` tampil di chat ticket sebagai gelembung email hijau dengan tanda `Email`, `Accommodation`, dan `Staff only`, lengkap dengan `To` dan `Cc`, serta email seperti yang terkirim, dengan gaya yang sama seperti di Accommodation (permintaan yang dikirim ke beberapa orang tetap satu gelembung). Warna hijau membedakannya dari email customer. Gelembung ada di kanan bila Anda yang mengirim dan di kiri bila orang lain. Bila dikirim di dalam percakapan email ticket, email ticket berikutnya melanjutkan dari situ. Langkah yang emailnya gagal meninggalkan internal note biasa. Alamat BCC dan tautan keputusan tidak dicatat. Customer tidak pernah melihat satu pun. Tidak ada perubahan pada timesheet, biaya, mandays, maupun laporan.

## Apa yang terjadi berikutnya

Setelah ditolak atau dibatalkan, buka permintaannya lalu pilih `Copy as New Request`, yang hanya terlihat oleh pembuatnya. Formulir terbuka dengan ticket atau project, baris, alamat, dan catatan yang sama. Tanggal yang sudah lewat dikosongkan dan lampiran tidak ikut disalin.

## Pertanyaan umum

**Saya tidak melihat `Accommodation` atau `Create Accommodation`.** Role Anda perlu menu atau fungsi itu.

**Tautannya tidak valid.** Kedaluwarsa atau diganti: gunakan `Resend Email`.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/AccommodationController.php, app/Http/Controllers/AccommodationDecisionController.php, app/Services/AccommodationService.php, app/Services/AccommodationMailer.php, app/Models/AccommodationRequest.php, resources/views/accommodation/index.blade.php, resources/views/accommodation/show.blade.php, resources/views/accommodation/decision.blade.php, public/js/accommodation.js, public/js/accommodation-show.js -->

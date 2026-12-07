---
key: accommodation
chapter: my-workspace
order: 118
title: Accommodation
summary: Ajukan pesawat, kereta, dan hotel untuk employee pada ticket support atau project. Email langsung terkirim dan penerima menyetujui atau menolak dari email.
requires: [accommodation]
updated: 2026-12-07
---
`Accommodation` adalah tempat permintaan akomodasi dibuat dan dikirim. Satu permintaan berisi daftar employee, tiap baris berupa pesawat, kereta, atau hotel, untuk ticket support atau project. Saat Anda mengajukan, EcoSystem langsung mengirim email beserta lampirannya. Email itu punya tombol `Approve` dan `Reject`, jadi penerima dapat memutuskan tanpa login, atau memutuskan di halaman permintaan.

## Siapa yang menggunakan

Siapa pun yang rolenya memegang menu `Accommodation` di Menu Access. Anda melihat permintaan yang Anda buat, yang memuat nama Anda di sebuah baris, dan yang diemailkan ke Anda.

- Dengan fungsi `Create Accommodation Request`, `Create` tampil dan Anda dapat menyimpan, mengedit, mengajukan, dan menghapus draft.
- Dengan fungsi `Manage All Accommodation Requests`, Anda melihat semua permintaan dan dapat membatalkan, mengirim ulang, serta menghapus note apa pun.

## Sebelum Anda mulai

- Ketahui siapa yang memutuskan dan ticket atau project-nya.

## Langkah demi langkah

### Membuat permintaan

1. Buka `Accommodation` di sidebar lalu pilih `Create`.
2. `Request Number`, `Request Date`, `Request By`, dan `Approved By` diisi sistem.
3. Pilih `Type`. Untuk `Support`, buka daftar `Ticket` (ticket terbuka Anda, terbaru di atas; ketik untuk mempersempit). Untuk `Project`, pilih `Project` (ketik untuk mencari).
4. Ketik `Description` singkat. Di `To`, serta `CC` atau `BCC` bila perlu, ketik alamat lalu tekan Enter: alamat menjadi chip. Seret chip untuk memindahkannya; klik x untuk menghapus.
5. Tambahkan `Notes` dan `Attachment` bila perlu.
6. Di `Employees` isi satu baris per employee dan jenisnya: `Employee` (ketik untuk mencari), `Start Date`, `Finish Date`, `Leave From`, `Destination`, `Accommodation Type` (`Plane`, `Train`, atau `Hotel`), dan `Notes`. `Add row` menyalin baris di atasnya. Orang di baris masuk `CC` dengan email kerjanya, kecuali Anda.
7. Pilih `Save as Draft` untuk menyimpan secara pribadi, atau `Submit and Send Email` untuk mengirim sekarang.

Permintaan tampil sebagai `Submitted` dan kolom `Email` menunjukkan `Sent`, atau `Failed` jika pengiriman gagal.

### Yang dilakukan penerima

Setiap alamat di `To` mendapat email dan tautannya sendiri. Salah satu tombol di email membuka halaman berisi rincian. Penerima mengonfirmasi `Approve` atau `Reject` (alasan wajib untuk menolak), lalu memilih `Send reply`. Hanya `Send reply` yang memutuskan.

### Menyetujui atau menolak di halaman

Jika email dikirim ke Anda, atau Anda memegang `Manage All Accommodation Requests`, buka permintaan yang masih `Submitted` lalu pilih `Approve`, atau `Reject` dengan alasan dan `Confirm Reject`. Tautan di email lalu berhenti berfungsi.

### Memantau permintaan

Klik baris untuk membuka halamannya (draft: `Edit`, `Submit and Send Email`, atau `Delete Draft`). Percakapan menampilkan email yang terkirim. Halaman menunjukkan `Waiting for a reply` beserta tanggal tautan berlaku, atau alasan pengiriman gagal. `Properties` menampilkan `Ticket Description` (untuk support) dan `Approved By`, `Rejected By`, atau `Cancelled By` beserta waktunya. Semua yang terlibat mendapat notifikasi saat diajukan, ada pesan, dan diputuskan, kecuali yang melakukannya. Persetujuan, penolakan, atau pembatalan juga mengirim email ke pembuat dan orang di baris, dengan salinan ke `To` dan `CC`.

### Membatalkan permintaan

Selama masih `Submitted`, pembuat atau pemegang `Manage All Accommodation Requests` dapat memilih `Cancel Request`, menulis alasan, lalu memilih `Confirm Cancel` (`Keep Request` untuk mundur). Permintaan tampil sebagai `Cancelled`, bukan `Rejected`, dengan `Cancelled By`.

### Mengirim ulang email

Selama permintaan `Submitted`, `Resend Email` tersedia. Perbaiki alamat di atas kotak pesan bila perlu, lalu pilih tombolnya. Jika tautan lama masih berlaku, Anda diminta konfirmasi.

### Berdiskusi tentang permintaan

Buka permintaan yang bukan draft. Halamannya punya chat, dengan baris abu-abu untuk kejadian. Di atas kotak pesan ada `To`, `CC`, dan `BCC` yang dapat Anda ubah kapan saja. Tulis di editor, lalu pilih `Send via Email` untuk mengirimnya lewat email ke alamat itu, atau `Internal Note` untuk menyimpannya di EcoSystem saja. Pilih `Reply` pada pesan untuk mengutipnya.

### Dari ticket

Di halaman ticket, `View Requests` pada panel `Accommodation` membuka tabel permintaan support ticket itu (pencarian dan tab status mulai empat; klik baris untuk membukanya). `New Request` di sana membuka form dengan ticket terpilih (ticket terbuka milik Anda, semua bila Anda memegang manage all).

### Membaca daftar

Cari menurut nomor, deskripsi, request for, requestor, atau employee, dan gunakan tab status. Baris support menampilkan deskripsi ticket di bawah nomor ticket. Setiap header kolom membuka panel untuk mengurutkan dan menyaring: ketik kata, centang nilai, atau pilih `From` dan `To` di `Date`. Header berwarna berarti sedang dipakai, dan `Clear filters` mereset semuanya.

## Aturan yang perlu diketahui

### Siapa boleh melakukan apa

- Membuka halaman perlu menu `Accommodation`. Membuat, mengedit, dan mengajukan draft perlu `Create Accommodation Request`. Melihat permintaan semua orang, membatalkan, mengirim ulang, dan menghapus note apa pun perlu `Manage All Accommodation Requests`.
- Draft milik pembuatnya. Orang lain tidak dapat melihat, mengedit, mengajukan, atau menghapusnya. Permintaan yang sudah diajukan dilihat oleh pembuatnya, orang di barisnya, orang di `To`, `CC`, atau `BCC` (dicocokkan dengan email login atau email kerja), dan manager.
- Menyetujui atau menolak untuk orang di `To` dan manager, tidak pernah pembuatnya, bahkan bila ia manager. Tautan email memutuskan atas nama alamat tujuannya, jadi jangan diteruskan.

### Syarat sebuah permintaan

- Wajib: `Type`, `Description`, `To`, `Ticket` (support) atau `Project` (project), dan 1 sampai 30 baris. Draft memerlukan hal yang sama.
- Ticket harus ada dan tidak `Closed` atau `Cancelled`. Daftar `Ticket` menawarkan ticket terbuka yang ditugaskan ke Anda, atau semua ticket terbuka bagi administrator. Mengetik hanyalah pencarian. Project harus ada dan belum ditutup.
- Setiap baris memerlukan `Employee` aktif, `Destination`, dan `Accommodation Type`. `Start Date` tidak boleh di masa lalu. `Leave From` wajib untuk `Plane` dan `Train`, dan tidak dipakai untuk `Hotel`.
- Untuk `Plane` dan `Train`, `Finish Date` boleh sama dengan `Start Date` tetapi tidak lebih awal. Untuk `Hotel` harus lebih akhir, sehingga menginap minimal satu malam.
- Hanya malam hotel yang diperiksa: satu employee tidak boleh punya malam hotel yang bertumpuk dalam satu permintaan atau dengan permintaan lain yang `Submitted` atau `Approved`. Check out di hari menginap lain dimulai tidak masalah. Draft serta permintaan yang ditolak atau dibatalkan tidak pernah menghalangi.
- `To` memerlukan 1 sampai 10 alamat valid. `CC` dan `BCC` masing-masing maksimal 10, dan orang di baris masuk `CC` selama masih muat. Satu alamat hanya berada di satu baris.
- `Description` serta tiap `Destination` atau `Leave From` maksimal 200 karakter, `Notes` 2000, dan catatan baris 500.
- Lampiran: maksimal 5 file, tiap file sampai 2 MB dan total 2,5 MB.

### Status

- Permintaan dimulai sebagai `Draft`, atau `Submitted` bila langsung diajukan. Pengajuan memeriksa semuanya lagi dan mengirim email.
- Penerima atau manager memindahkan `Submitted` ke `Approved` atau `Rejected`. Balasan pertama bersifat final, walau beberapa orang menerima email. Penolakan perlu alasan maksimal 1000 karakter.
- Permintaan yang sudah diajukan tidak dapat diedit atau dihapus. Batalkan lalu buat yang baru. Permintaan yang ditolak atau dibatalkan melepaskan malam hotelnya.
- Nomor permintaan berbentuk `YYXXXXX`: tahun dan urutan lima digit yang mulai lagi tiap tahun, tidak pernah dipakai ulang. Contohnya `2600001`.

### Email dan tautannya

- Email dikirim dari mailbox support bersama lewat Microsoft Graph, ditandatangani nama pengirimnya. Subjeknya `[Accommodation Request]`, nomor, dan deskripsi; keputusan dan pesan membalas dengan `Re:`. Alamat `CC` dan `BCC` mendapat satu salinan tanpa tombol, jadi dapat membaca tetapi tidak dapat membalas.
- Tiap tautan berlaku 14 hari dan untuk satu keputusan bagi seluruh permintaan. Tautan berhenti setelah ada balasan, pembatalan, pengiriman ulang, atau kedaluwarsa.
- Jika pengiriman gagal, permintaan tetap `Submitted` dengan `Failed` beserta alasannya. Gunakan `Resend Email`.

### Percakapan

- Siapa pun yang dapat membuka permintaan dapat membaca dan menulis pada status apa pun kecuali `Draft`. Pesan maksimal 2000 karakter, tanpa gambar.
- `Send via Email` memerlukan minimal satu alamat `To` yang valid. Pesan masuk ke chat hanya bila email diterima, dan alamatnya berlaku untuk pesan itu saja. `Internal Note` tidak mengirim apa pun.
- Hanya note yang dapat diedit atau dihapus, oleh penulisnya dalam 10 menit. Manager dapat menghapus note apa pun kapan saja. Note yang dihapus meninggalkan baris abu-abu tanpa teksnya.
- Balasan mengutip pesan pada permintaan yang sama, tidak pernah note yang sudah dihapus.

### Pengaruh ke fitur lain

Tidak ada. Fitur ini tidak mengubah timesheet, ticket, biaya project, mandays, maupun laporan.

## Apa yang terjadi berikutnya

Buat permintaan baru setelah ditolak atau dibatalkan.

## Pertanyaan umum

**Saya tidak melihat `Accommodation` atau `Create`.** Role Anda perlu menu atau fungsi itu.

**Tautannya tidak valid.** Kedaluwarsa atau diganti: gunakan `Resend Email`.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/AccommodationController.php, app/Http/Controllers/AccommodationDecisionController.php, app/Services/AccommodationService.php, app/Services/AccommodationMailer.php, app/Models/AccommodationRequest.php, resources/views/accommodation/index.blade.php, resources/views/accommodation/show.blade.php, resources/views/accommodation/decision.blade.php, public/js/accommodation.js, public/js/accommodation-show.js -->

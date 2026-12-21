---
key: ticket-validation
chapter: work-service
order: 11
title: Ticket Validation
summary: Tinjau permintaan customer yang baru, periksa analisis AI, klasifikasikan, lalu setujui menjadi tiket atau tolak dengan alasan.
requires: [tickets.staging]
updated: 2026-12-21
---
Ticket Validation adalah pintu depan permintaan customer. Permintaan yang masuk lewat email atau portal customer menunggu di sini sampai seseorang memutuskan apakah ia menjadi tiket sungguhan.

## Siapa yang menggunakan

Administrator dan role yang meninjau permintaan masuk, seperti Helpdesk, Delivery Support Head, Delivery RPMO Head dan Delivery Support Manager. Anda hanya melihat halaman ini bila role Anda punya menu `Ticket Validation`. Angka di samping menu menunjukkan berapa permintaan yang menunggu.

## Sebelum Anda mulai

- Sebuah permintaan dapat memuat informasi kredensial customer. Pakai hanya untuk pekerjaan dan jangan pernah menyalinnya ke chat, catatan, email, atau dokumen lain.
- Menyetujui membuat tiket dan memberi tahu orang-orang. Menolak memberi tahu customer. Baca permintaannya sebelum memutuskan.
- Analisis AI membantu klasifikasi, tetapi tidak wajib. Bila gagal, Anda tetap dapat menyetujui atau menolak permintaan.

## Langkah demi langkah

### Cari permintaan

![Daftar Ticket Validation dengan kartu status dan satu permintaan pending](images/guide/ticket-validation-list.png)

*Tangkapan layar dengan data contoh.*

1. Buka `Ticket Validation`. Kartu menampilkan `Pending`, `Approved` dan `Rejected`.
2. Daftar menampilkan pengirim, subjek, `Priority`, `Channel`, `Status` dan `Submit Date`. Pakai filter status (`Pending Validation`, `All Status`, `Approved`, `Rejected`) dan `Refresh` untuk memperbarui daftar.
3. Pilih sebuah permintaan untuk membuka `Incoming Ticket Details`.

Link langsung ke sebuah permintaan, misalnya yang ada di pesan WhatsApp helpdesk, membuka halaman ini dengan permintaan tersebut sudah terbuka. Bila Anda belum masuk, Anda masuk dulu lalu diarahkan ke sana. Bila permintaannya sudah disetujui atau ditolak, link menampilkan detailnya.

### Baca dan periksa analisis AI

![Jendela Incoming Ticket Details dengan kolom klasifikasi serta tombol Approve dan Reject](images/guide/ticket-validation.png)

*Tangkapan layar dengan data contoh.*

1. Di bagian atas Anda melihat `From`, `Date`, `Subject`, `Description` dan `Attachments` bila ada.
2. `AI Ticket Analyzer` berjalan saat Anda membuka permintaan yang belum dianalisis, dan menyiapkan satu analisis per permintaan. Kolom klasifikasi yang masih kosong diisi dari hasilnya. Analisis menyarankan modul dan siapa yang dapat mengambilnya: `Module Lead` atau konsultan bersertifikat untuk modul itu, serta `Lead` berdasarkan konsultan sebelumnya milik customer tersebut. Langkah untuk respons pertama juga disertakan. Anggap itu saran.
3. Pakai `Ask a question` di bawah analisis untuk bertanya lebih lanjut, misalnya apa langkah pertamanya.
4. Bila analisis gagal, pilih `Re-analyze`. Anda juga dapat mengisi klasifikasi sendiri lalu memilih `Approve` tanpa analisis.
5. Bila jendela menulis bahwa analisis disembunyikan dari Anda, analisis itu merujuk pada catatan kredensial tersimpan milik customer. Anda butuh akses lihat `Customer Credential` untuk melihatnya. Tanyakan kepada administrator.

### Klasifikasikan dan setujui

1. Di `Ticket Classification` pilih `Type` dan `Priority`. `Scale` opsional.
2. Pilih `Delivery Support` tempat tiket itu berada. Wajib bila customer punya item delivery support, dan harus milik customer itu.
3. Bila customer punya end customer (misalnya grup yang semua permintaannya datang dari satu alamat service desk), kolom `For customer` muncul. Pilih end customer yang sebenarnya dituju permintaan itu. Bila permintaan untuk perusahaan induk sendiri, pilih end customer yang mewakili induk, biasanya bernama sama.
4. Di `Additional Info` periksa `Name`, `No HP`, `Module(s)` dan `Client`, dan perbaiki bila perlu.
5. Pilih `Approve`. Permintaan menjadi tiket, customer dan tim diberi tahu, dan chat riset AI bersama untuk tiket itu disiapkan dari hasil analisis bila ada.

### Tolak permintaan

1. Pilih `Reject`.
2. Tulis `Reason for Rejection` (paling banyak 1000 karakter). Tulis dengan jelas, karena customer diberi tahu.
3. Konfirmasi. Permintaan pindah ke daftar yang ditolak.

### Lihat permintaan yang ditolak

![Daftar Rejected Tickets dengan alasan penolakan](images/guide/ticket-validation-rejected.png)

*Tangkapan layar dengan data contoh.*

Pilih `View Rejected` (lencana menunjukkan jumlahnya). Anda dapat mencari menurut customer atau deskripsi, membaca `Rejection Reason`, dan membuka `Detail`. Pakai `Back to Ticket Validation` untuk kembali.

## Aturan yang perlu diketahui

- Menyetujui memerlukan fungsi `Action Validate` dan menolak memerlukan fungsi `Action Reject` di `Menu Access`. Memiliki halamannya saja tidak cukup: tanpa fungsi itu permintaan ditolak, meskipun dikirim langsung.
- `Type` dan `Priority` wajib untuk menyetujui. Tipenya `Incident`, `Change Request`, `Service Request`, `EWA`, `RISE`, dan `Consult`. Prioritasnya `Very High`, `High`, `Medium`, dan `Low`. `Scale` opsional (`Simple`, `Medium`, atau `Complex`).
- `Approve` hanya ditolak selama analisis AI sedang berjalan, paling lama 15 menit. Analisis yang gagal tidak menahannya, dan `Reject` tidak pernah menunggu analisis.
- Tanpa analisis, chat riset AI bersama dibuat dari detail tiket saat seseorang pertama kali memakai `Ask AI (Research)`.
- `Delivery Support` wajib bila customer punya delivery support, dan harus milik customer yang sama.
- `For customer` wajib bila customer punya end customer, dan harus salah satu end customer milik customer itu sendiri. Tidak ada pilihan untuk mengosongkannya. Customer tanpa end customer tidak menampilkan kolom ini.
- Ticket baru dimulai sebagai `Open` dan mendapat nomor ticket berikutnya: tahun dan bulan (misalnya `2611`) diikuti nomor urut empat digit.
- Jam SLA untuk request `Incident`, `Change Request`, atau `Consult` dimulai saat customer mengirimnya, bukan saat Anda menyetujui. Waktu menunggu di `Ticket Validation` karena itu ikut dihitung terhadap target respons, jadi proses request yang menunggu dengan cepat.
- Menolak memerlukan alasan tertulis maksimal 1000 karakter. Customer melihat notifikasi di portal yang memuat awal alasan, dan penolakan disinkronkan ke portal customer.
- Menyetujui juga memberi tahu customer, tim, dan chat Teams ticket.
- Setelah request disetujui atau ditolak, request tidak dapat diproses lagi, dan analisis AI serta `Ask a question` ditutup. Satu pertanyaan maksimal 2000 karakter.
- Isi email customer dibersihkan sebelum menjadi pesan di ticket. Script, formulir, frame tertanam, dan tautan yang menjalankan kode dihapus. Font, warna, tabel, dan gambar tetap ada, dan tautan dibuka di tab baru. Pesan yang tersimpan sebelum aturan ini dibersihkan lagi setiap kali ditampilkan. Gambar yang tidak dapat diambil menampilkan `Image unavailable`.
- Bila analisis AI menyebut catatan kredensial customer yang tersimpan, hanya role dengan akses lihat `Customer Credential` yang dapat membacanya. Yang lain mengklasifikasikan request secara manual. Kredensial tersimpan itu sendiri hanya diberikan kepada role yang memegang `View Customer Credential` (halaman ticket) atau `View Credential` (halaman customer) di `Menu Access`; selain itu ditolak.
- Sebagian customer hanya bisa mengirim email ke alamat di perusahaannya sendiri, sehingga permintaannya masuk ke mailbox di perusahaan customer, bukan ke support@. Email itu diteruskan ke `Ticket Validation` secara otomatis dan tampil seperti request `Email` lainnya, lengkap dengan lampiran (maksimal 25 MB per berkas) dan gambar di dalam email. Customer tidak menerima email konfirmasi otomatis untuk request ini.
- Penerusan dari mailbox customer masih dalam tahap uji, sehingga email ini belum diperiksa duplikatnya. Setiap email yang diteruskan menjadi request sendiri: email yang sama yang dikirim dua kali muncul dua kali, dan balasan untuk email yang sudah menjadi tiket muncul sebagai request baru, bukan masuk ke tiket itu. Bandingkan `Subject` dan `Date` dengan request dan tiket yang sudah ada, lalu tolak salinan yang berlebih dengan alasan seperti "Duplikat dari tiket 26120001".

## Apa yang terjadi selanjutnya

Permintaan yang disetujui muncul di `Ticket` bersama lead dan timnya, dan customer diberi tahu. Permintaan yang ditolak tetap ada di daftar tolak beserta alasan Anda, dan customer menerima pemberitahuan yang memuat alasan itu.

## Pertanyaan umum

**`Approve` menulis analisis AI masih berjalan.** Tunggu sampai selesai atau gagal, lalu coba lagi. Bila macet, `Approve` dapat dipakai setelah 15 menit.

**Saya tidak dapat memilih Delivery Support.** Customer tidak punya yang terdaftar sehingga kolomnya opsional, atau Anda memilih yang milik customer lain.

**`Approve` menulis End Customer wajib diisi.** Customer ini punya end customer. Pilih salah satu di `For customer`. Bila kolomnya masih memuat, tunggu sebentar lalu coba lagi.

**Daftar kosong tetapi angka di menu tidak.** Pilih `Refresh` dan periksa filter statusnya.

**Saya tidak sengaja menolak sebuah permintaan.** Permintaan yang sudah punya keputusan tidak dapat diproses lagi. Minta customer mengirimnya lagi, atau buat tiketnya dari halaman `Ticket` bila role Anda mengizinkan.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/StagingTicketController.php, app/Http/Controllers/InboundEmailController.php, app/Support/InboundEmailAttachments.php, app/Services/StagingTicketService.php, resources/views/staging/index.blade.php, resources/views/staging/rejected.blade.php -->

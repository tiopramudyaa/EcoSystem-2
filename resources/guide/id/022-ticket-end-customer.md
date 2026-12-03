---
key: ticket-end-customer
chapter: work-service
order: 22
title: Edit End Customer
summary: Catat end customer yang sebenarnya dituju tiket bila customer berupa grup, saat membuat tiket, di halaman tiket, atau untuk banyak tiket sekaligus.
requires: [ticket.edit-end-customer, ui.ticket.btn-create]
updated: 2026-12-03
---
Sebagian customer berupa grup: satu customer induk dengan beberapa end customer di bawahnya. Permintaan mereka sering datang dari satu alamat service desk, sehingga tiket tercatat atas nama induk. `End Customer` menunjukkan perusahaan mana di dalam grup yang sebenarnya dituju tiket itu. Nilai ini menentukan credential customer yang dilihat tim dan cara tiket dihitung per perusahaan di export dan laporan.

## Siapa yang menggunakan

- Orang yang membuat tiket lewat `Create Ticket` memilih end customer saat membuatnya.
- Orang yang punya fungsi `Edit End Customer` mengisi atau mengubahnya pada tiket yang sudah ada. Secara bawaan mereka adalah EC Administrator, Delivery Support Head, Helpdesk, dan Delivery RPMO Head. Administrator dapat mengubahnya di `Menu Access`.

## Sebelum Anda mulai

- End customer sebuah grup diatur di `Business Partner`, dengan menjadikan grup itu sebagai induk setiap end customer. Bila sebuah perusahaan tidak ada di daftar, minta bantuan orang yang mengelola data customer.
- Bila pekerjaan untuk perusahaan induk sendiri, pilih end customer yang mewakili induk. Biasanya namanya sama dengan induk.

## Langkah demi langkah

### Saat membuat tiket

1. Di `Ticket`, pilih `Create Ticket` lalu pilih `Customer`.
2. Bila customer itu punya end customer, kolom `End Customer` muncul. Pilih perusahaan yang dituju tiket.
3. Lengkapi isian lainnya lalu pilih `Create Ticket`.

### Di halaman tiket

1. Buka tiketnya. Di bagian `Properties`, cari `For End Customer`.
2. Bila belum diisi, kolomnya disorot dan bertuliskan belum diisi. Buka daftarnya lalu pilih end customer.
3. Pilihan langsung tersimpan. Anda tidak perlu menekan `Save All`.

### Untuk banyak tiket sekaligus

1. Di `Ticket`, pilih `Set End Customer`.
2. Di `Customer`, pilih grupnya. Daftar menampilkan berapa tiketnya yang belum punya end customer.
3. `Show` menampilkan tiket `Without end customer`, atau `All tickets of this customer` bila Anda ingin membetulkan tiket yang sudah terisi. Pakai `Search` untuk nomor tiket atau kata dari deskripsi. Pilih nomor tiket untuk membukanya di tab baru.
4. Centang tiket yang milik perusahaan yang sama. Kotak di judul kolom mencentang semua tiket di halaman itu. Centang Anda tetap tersimpan saat berpindah halaman.
5. Di `End Customer for selected tickets`, pilih perusahaannya lalu pilih `Apply to ... selected`.
6. Pesan menunjukkan berapa tiket yang diubah dan berapa yang dilewati. Ulangi untuk perusahaan berikutnya.

## Aturan yang perlu diketahui

- `End Customer` wajib untuk setiap customer yang punya end customer: saat approve di `Ticket Validation`, saat membuat tiket, dan saat mengubah. Nilainya harus salah satu end customer milik customer itu sendiri.
- Customer tanpa end customer tidak pernah punya `End Customer`, dan kolomnya tidak muncul.
- Setelah diisi, end customer dapat diganti ke end customer lain di grup yang sama, tetapi tidak dapat dikosongkan.
- End customer dapat diubah di status apa pun, termasuk `Closed` dan `Cancelled`, sehingga tiket lama dapat dibetulkan untuk laporan.
- Mengubahnya di halaman tiket atau lewat `Set End Customer` memerlukan fungsi `Edit End Customer`. Tanpa fungsi itu Anda hanya melihat nilainya. Membuat tiket memerlukan `Create Ticket`.
- `Set End Customer` mengubah paling banyak 200 tiket sekali jalan. Tiket yang customer-nya bukan induk dari end customer terpilih dilewati. Tiket yang disembunyikan tidak ditampilkan.
- Setiap perubahan tercatat di riwayat tiket, lengkap dengan siapa yang mengubah dan kapan.
- Bila saat membuat tiket Anda langsung memilih sebuah end customer sebagai `Customer`, tiket tercatat atas nama perusahaan itu dan tidak punya `End Customer`.

## Apa yang terjadi selanjutnya

Daftar tiket menampilkan end customer di bawah nama customer. `Customer Credential` pada tiket memakai credential milik end customer bila sudah diisi, dan export tiket memuat kolom `End Customer`.

## Pertanyaan umum

**Kolom `End Customer` tidak muncul.** Customer itu tidak punya end customer di `Business Partner`, atau Anda tidak punya fungsi `Edit End Customer`. Tanpa fungsi itu Anda hanya melihat nilainya.

**Perusahaan yang saya perlukan tidak ada di daftar.** Perusahaan itu belum terdaftar sebagai end customer grup ini. Minta orang yang mengelola data customer untuk menambahkannya.

**Sebuah tiket dilewati di `Set End Customer`.** Customer tiket itu bukan grup yang Anda pilih, misalnya karena tercatat atas nama customer lain. Periksa tiketnya dan betulkan di sana.

**Bisakah saya menghapus end customer yang salah isi?** Tidak bisa dikosongkan, tetapi dapat diganti ke end customer yang benar.

<!-- sources: app/Services/EndCustomerService.php, app/Http/Controllers/TicketEndCustomerController.php, app/Http/Controllers/TicketController.php, app/Http/Controllers/StagingTicketController.php, resources/views/ticket/index.blade.php, resources/views/ticket/show.blade.php, database/migrations/2026_12_03_000001_add_ticket_edit_end_customer_permission.php -->

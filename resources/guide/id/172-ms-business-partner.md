---
key: ms-business-partner
chapter: master
order: 20
title: Business Partner
summary: Temukan customer dan vendor, export ke Excel, buat business partner, kelompokkan customer, dan pahami parent serta end customer.
requires: [master.customer, master.customer.create, master.customer.action]
updated: 2026-12-11
---
`Master` › `Business Partner` adalah daftar perusahaan yang bekerja sama dengan EcoSystem: customer (klien project, support, dan ticket) dan vendor (dapat dipilih sebagai vendor sebuah delivery support).

## Siapa yang menggunakan

Sales, HR dan administrator, staf project dan support, serta role mana pun yang diberi menu `Master` › `Business Partner` di Menu Access. `Create Business Partner` dan menu baris hanya muncul untuk role yang diberi `Create Business Partner` dan `Actions (Edit/Delete)`. `Export Excel` hanya muncul untuk role yang diberi `Export Business Partner`.

## Sebelum Anda mulai

- Periksa bahwa perusahaan belum ada di daftar, juga di bawah parent customer-nya.
- Ketahui kode customer (huruf dan angka), nama perusahaan, dan bila perlu domain email.

## Langkah demi langkah

![Daftar Business Partner dengan email, nama perusahaan, tipe, grup, kategori, industri, dan status](images/guide/mst-partner-list.png)

*Tangkapan layar dengan data contoh.*

### Cari business partner

1. Buka `Master` › `Business Partner`. Baris judul menyebut jumlah yang tampil.
2. Pakai ikon corong di judul kolom (email, nama perusahaan, tipe, customer group, customer category, industry sector, status) untuk menyaring.
3. Perusahaan yang punya parent menampilkan nama parent di bawah namanya, misalnya `Customer A Plant Surabaya` di bawah `Customer A`.
4. Klik sebuah baris untuk membuka datanya (lihat topik berikutnya).

### Export ke Excel

1. Saring daftar lebih dulu bila hanya perlu sebagian. Berkas mengikuti filter di daftar dan berisi semua yang cocok, bukan hanya halaman yang tampil.
2. Pilih `Export Excel`.
3. Centang `Fields` yang diinginkan. Kolom dikelompokkan per sheet: `Business Partner`, `Address`, `Contact`, `Identification`, dan `Bank Account`. `Toggle sheet` mencentang atau mengosongkan satu sheet penuh, dan `Search fields` mencari kolom atau sheet.
4. Untuk memakai pilihan yang sama lagi, isi nama di `Save these fields as a template`, pilih `Personal` atau `Global`, lalu pilih `Save`.
5. Pilih `Export`.

Sebuah sheet dibuat hanya bila minimal satu kolomnya dicentang. Sheet selain `Business Partner` berisi satu baris per alamat, contact, identitas, atau rekening, dan selalu diawali `Customer Code` dan `Company Name`.

### Buat business partner

![Jendela Create Business Partner dengan data umum, alamat standar, dan data organisasi](images/guide/mst-partner-create.png)

*Tangkapan layar dengan data contoh.*

1. Pilih `Create Business Partner`.
2. Di `General Data` pilih `Type`: `Customer` atau `Vendor`. Isi `Customer Code` (wajib, hanya huruf dan angka), `Company Name` (wajib), dan bila perlu email perusahaan, title (PT, CV, UD), dan `Email Domain`.
3. `Email Domain` mengarahkan email masuk: email yang pengirimnya berakhiran domain ini masuk ke daftar `Ticket Validation` customer tersebut.
4. Di `Standard Address` isi jalan, gedung, kode pos, serta rantai negara dan wilayah.
5. Di `Organizational Data` pilih `Parent Customer` (kosongkan untuk customer tingkat atas), `Customer Group`, kategori, dan tipe credit limit. Detail lain dapat ditambahkan nanti di datanya.
6. Simpan. Akses login tidak diatur di sini: diberikan per contact person nanti.

### Parent customer, end customer, dan grup

- Parent customer dapat memiliki end customer (misalnya pabrik-pabrik satu perusahaan). Ticket dan kredensial end customer ditangani di bawah end customer itu.
- `View Grouping` membuka `Customer Grouping`: bagian pertama mendaftar parent customer beserta end customer-nya, bagian kedua mendaftar `Customer Groups` yang datar.
- Di `Customer Groups` pilih `New group` untuk membuat, `Add member` untuk memasukkan customer, dan `Edit` atau `Delete` untuk mengubahnya. Anggota grup tetap customer yang mandiri, dengan login, kontak, dan ticket sendiri, dan hanya ditampilkan bersama.

![Customer Grouping dengan parent dan end customer serta customer group](images/guide/mst-partner-grouping.png)

*Tangkapan layar dengan data contoh.*

### Hapus business partner

Pilih `Delete` di menu baris lalu konfirmasi. Tindakan ini tidak dapat dibatalkan.

## Aturan yang perlu diketahui

- `Export Excel` memerlukan izin `Export Business Partner`. Awalnya hanya EC Administrator yang memilikinya; administrator memberikannya ke role lain di Menu Access.
- Export mengikuti izin lihat tiap tab pada data. Tanpa izin itu, kolom `Address`, `Contact`, `Identification`, atau `Bank Account` tidak ditawarkan. `Basic Data` mengatur kolom perusahaan tambahan seperti account executive, dan `Address` juga mengatur kolom alamat `Primary` di sheet pertama.
- Kredensial dan password tidak pernah diexport.
- Template `Global` dapat dipakai semua orang, tetapi tidak pernah memberi akses ke kolom atau daftar yang tidak boleh dilihat orang tersebut.
- `Type`, `Customer Code`, dan `Company Name` wajib. Kode hanya menerima huruf dan angka, maksimal 50 karakter, dan belum boleh dipakai (petunjuk di layar menyebut 4 karakter, tetapi kode yang lebih panjang diterima).
- Email perusahaan boleh kosong; bila diisi harus alamat yang sah dan belum dipakai business partner lain.
- Di jendela pembuatan, alamat disimpan hanya bila `Street`, `City`, dan `Country` terisi semua, dan contact person hanya bila nama dan telepon terisi.
- Nama customer group harus unik. Hanya business partner bertipe `Customer` yang dapat dimasukkan ke grup, dan satu customer paling banyak berada di satu grup.

## Apa yang terjadi selanjutnya

Customer ditawarkan di project, support, ticket, dan laporan. Email dari domainnya diarahkan ke daftar staging-nya.

## Pertanyaan umum

**Saya tidak sengaja membuat duplikat.** Periksa parent customer dulu: perusahaan bernama sama di bawah sebuah parent bisa jadi end customer tersendiri dengan sengaja.

**Tidak ada tombol `Create Business Partner` atau `Export Excel`.** Role Anda tidak memilikinya. Minta administrator.

<!-- sources: routes/web.php, app/Http/Controllers/CustomerController.php, app/Http/Controllers/CustomerGroupController.php, app/Exports/BusinessPartnerExport.php, resources/views/partials/export-picker.blade.php, resources/views/master/customer/index.blade.php, resources/views/master/customer/grouping.blade.php -->

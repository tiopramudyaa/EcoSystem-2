---
key: ticket-list-columns
chapter: work-service
order: 22
title: Ticket list columns
summary: Pilih kolom yang tampil di daftar Support Tickets dan simpan kombinasi favorit sebagai template. Semuanya tersimpan hanya untuk akun Anda.
requires: [tickets.inbox]
updated: 2026-12-03
---
Daftar `Support Tickets` punya banyak kolom, dari `Description` sampai waktu SLA. Dengan `Columns` Anda menentukan kolom mana yang terlihat, dan Anda bisa menyimpan satu kombinasi sebagai template supaya bisa kembali ke kombinasi itu dalam satu langkah. Pilihan Anda diingat setiap kali membuka daftar, di komputer mana pun tempat Anda masuk.

## Siapa yang menggunakan

Semua orang yang bisa membuka `Support Tickets`. Setiap orang mengatur tampilan dan templatenya sendiri, dan itu tidak mengubah apa yang dilihat rekan.

## Sebelum Anda mulai

- Buka `Support Tickets`. Tombol `Columns` ada di samping `Export` di atas tabel.
- Tentukan kolom yang Anda perlukan sehari-hari, misalnya hanya `Description`, `Customer`, `Status`, dan kolom status SLA.

## Langkah demi langkah

### Pilih kolom Anda

1. Pilih `Columns`. Jendela berjudul `Columns: Support Tickets` terbuka dan menampilkan semua kolom dengan kotak centang.
2. Hapus centang pada kolom yang tidak Anda inginkan. Ketik di `Search columns` untuk mencari satu kolom di daftar panjang.
3. `Select all` mencentang semua kolom. `Unselect all` menghapus centang semua kolom kecuali dua kolom yang selalu tampil.
4. Bagian bawah jendela menunjukkan berapa kolom yang disembunyikan, atau menulis `Standard view (all columns)`.
5. Pilih `Apply`. Tabel berubah seketika, tanpa memuat ulang halaman.

### Simpan kolom Anda sebagai template

1. Di jendela `Columns`, centang kolom yang ingin Anda lihat.
2. Ketik nama di bawah `Save these columns as a template` lalu pilih `Save`. Nama itu muncul di daftar `Template`.
3. Menyimpan template tidak mengubah daftar. Pilih `Apply` bila Anda juga ingin memakainya sekarang.

### Pakai template

1. Pilih `Columns`.
2. Pilih template di `Template`. Kolomnya langsung tercentang.
3. Pilih `Apply`.

Untuk mengubah template, pilih template itu, ubah centangnya, lalu pilih `Save` lagi dengan nama yang sama. Untuk menghapusnya, pilih template itu lalu `Delete`.

### Kembali ke tampilan standar

Buka `Columns`, pilih `Standard view (all columns)` di `Template`, lalu `Apply`. Setelah itu tidak ada lagi yang tersimpan untuk Anda, jadi semua kolom terlihat kembali, termasuk kolom yang kelak ditambahkan ke daftar.

## Aturan yang perlu diketahui

- Pengaturan dan template ini milik akun Anda. Orang lain tidak melihatnya dan semuanya ikut Anda ke komputer dan browser lain. Tidak ada template bersama.
- `Last Update` dan `Tiket` selalu tampil. Keduanya tetap di kiri tabel dan tidak bisa disembunyikan.
- `SLA Report` dan `Actions` hanya ada untuk orang yang rolenya memilikinya. Jika keduanya tidak muncul di jendela, role Anda tidak memilikinya.
- Kolom yang ditambahkan ke daftar setelah Anda menyimpan pilihan muncul otomatis. Yang diingat hanya kolom yang Anda sembunyikan.
- Template butuh nama sampai 80 karakter dan harus menyembunyikan minimal satu kolom. Untuk semua kolom, pakai `Standard view (all columns)`.
- Nama template unik di antara template Anda sendiri untuk daftar ini. Menyimpan dengan nama yang sudah Anda pakai mengganti template itu.
- Menghapus template meminta konfirmasi. Yang terhapus hanya template-nya, dan daftar tetap tampil seperti sekarang.
- Saat membuka `Columns`, template yang cocok dengan tampilan Anda saat ini sudah terpilih. Jika tampilan Anda tidak cocok dengan template mana pun, daftar menampilkan `Current view (not saved as a template)`.
- Jika sebuah kolom kelak dihapus dari daftar, kolom itu hilang begitu saja dari template Anda.
- Menyembunyikan kolom tidak menghapus filter yang sudah Anda pasang pada kolom itu. Filter tetap berlaku dan daftar bisa terlihat lebih pendek dari dugaan. Bersihkan dulu filter itu bila Anda tidak menginginkannya.
- Menyembunyikan kolom hanya mengubah tampilan di layar. File dari `Export` tidak berubah, karena field export Anda pilih sendiri di jendela export.
- Menyembunyikan kolom tidak mengubah ticket mana yang boleh Anda lihat.
- `Cancel`, tombol tutup, atau `Esc` menutup jendela tanpa menerapkan apa pun.

## Apa yang terjadi selanjutnya

Tabel hanya menampilkan kolom pilihan Anda dan tetap memakai urutan, filter, dan halaman yang sama. Saat Anda membuka `Support Tickets` lagi, tampilannya sudah siap, dan template Anda menunggu di `Template`.

## Pertanyaan umum

**Kolom yang saya cari tidak ada di jendela.** `SLA Report` dan `Actions` bergantung pada role Anda. Semua kolom lain selalu tercantum.

**Saya menyembunyikan kolom dan daftar jadi lebih pendek.** Kemungkinan filter pada kolom itu masih aktif. Buka filternya lalu bersihkan, atau pilih `Clear Filters`.

**Bisakah rekan memakai template saya?** Tidak. Template bersifat personal. Rekan bisa membuat sendiri.

**Mengapa saya tidak bisa menyimpan template dengan semua kolom tercentang?** Itu adalah tampilan standar. Pilih `Standard view (all columns)` di `Template`.

**Bisakah saya mengubah urutan kolom?** Belum. Anda hanya bisa memilih kolom yang ditampilkan.

**Apakah ini mengubah export saya?** Tidak. Pilih field export di jendela yang terbuka dari `Export`.

<!-- sources: routes/web.php, app/Http/Controllers/ListColumnController.php, app/Support/ListColumns.php, resources/views/ticket/index.blade.php, resources/views/partials/column-picker.blade.php -->

---
key: my-profile-account
chapter: my-workspace
order: 15
title: My Profile
summary: Baca data karyawan Anda sendiri, pahami tab dan tanda View Only, serta tahu kepada siapa meminta koreksi.
requires: [my-profile]
updated: 2026-12-18
---
`My Profile` menampilkan catatan karyawan Anda sendiri. Anda hanya melihat data milik Anda, bukan milik orang lain.

## Siapa yang menggunakan

Setiap Employee yang memiliki menu `My Profile`.

## Sebelum Anda mulai

- Buka dari menu di bawah nama Anda di pojok kanan atas.
- Sebagian data hanya dapat diubah oleh HR atau administrator. Bagian yang bertanda `View Only` memang untuk dibaca, bukan diedit.

## Langkah demi langkah

### Membaca profil

![My Profile dengan kartu header dan tab Basic Data, Address, Identification, Family, Education, Qualification, Contract, dan Bank Account](images/guide/my-profile.png)

*Tangkapan layar dengan data contoh.*

1. Buka `My Profile`.
2. Baca kartu header. Isinya nama, posisi, badge `Active` dan jenis karyawan Anda, serta `Employee ID (ECI)`, `Email (Work)`, `Phone`, `Department`, `Division`, dan `Since Date`.
3. Buka tab di bawahnya satu per satu: `Basic Data`, `Address`, `Identification`, `Family`, `Education`, `Qualification`, `Contract`, dan `Bank Account`. Tab yang tampil bergantung pada akses Anda.
4. Cari tanda `View Only` di samping judul bagian. Tanda itu berarti Anda tidak dapat mengubah bagian tersebut sendiri.

### Melihat tanda tangan Anda

1. Buka tab `Basic Data` lalu gulir ke kartu `Signature`. Kartu ini hanya muncul jika role Anda memiliki `View Signature`.
2. Di sini kartunya hanya bisa dilihat. Untuk menambah, mengganti, atau menghapus tanda tangan, pilih `Manage signature`. Tombol itu membuka `My Signature` dan hanya muncul jika role Anda mengizinkan salah satu aksi tersebut.

### Meminta koreksi

1. Catat kolom mana yang salah dan seharusnya berisi apa.
2. Sampaikan kepada HR atau administrator Anda. Jangan mengirim nomor identitas atau rekening lewat chat; sebutkan saja tab dan kolomnya.

### Mengganti password

Password tidak diganti di sini. Pakai `Settings` › `Security`, seperti dijelaskan di [[sign-in-and-security]].

## Apa yang terjadi selanjutnya

Setelah HR memperbaiki data Anda, nilai baru terlihat saat Anda membuka tab itu lagi.

## Pertanyaan umum

**Sebuah tab tidak ada.** Akses Anda tidak mencakupnya. Hubungi administrator.

**Sebuah kolom berwarna abu-abu.** Kolom itu `View Only`. Hanya HR atau administrator yang dapat mengubahnya.

**Saya tidak melihat `My Profile`.** Role Anda belum mencakup menu itu. Hubungi administrator.

## Topik terkait

- [[sign-in-and-security]]

<!-- sources: routes/web.php, app/Http/Controllers/ProfileController.php, resources/views/master/employee/show.blade.php, resources/views/master/employee/sections/signature.blade.php, app/Http/Controllers/MySignatureController.php -->

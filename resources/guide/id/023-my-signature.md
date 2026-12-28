---
key: my-signature
chapter: my-workspace
order: 23
title: My Signature
summary: Menambah, mengganti, atau menghapus tanda tangan yang dipakai di timesheet Anda.
requires: [my-profile.section.basic_data.signature.view]
updated: 2026-12-18
---
`My Signature` menyimpan gambar tanda tangan yang dipakai untuk menandatangani timesheet Anda. `My Profile` menampilkan gambar yang sama, hanya untuk dilihat.

## Who uses this

Setiap karyawan yang role-nya memiliki `View Signature`. Menambah, mengganti, dan menghapus memerlukan akses masing-masing.

## Before you start

- Buka dari menu di bawah nama Anda di kanan atas, `My Signature`.
- Siapkan gambar PNG atau JPG maksimal 1 MB, atau gambar tanda tangan langsung di halaman.

## Step by step

1. Buka `My Signature`.
2. Pilih `Draw signature`, gambar di jendela lalu pilih `Save drawing`, atau pilih `Upload image`.
3. Periksa pratinjau di sebelah gambar asli. Untuk foto atau hasil pindai, `Remove background` sudah dicentang; geser `Sensitivity` atau klik latar pada gambar `Original` sampai tersisa tanda tangannya saja.
4. Pilih `Save signature`. Tombol menampilkan `Saving...`; tunggu sampai jendela tertutup dan notifikasi `Signature saved` muncul di kanan atas. Jika gagal, alasannya tetap tampil di jendela dan Anda bisa mencoba lagi.
5. Untuk menghapus, pilih `Remove signature` lalu konfirmasi dengan `Remove`.

## What happens next

Kartu `Signature` di `My Profile` menampilkan gambar yang baru, dan timesheet yang Anda tandatangani setelah ini memakainya.

## Aturan yang perlu diketahui

- Empat akses terpisah, di `My Profile` lalu `Basic Data`: `View Signature` membuka halaman dan menampilkan gambar, `Create Signature` menambah yang pertama, `Update Signature` menggantinya, `Delete Signature` menghapusnya. `Update Basic Data` tidak diperlukan.
- Keempatnya nonaktif untuk semua role kecuali EC Administrator sampai admin mengaktifkannya di Menu Access.
- Hanya PNG atau JPG, maksimal 1 MB.
- Di sini Anda hanya bisa mengelola tanda tangan sendiri.
- Timesheet yang sudah ditandatangani tetap memakai tanda tangan saat itu.
- Unggah dan hapus dicatat di riwayat karyawan.

## Common questions

**`My Signature` tidak terlihat.** Role Anda tidak memiliki `View Signature`. Hubungi administrator.

**Gambarnya terlihat tetapi tidak ada tombol.** Role Anda bisa melihat, tetapi tidak bisa menambah, mengganti, atau menghapus.

<!-- sources: routes/web.php, app/Http/Controllers/MySignatureController.php, resources/views/my-signature/index.blade.php, resources/views/master/employee/sections/signature.blade.php -->

---
key: ms-employee-signatures
chapter: master
order: 25
title: Employee Signatures
summary: Lihat siapa yang sudah punya gambar tanda tangan, unggah untuk seorang karyawan, unggah banyak sekaligus berdasarkan Eclectic ID, dan hapus yang keliru.
requires: [master.employee-signature, master.employee-signature.upload, master.employee-signature.bulk, master.employee-signature.delete]
updated: 2026-12-18
---
`Master` › `Employee Signatures` menampilkan karyawan aktif beserta gambar tanda tangan masing-masing. Gambar ini dipakai saat timesheet ditandatangani.

## Siapa yang menggunakan

Administrator, dan role yang diberi `Employee Signatures` di Menu Access. Setiap aksi punya hak sendiri: `Employee Signatures - Upload` untuk satu karyawan, `Employee Signatures - Bulk Upload` untuk banyak berkas, dan `Employee Signatures - Delete` untuk menghapus.

## Sebelum mulai

- Siapkan gambar PNG atau JPG, masing-masing maksimal 1 MB.
- Untuk unggah massal, beri nama setiap berkas sesuai Eclectic ID pemiliknya, misalnya `K22013.png`.
- Minta persetujuan setiap karyawan sebelum mengunggah tanda tangannya.

## Langkah demi langkah

### Mengunggah satu tanda tangan

1. Cari karyawan dengan nama atau Eclectic ID, atau pilih `Without signature` di filter.
2. Pilih `Upload` (atau `Replace`) lalu pilih gambarnya.
3. Sebuah jendela menampilkan `Original` di sebelah `Will be saved`. `Remove background` sudah tercentang. Geser `Sensitivity` sampai latarnya hilang dan seluruh tanda tangan masih utuh. Jika warna otomatisnya keliru, klik bagian latar pada gambar `Original`.
4. Pilih `Upload`, atau `Cancel` agar tanda tangan yang sekarang tidak berubah. Tombolnya menampilkan `Saving...` sampai server menjawab. Notifikasi di kanan atas menyebut `Signature saved`, atau alasan gagalnya.

### Mengunggah banyak tanda tangan

1. Pilih `Bulk upload` lalu pilih maksimal 200 berkas.
2. Periksa daftarnya. Yang berstatus `New` dan `Will replace` akan diunggah. Berkas dengan Eclectic ID tidak dikenal, karyawan tidak aktif, ukuran di atas 1 MB, atau berkas kedua untuk karyawan yang sama dilewati.
3. Biarkan `Remove background` tercentang untuk membersihkan latar semua berkas, atau hilangkan centangnya agar gambar disimpan apa adanya.
4. Pilih `Upload`. Setiap baris menampilkan `Saved` atau alasan gagalnya.

### Menghapus tanda tangan

Pilih `Remove` pada baris itu. Jendelanya menampilkan tanda tangan yang sekarang. Pilih `Remove` untuk mengonfirmasi.

## Apa yang terjadi setelahnya

Gambar muncul di `My Profile` karyawan dan di `Master` › `Employee`. Di formulir timesheet gambar itu dipasang lewat `Generate signature` di `Timesheet Review`.

## Aturan yang perlu diketahui

- Mengunggah gambar tidak pernah menandatangani timesheet. Hanya karyawan itu yang bisa menandatangani `Prepared By`, dan hanya approver project yang bisa menandatangani `Approved By`.
- Hanya berkas PNG atau JPG, maksimal 1 MB. Berkas diperiksa dan digambar ulang sebelum disimpan.
- `Remove background` paling baik untuk tinta gelap di kertas terang polos. Kertas bergaris, stempel, dan latar berwarna tidak bersih; foto ulang tanda tangan di kertas polos.
- Gambar yang latarnya sudah transparan disimpan apa adanya.
- Jika penghapusan akan menghilangkan hampir seluruh gambar, berkas tidak disimpan.
- Unggah massal tidak punya pratinjau per berkas dan memakai `Sensitivity` 50. Periksa gambarnya di daftar setelah itu.
- Hanya hasilnya yang disimpan. Untuk mengembalikan latar, unggah lagi berkas aslinya dengan `Remove background` tidak dicentang.
- Berkas selain PNG atau JPG, atau lebih besar dari 1 MB, ditolak dengan notifikasi yang menyebut nama berkas dan batasnya. Jika server tidak bisa memproses gambar, notifikasinya menyebut bahwa tidak ada yang tersimpan.
- Daftar hanya menampilkan karyawan aktif.
- Setiap unggahan dan penghapusan dicatat di riwayat karyawan beserta pelakunya. Unggahan untuk orang lain dicatat sebagai unggahan administrator.
- Mengganti atau menghapus gambar tidak mengubah timesheet yang sudah ditandatangani.
- Gambar disimpan privat dan tidak bisa dibuka lewat tautan publik.
- Maksimal 60 unggahan satuan dan 240 berkas massal per menit.

## Pertanyaan umum

**Bisakah mengimpor tanda tangan dari berkas Excel?** Tidak. Simpan setiap tanda tangan sebagai gambar bernama Eclectic ID lalu pakai `Bulk upload`.

**Tombol yang saya cari tidak ada.** Role Anda tidak punya hak itu. Minta administrator mencentangnya di Menu Access.

<!-- sources: routes/web.php, app/Http/Controllers/EmployeeSignatureController.php, app/Services/MasterSignatureService.php, app/Services/HrProfile/ImageSanitizer.php, resources/views/master/signature/index.blade.php, resources/views/master/employee/sections/signature.blade.php -->

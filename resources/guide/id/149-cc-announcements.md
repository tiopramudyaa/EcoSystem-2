---
key: cc-announcements
chapter: control-center
order: 30
title: Pengumuman
summary: Terbitkan pengumuman melalui popup dan lonceng notifikasi karyawan.
requires: [control-center.announcements]
updated: 2026-11-29
---
Gunakan Pengumuman untuk menyampaikan pemberitahuan perusahaan kepada karyawan HCM yang aktif.

## Siapa yang menggunakan ini

EC Administrator dan role yang diberi akses ke **Control Center › Pengumuman**. Role memerlukan izin buat, edit, atau hapus untuk menjalankan masing-masing aksi.

## Sebelum mulai

Siapkan judul, isi, dan periode tayang dalam waktu Jakarta.

## Langkah demi langkah

1. Buka **Control Center › Pengumuman**.
2. Pilih **Buat pengumuman**. Isi **Judul** dan **Isi pengumuman**.
3. Tentukan periode tayang dan durasi popup dalam detik. Isi **0** jika popup perlu ditutup manual.
4. Centang **Aktif** untuk mengaktifkan penayangan, lalu pilih **Simpan**.
5. Untuk mengubah pengumuman, pilih **Edit pengumuman**. Hapus centang **Aktif** untuk menjedanya. Pilih **Hapus** dan konfirmasi untuk menghapusnya.

## Apa yang terjadi selanjutnya

Karyawan melihat popup saat membuka HCM dalam periode tayang. Lonceng dan pusat notifikasi mencatat satu notifikasi per karyawan. Beberapa pengumuman yang menunggu ditampilkan bersama, dengan timer mengikuti durasi terpanjang.

## Aturan yang perlu diketahui

- Judul dan isi teks wajib diisi. Panjang judul maksimal 255 karakter dan isi maksimal 16.000 karakter.
- Waktu mulai dan selesai opsional. Waktu mulai kosong berarti segera tayang, dan waktu selesai kosong berarti tanpa batas. Waktu selesai harus sama dengan atau setelah waktu mulai.
- Durasi popup berupa bilangan bulat dari 0 hingga 2.147.483 detik.
- Penerima perlu memiliki catatan karyawan dan akun HCM yang sama-sama aktif. Akun pelanggan dikecualikan.
- Menutup popup dan menandai notifikasi sebagai dibaca disimpan secara terpisah.

## Pertanyaan umum

**Apakah pengumuman yang diedit akan muncul lagi bagi karyawan yang sudah menutupnya?** Status tutup tetap tersimpan. Buat pengumuman baru jika perubahan perlu tampil sebagai popup baru.

**Apa yang terjadi pada notifikasi setelah pengumuman kedaluwarsa atau dihapus?** Notifikasi tetap tersedia dalam riwayat karyawan.

<!-- sources: routes/web.php, app/Http/Controllers/Admin/AnnouncementController.php, app/Services/AnnouncementDeliveryService.php, resources/views/admin/announcements/index.blade.php -->

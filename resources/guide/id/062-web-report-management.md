---
key: web-report-management
chapter: administration
order: 62
title: Web Report Management
summary: Baca dan tindak lanjuti laporan rahasia yang dikirim lewat formulir Web Report publik.
requires: [control-center.web-reports]
updated: 2026-11-04
---
Web Report adalah formulir publik yang dapat dipakai siapa saja untuk melaporkan masalah, tanpa akun. Formulir dibuka dengan tombol `Report` di halaman sign-in. `Web Report Management` adalah tempat orang yang menangani laporan itu membacanya, mengubah statusnya, dan menjawab pelapor.

## Siapa yang menggunakan

Beberapa orang yang menangani laporan, biasanya compliance atau administrator senior. Berikan akses ini seperlunya. Dengan akses lihat Anda dapat membaca laporan. Dengan izin `Edit` Anda juga dapat mengubah status dan menulis catatan. Laporan tidak pernah dihapus. Laporan ditutup.

> [!IMPORTANT]
> Laporan bersifat sangat rahasia. Membuka laporan dan mengunduh buktinya dicatat di riwayat aksesnya. Buka laporan hanya untuk menanganinya.

## Sebelum Anda mulai

- Laporan yang dikirim karyawan yang sudah sign in dari [[my-compliance]] tidak ditampilkan di sini. Laporan itu ditangani di [[compliance-management]].
- Pelapor boleh tidak memberi nama dan kontak. Jangan mencoba mencari tahu siapa mereka.
- Bukti berasal dari orang yang tidak dikenal. Pindai berkas sebelum membukanya.

## Langkah demi langkah

### Baca inbox

1. Buka `Control Center` › `Web Report Management`.
2. Periksa kartu: satu untuk setiap status (`New`, `In review`, `Investigating`, `Closed`) dan `Overdue` untuk laporan yang melewati tanggal tindak lanjut. Klik kartu untuk menyaring.
3. Gunakan ikon di header tabel untuk mencari atau menyaring: `Code` (cari), `Received` (rentang tanggal), `Follow-up due`, `Status`, dan `Evidence` (pilih nilai). Klik judul kolom untuk mengurutkan, klik lagi untuk membaliknya, dan klik ketiga kali untuk menghapus urutan. Klik `Clear` untuk menghapus saringan. Ubah `Rows per page` di bagian bawah.
4. Daftar menampilkan laporan yang masih terbuka lebih dulu, lalu yang sudah ditutup. Klik di mana saja pada sebuah baris untuk membuka laporan itu. Garis berwarna di tepi baris menunjukkan statusnya, dan baris berlatar merah muda berarti sudah lewat batas (overdue).

Pelapor tetap anonim, jadi laporan dicari lewat kodenya, yang berbentuk `WR-XXXX-XXXX`.

Jika Anda boleh menangani laporan LAPOR, Anda juga melihat kolom `Reporter` dan `Reported Person`. Klik kaca pembesar di header kolom, ketik nama (kolom `Reporter` juga mencari kontak), lalu tekan Enter. Nama tidak muncul di bilah alamat, dan hanya satu pencarian nama yang aktif pada satu waktu. Pelapor anonim selalu di urutan terakhir saat mengurutkan `Reporter`. `Print Summary` mencetak daftar yang sedang Anda lihat, dan `Add Report` mencatat laporan yang masuk di luar formulir publik. Buka satu laporan lalu klik `Print Report` untuk mencetak laporan itu saja, atau `Back` untuk kembali ke daftar. Dokumen cetaknya berbahasa Indonesia.

### Tindak lanjuti laporan

1. Baca laporan di sebelah kiri: kode, pelapor bila ada, kontak, tanggal diterima, siapa atau apa yang dilaporkan, kronologi, dan bukti.
2. Untuk membaca bukti, klik `Download` di kotak `Evidence`. Pengunduhan dicatat.
3. Di sebelah kanan, pilih `Status`. Catatan di bawahnya menunjukkan kapan tindak lanjut jatuh tempo.
4. Tulis `Message to the reporter`. Pesan ini muncul di halaman status di samping kode pelacakan. Jangan memasukkan nama atau bukti ke dalamnya.
5. Tulis `Internal note` untuk tim bila perlu. Pelapor tidak pernah melihatnya.
6. Klik `Save`. Perubahan ditambahkan ke `Access history`.

### Tutup laporan

1. Buka laporan dan atur `Status` menjadi `Closed`.
2. Tulis pesan terakhir untuk pelapor, lalu klik `Save`. Tanggal penutupan dicatat.

## Apa yang terjadi selanjutnya

Pelapor memeriksa status di halaman status laporan publik dengan kode pelacakan. Mereka melihat status, tanggal tindak lanjut yang diharapkan, dan pesan Anda. Laporan yang tidak dijawab dalam batas hari tindak lanjut dihitung di kartu `Overdue`.

## Pertanyaan umum

**Mengapa kolomnya berwarna abu-abu?** Anda dapat membaca laporan tetapi tidak memiliki izin `Edit`. Minta administrator.

**Mengapa saya tidak menemukan laporan dari karyawan?** Karyawan melapor dari `My Compliance`. Laporan itu ada di `Compliance Portal` › `Reports`, dengan kode yang diawali `CL-`.

**Bisakah saya menambah atau mengubah status?** Tidak di sini. Formulir publik selalu memakai empat status yang sama. Status untuk laporan karyawan diatur di `Compliance Portal` › `Settings`.

## Topik terkait

- [[compliance-management]]
- [[my-compliance]]
- [[control-center]]

<!-- sources: routes/web-report.php, app/Http/Controllers/WebReport/*, app/Services/WebReport/*, resources/views/admin/web-report/*, resources/views/web-report/*, config/web-report.php -->

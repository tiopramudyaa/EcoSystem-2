---
key: employee-report
chapter: human-capital
order: 150
title: Laporan Karyawan
summary: Saring karyawan aktif dan yang sudah keluar, lalu unduh hasilnya sebagai file Excel.
requires: [general.employee-report, general.employee-report.export]
updated: 2026-12-01
---
`Laporan Karyawan` adalah laporan daftar karyawan. Saring daftarnya, baca hasilnya di layar, lalu ekspor hasil yang sama ke Excel.

## Siapa yang memakai

Peran HR yang memiliki **Human Capital › Laporan Karyawan** di Menu Access dan juga boleh melihat bagian Basic Data di Employee Data. Mengunduh membutuhkan izin terpisah **Export XLSX**.

## Sebelum mulai

Tentukan siapa yang Anda perlukan (aktif, sudah keluar, atau keduanya) dan periode yang relevan. Kolom yang tampil bergantung pada apa yang boleh dilihat peran Anda, jadi dua orang bisa melihat kolom berbeda untuk filter yang sama.

## Langkah demi langkah

1. Buka **Human Capital › Laporan Karyawan**.
2. Pilih **Status Karyawan**: Current Employee, Past Employee, atau Keduanya.
3. Persempit daftar dengan filter lain: teks pencarian, bulan bergabung, rentang tanggal bergabung, akhir masa kerja, lokasi (home base), posisi, dan divisi atau departemen.
4. Pilih **Tampilkan** untuk menampilkan hasil di bawah **Hasil Laporan**. Pilih **Reset** untuk mengosongkan filter.
5. Untuk mengunduh, pilih **Export XLSX**. Lembar pertama berisi ringkasan yang sama dengan layar. Buka lembar lainnya untuk membaca catatan profil karyawan dari hasil filter yang sama.

## Yang terjadi selanjutnya

Hasil hanya ditampilkan, tidak ada data yang berubah. File unduhan bernama `laporan_karyawan_` diikuti tanggal dan jam. Halaman dan file ditandai privat dan tidak pernah disimpan di cache.

## Aturan yang perlu diketahui

- **Kolom mengikuti izin.** Kolom dasar (status, ID karyawan, nama, gender, kelahiran, tanggal bergabung, tanggal keluar, divisi dan departemen, posisi, home base) membutuhkan izin lihat Basic Data. NIK / KTP, BPJS Ketenagakerjaan, dan BPJS Kesehatan membutuhkan izin lihat Identification. No. HP, email kerja, email pribadi, dan alamat membutuhkan izin lihat Address. No. rekening membutuhkan izin lihat Bank. Status Kepegawaian membutuhkan izin lihat HR Profile. Alasan Keluar membutuhkan akses ke daftar Offboarding. Kolom yang tidak boleh Anda lihat dihilangkan dari layar dan dari file.
- **Lembar detail mengikuti izin tiap bagian.** Gunakan ECI untuk mencocokkan catatan dengan ringkasan. Lembar dapat mencakup Basic Data, alamat, identitas, keluarga, pendidikan, kualifikasi, kontrak, rekening, pembayaran, HR Profile, kompensasi, komponen gaji, serta detail lampiran. Gaji kontrak dan komponen gaji mengikuti izin bagian profil yang terkait. Lampiran dicantumkan sebagai detail dokumen dan nama file. Konsultan eksternal memiliki izin bagian tersendiri, dan tarif engagement membutuhkan akses terpisah.
- **Ekspor adalah izin tersendiri.** Tanpa izin itu tombol **Export XLSX** disembunyikan dan permintaan ekspor ditolak.
- **Batas filter:** teks pencarian maksimal 150 karakter, lokasi dan posisi maksimal 255 karakter, pilihan divisi atau departemen maksimal 200. Tanggal harus tanggal yang nyata. Bulan bergabung diisi sebagai tahun dan bulan.
- Jika rentang tanggal dimasukkan terbalik (dari lebih besar daripada sampai), kedua tanggal ditukar otomatis.
- Filter yang gagal pemeriksaan menampilkan daftar kesalahan, bukan hasil. Ekspor juga menolak filter yang tidak valid.
- Untuk karyawan yang sudah keluar, tanggal dan alasan keluar berasal dari data offboarding.
- Jika data tidak bisa dibaca, halaman menampilkan pesan tidak tersedia.

## Pertanyaan umum

**Mengapa kolom yang saya harapkan tidak ada?** Peran Anda tidak memiliki izin untuk bagian itu. Minta administrator menyesuaikan Menu Access.

**Apakah ekspor memuat lebih banyak dari yang saya lihat?** Ya. Ringkasan sesuai dengan layar, dan lembar detail berisi bagian profil yang boleh dilihat oleh peran Anda.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/EmployeeReportController.php, app/Services/EmployeeReport.php, app/Services/EmployeeReportDetails.php, app/Exports/EmployeeReportExport.php, resources/views/hr-general/employee-report/index.blade.php -->

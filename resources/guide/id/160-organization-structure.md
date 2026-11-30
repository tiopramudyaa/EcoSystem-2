---
key: organization-structure
chapter: human-capital
order: 160
title: Struktur Organisasi
summary: Lihat bagan organisasi per departemen dan, dengan akses ubah, atur cara garis digambar.
requires: [general.organization-structure]
updated: 2026-11-30
---
`Struktur Organisasi` menampilkan bagan organisasi perusahaan. Orang dengan akses ubah dapat menyesuaikan garis dan posisi yang tampil di bagan.

## Siapa yang memakai

Siapa pun yang memiliki **Human Capital › Struktur Organisasi** di Menu Access dapat melihat bagan. Mengubah tata letak membutuhkan izin Edit pada menu yang sama.

## Sebelum mulai

Bagan dibangun dari karyawan aktif dan garis pelaporannya di Employee Data. Perbaiki atasan yang salah di sana lebih dulu, karena bagan mengikuti data.

## Langkah demi langkah

1. Buka **Human Capital › Struktur Organisasi**.
2. Pakai pilihan **Departemen** untuk melihat satu departemen, atau biarkan **Semua Departemen** untuk melihat semuanya.
3. Kartu disusun per level. Foto muncul bila profil HR orang tersebut punya foto.
4. Jika Anda punya akses ubah, klik sebuah garis untuk memilihnya. Klik dua kali untuk berganti antara garis penuh dan putus-putus. Klik tiga kali untuk menghapus relasi. Pakai tombol reset untuk kembali ke tata letak bawaan.
5. Status di samping bagan menampilkan **Tersimpan** setelah perubahan Anda disimpan.

## Yang terjadi selanjutnya

Perubahan tata letak bersifat bersama. Semua orang yang membuka departemen yang sama melihat tata letak yang tersimpan. Menghapus garis hanya menyembunyikan relasi di bagan, tidak mengubah garis pelaporan di Employee Data.

## Aturan yang perlu diketahui

- Hanya karyawan aktif yang akunnya tidak diblokir atau ditandai hapus yang disertakan. Konsultan eksternal tidak ada di bagan.
- Foto hanya diberikan untuk orang yang ada di bagan, dan hanya untuk pengguna yang boleh membuka halaman ini.
- Tata letak disimpan per departemen (atau untuk seluruh perusahaan). Penyimpanan memeriksa nomor versi. Jika orang lain menyimpan lebih dulu, penyimpanan Anda ditolak dengan pesan untuk memuat ulang bagan, dan tidak ada yang tertimpa.
- Offset tata letak, relasi kustom, garis tersembunyi, dan garis putus-putus divalidasi, dan tiap daftar dibatasi 10.000 entri.
- Memilih departemen yang tidak ada akan mengembalikan Anda ke bagan penuh dengan pesan kesalahan.

## Pertanyaan umum

**Mengapa seseorang tidak ada di bagan?** Ia tidak aktif, akunnya diblokir, atau ia konsultan eksternal.

**Saya tidak melihat petunjuk untuk mengubah.** Peran Anda hanya punya akses lihat.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/OrganizationStructureController.php, app/Services/OrganizationStructure/OrganizationChart.php, app/Services/OrganizationStructure/ChartLayout.php, resources/views/hr-general/organization-structure/index.blade.php -->

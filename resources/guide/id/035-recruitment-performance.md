---
key: recruitment-performance
chapter: human-capital
order: 35
title: Kinerja Rekrutmen
summary: Baca angka perekrutan, retensi, dan turnover tenaga kerja di hub Recruitment.
requires: [general.recruitment.performance]
updated: 2026-11-30
---
`Kinerja Rekrutmen` (Recruitment Performance) adalah tab laporan di hub Recruitment yang hanya dibaca. Laporan ini memuat perekrutan, retensi, turnover, pengunduran diri, dan masa kerja, dengan aturan yang sama dengan laporan Kinerja Rekrutmen di ADM.

## Siapa yang memakai

Peran HR yang memiliki **Human Capital › Recruitment › Kinerja Rekrutmen** di Menu Access.

## Sebelum mulai

Angka dibaca dari sumber headcount ADM yang terhubung. Jika sumber itu belum diatur di instalasi Anda, halaman menampilkan pesan tidak tersedia.

## Langkah demi langkah

1. Buka **Human Capital › Recruitment** lalu pilih tab **Kinerja Rekrutmen**.
2. Baca bagiannya: total tenaga kerja dan kinerja rekrutmen, **Retention Ratio**, **Turnover**, **Resignation List**, dan **Tenure until today**.
3. Untuk membaca halaman dalam bahasa Inggris, tambahkan `?rk_lang=en` pada alamat. Bahasa bawaannya Indonesia.

## Yang terjadi selanjutnya

Tidak ada yang disimpan atau diubah. Halaman tidak pernah disimpan di cache, jadi memuat ulang akan membaca sumber lagi.

## Aturan yang perlu diketahui

- Laporan ini hanya dibaca. Tidak bisa membuat atau mengubah kandidat, lowongan, atau karyawan.
- Peserta magang tidak dihitung. Beberapa data karyawan dan satu data pemutusan sengaja dikecualikan, mengikuti laporan ADM.
- Tahun yang dilaporkan ditetapkan oleh laporan itu sendiri, yaitu 2023 sampai 2026.
- Hanya bahasa Inggris dan Indonesia yang didukung. Nilai `rk_lang` lain kembali ke bahasa Indonesia.
- Jika sumber ADM tidak bisa dijangkau, halaman terbuka dengan pesan tidak tersedia dan tanpa angka.

## Pertanyaan umum

**Mengapa angkanya berbeda dengan Employee Data?** Laporan mengikuti aturan dan sumber ADM, bukan daftar Employee Data yang langsung.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/RecruitmentPerformanceController.php, app/Services/RecruitmentPerformanceReport.php, resources/views/hr-general/recruitment/performance.blade.php -->

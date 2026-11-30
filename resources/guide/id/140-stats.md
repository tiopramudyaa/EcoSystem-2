---
key: stats
chapter: human-capital
order: 140
title: Stats
summary: Lihat sebaran karyawan aktif menurut divisi, grade, module, dan lokasi.
requires: [general.stats]
updated: 2026-11-30
---
`Stats` menampilkan jumlah karyawan aktif per hari ini, dibagi menurut divisi, grade, module, dan home base. Halaman ini hanya untuk dibaca.

## Siapa yang memakai

HR dan manajemen yang memiliki **Human Capital › Stats** di Menu Access.

## Sebelum mulai

Tidak ada yang perlu disiapkan. Grafik bergantung pada divisi, posisi, dan home base di Employee Data, grade di profil HR, serta kualifikasi module tiap karyawan.

## Langkah demi langkah

1. Buka **Human Capital › Stats**.
2. **Stats 3 Divisi** menunjukkan jumlah orang di tiap dari tiga divisi, dengan divisi terbesar dan terkecil ditandai.
3. **Grade per Divisi** mencantumkan grade dan posisi di dalam tiap divisi.
4. **Divisi Project & Operational per Module** menunjukkan berapa orang di Project & Operations yang memegang tiap kualifikasi module.
5. **Distribusi Lokasi** menampilkan home base dengan jumlah orang terbanyak. Pilih satu lokasi untuk melihat siapa saja di dalamnya.

## Yang terjadi selanjutnya

Tidak ada yang disimpan. Angka mengikuti data pada hari Anda membuka halaman.

## Aturan yang perlu diketahui

- Aturan siapa yang dihitung sama dengan `HR KPI`: aktif, tidak diblokir, sudah mulai pada atau sebelum hari ini, dan bukan peserta magang, akun sistem, Superadmin, atau Commissioner.
- Setiap orang masuk ke satu kelompok divisi: Finance, HR & General, Business Development, atau Project & Operations. Divisi resmi seperti Business Support, Human Capital, Sales & Business Development, Operations, dan IT & Security dipetakan langsung. Nilai lain dicocokkan lewat kata kunci pada divisi, departemen, dan posisi. Yang tidak cocok dengan apa pun ditampilkan sebagai **Belum Dipetakan**.
- Grade yang kosong muncul sebagai **Belum Diisi**, dan home base yang kosong sebagai **Belum Diatur**.
- Grafik module hanya mencakup Project & Operations. Orang di divisi itu yang tidak punya kualifikasi module dilaporkan terpisah sebagai belum terpetakan.
- **Distribusi Lokasi** menampilkan paling banyak 12 home base terbesar.

## Pertanyaan umum

**Mengapa seseorang tidak muncul di sebuah divisi?** Periksa divisi, departemen, dan posisinya di Employee Data. Bila tidak ada yang cocok dengan kelompok yang dikenal, ia muncul di **Belum Dipetakan**.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/WorkforceStatsController.php, app/Services/WorkforceStatsReport.php, app/Services/WorkforceData.php, resources/views/hr-general/stats/index.blade.php -->

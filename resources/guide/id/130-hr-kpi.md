---
key: hr-kpi
chapter: human-capital
order: 130
title: HR KPI
summary: Baca indikator tenaga kerja hari ini: usia, turnover, absensi, departemen, status, dan gender.
requires: [general.hr-kpi]
updated: 2026-11-30
---
`HR KPI` adalah dasbor indikator tenaga kerja yang hanya dibaca, dihitung dari data HCM per hari ini. Halaman ini berbeda dari `KPI Evaluation`, tempat skor KPI individu dibuat dan ditinjau.

## Siapa yang memakai

HR dan manajemen yang memiliki **Human Capital › HR KPI** di Menu Access. Halaman ini tidak punya tombol yang mengubah data.

## Sebelum mulai

Tidak ada yang perlu disiapkan. Angka diambil dari Employee Data, profil HR, Offboarding, dan pengajuan Leave Permit yang sudah disetujui, jadi hasilnya hanya selengkap data tersebut.

## Langkah demi langkah

1. Buka **Human Capital › HR KPI**.
2. Baca kartu: **Employee Age Breakdown**, **Workforce Movement**, **Employee Turnover Rate**, **Employee Absenteeism Rate**, **Employee Department Breakdown**, **Employee Status**, dan **Employee Gender Split**.
3. Muat ulang halaman untuk melihat angka terbaru. Halaman ini tidak pernah disimpan di cache.

## Yang terjadi selanjutnya

Tidak ada yang disimpan atau dikirim. Jika data tidak bisa dibaca, halaman menampilkan pesan tidak tersedia, bukan angka. Muat ulang nanti, atau minta administrator memeriksa koneksi database.

## Aturan yang perlu diketahui

- **Siapa yang dihitung aktif:** karyawan yang akunnya tidak diblokir atau ditandai hapus, tanggal mulainya hari ini atau sebelumnya (atau kosong), dan belum keluar. Peserta magang, subgrup System, serta posisi Intern, Internship, Superadmin, dan Commissioner tidak dihitung.
- **Usia:** dihitung dari tanggal lahir. Data tanpa tanggal lahir yang valid dilewati. Usia dikelompokkan per dekade, semua yang di bawah 30 masuk kelompok pertama dan semua yang 60 ke atas masuk kelompok terakhir.
- **Turnover rate:** jumlah karyawan keluar sejak 1 Januari sampai hari ini, dibagi karyawan aktif ditambah jumlah keluar tersebut. Karyawan keluar dihitung bila offboarding-nya selesai, atau sedang berjalan dan akses sudah dinonaktifkan.
- **Absenteeism rate:** hari cuti dan izin yang sudah disetujui sejak tanggal 1 bulan ini sampai hari ini, dibagi karyawan aktif dikali hari kerja (Senin sampai Jumat) yang sudah lewat bulan ini. Cuti yang melewati batas bulan hanya dihitung bagian yang ada di bulan ini.
- **Departemen:** setiap karyawan aktif masuk ke salah satu dari tiga kelompok: Finance, HR & General, Business Development, atau Project & Operations. Yang divisi, departemen, atau posisinya tidak cocok muncul sebagai **Belum Dipetakan**.
- **Employee Status** berasal dari profil HR. Nilai yang kosong muncul sebagai **Belum Diisi**.
- **Gender** dibaca dari data karyawan. Selain laki-laki atau perempuan ditampilkan sebagai **Lainnya**.

## Pertanyaan umum

**Mengapa jumlahnya berbeda dengan Master Employee?** HR KPI tidak menghitung peserta magang, akun sistem, dan posisi di atas, serta hanya menghitung orang yang sudah mulai bekerja.

**Bisakah angka ini diekspor?** Tidak dari halaman ini. Gunakan `Laporan Karyawan` untuk daftar yang bisa diunduh.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/HrKpiController.php, app/Services/HrKpiReport.php, app/Services/WorkforceData.php, resources/views/hr-general/hr-kpi/index.blade.php -->

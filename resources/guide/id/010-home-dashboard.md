---
key: home-dashboard
chapter: getting-started
order: 10
title: Dashboard Home
summary: Halaman awal Anda: pintasan yang disematkan, angka utama, tiket terbaru, dan tautan cepat.
updated: 2026-11-24
---
`Home` adalah halaman pertama yang Anda lihat setelah masuk. Halaman ini memberi pintasan ke yang paling sering Anda pakai dan gambaran cepat angka di sekitar Anda.

## Siapa yang menggunakan

Semua orang yang masuk. Apa yang Anda lihat bergantung pada role Anda, jadi sebagian kartu atau pintasan dapat berbeda. Role EC Administrator, yang mengelola sistem, melihat dashboard sistem (lihat `Dashboard sistem untuk EC Administrator` di bawah), tanpa Attendance, tanpa `Command Center`, dan tanpa angka tiket atau perusahaan.

## Sebelum Anda mulai

Angka di `Home` hanya menampilkan apa yang boleh dilihat role Anda. Bila sebuah angka tampak kecil, itu bukan kerusakan: data lain berada di luar akses Anda.

## Langkah demi langkah

![Dashboard Home dengan sapaan, Command Center, kartu, dan ikhtisar tiket](images/guide/home-dashboard.png)

*Tangkapan layar dengan data contoh.*

1. Baca sapaan di bagian atas. Isinya nama, role, tanggal, dan jam Anda.
2. Pakai `Command Center` untuk pintasan. Ada dua tab: `Pinned` menampilkan menu yang Anda sematkan, dan `All Menu` menampilkan semua menu yang boleh Anda buka.
3. Untuk menyematkan menu, arahkan kursor ke menu itu di sidebar lalu pilih ikon pin. Menu lalu muncul di `Pinned`. Untuk melepasnya, pakai tombol kecil di sudut kartunya.
4. Baca kartunya: `Employees`, `Customers`, `Active Projects`, `Total Tickets`, `Active Tickets` dan `SLA Compliance`.
5. Di `Recent Tickets`, buka tiket langsung, atau pilih `View all` untuk menuju daftar lengkap.
6. Sebagian role juga melihat `Ticket Status Breakdown`, `Ticket Submissions` (30 hari terakhir) dan `Agent Workload` (tiket aktif per agen). Pakai untuk melihat penumpukan lebih awal.
7. Pakai `Quick Navigation` untuk akses satu klik ke halaman seperti `Tickets`, `My Tasks` dan `Reporting`.
8. Di layar desktop, pilih panah kecil di tepi sidebar untuk mengecilkannya menjadi ikon saja. Halaman jadi lebih lapang. Pilih panah itu lagi untuk membukanya. Arahkan kursor ke ikon untuk melihat nama menu, atau pilih grup menu untuk membuka sidebar penuh.

## Dashboard sistem untuk EC Administrator

Di bawah sapaan, dari atas ke bawah:

- **Kepala halaman.** `System overview` dengan sapaan Anda dan tanggal. Role ini tidak punya kartu sapaan.
- **Strip status.** Strip ini menulis `All systems normal`, `Needs attention`, atau `Needs action now`, dan menampilkan setiap penyebab sebagai tautan: security event critical atau high (event critical yang dibiarkan terbuka lebih dari 7 hari ditulis `open for over a week` dan tidak membuat strip menjadi merah), tugas terjadwal yang gagal atau terlambat, antrean menumpuk, failed job, akun terkunci, system lock menyala, disk 80% penuh atau lebih, tidak ada backup atau backup lebih tua dari 48 jam, 20 login gagal atau lebih dalam 24 jam, dan blok yang tidak bisa dibaca. 
- **Tujuh sel dalam satu kartu**: `Open security events`, `Locked accounts`, `Failed jobs`, `Failed sign-ins (24h)`, `Accounts without 2FA`, `System lock`, dan `Signed in now` (orang yang aktif dalam 15 menit terakhir, tiap orang dihitung sekali; hanya informasi, tanpa status). Enam sel lainnya bertanda `Action needed` (merah), `Attention` (kuning), atau `OK` (dengan centang) dalam tulisan, bukan hanya warna.
- `Open security events` (paling parah dulu) di kiri, dengan `Failed jobs`, `Locked accounts` (nama, email, dan kapan tiap akun terbuka kembali), dan `Recent failed sign-ins` bertumpuk di kanan.
- `Scheduled tasks` (gagal, belum pernah jalan, atau terlambat lebih dulu, dengan error terakhir) di samping `Infrastructure` (backlog tiap antrean, pemakaian disk beserta batas warning dan critical, dan usia backup terakhir).
- `System tools`: deretan pintasan ke halaman pemantauan dan log. Kartu, baris, dan tautan hanya menjadi tautan bila role boleh membuka halamannya.

Halaman menampilkan keadaan saat dibuka. Muat ulang halaman untuk membaca ulang. Bila satu blok tidak bisa dibaca, blok itu menuliskannya dan strip mencantumkannya, bukan tampil kosong seolah sehat.

## Apa yang terjadi selanjutnya

Menu yang disematkan diingat untuk akun Anda, jadi tetap ada saat Anda masuk lagi.

## Pertanyaan umum

**`Pinned` kosong.** Anda belum menyematkan apa pun. Sematkan menu yang Anda pakai setiap hari.

**Menu yang saya butuhkan tidak ada di `All Menu`.** Menu itu bukan bagian dari role Anda. Tanyakan kepada administrator.

**Sidebar saya berbeda dari rekan kerja.** Menu mengikuti role masing-masing.

**Sidebar hanya menampilkan ikon.** Anda sempat mengecilkannya. Pilih panah kecil di tepinya untuk membukanya lagi. Pilihan ini diingat hanya di browser ini.

<!-- sources: resources/views/home, resources/views/dashboard.blade.php, app/Services/AdminDashboardService.php, routes/web.php -->

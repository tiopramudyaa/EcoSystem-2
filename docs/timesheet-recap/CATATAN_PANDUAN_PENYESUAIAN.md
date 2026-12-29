# Catatan untuk pembaruan User Guide (dikerjakan di akhir)

Perubahan berikut terlihat oleh pengguna. Panduan belum diubah, menunggu persetujuan.

## 1. Plan Cost: urut otomatis menurut kode
Topik: `161-dl-project-detail` (en dan id), bagian Plan Cost. Tambahkan di `## Rules to know` / `## Aturan yang perlu diketahui`:
- Sub-item Plan Cost selalu tampil urut dari kode terkecil ke terbesar (101, 104, 105, 107). Kode yang sama boleh ada dan tetap berdampingan.
- Induk (100, 200, 300) juga urut menurut kodenya. Kode kosong atau bukan angka ditaruh paling bawah.
- Sub-item masuk ke induk sesuai ratusan kodenya. Mengubah kode 102 menjadi 202 memindahkannya dari 100 ke 200, dan jenis biayanya (indirect atau direct) mengikuti induk baru. Layar menampilkan pesan "It was moved under ... to match its code."
- Tidak dipindah bila induk dengan ratusan itu belum ada (misalnya 305 tanpa induk 300), atau induk itu punya angka sendiri (budget, release, expense) yang akan tersembunyi. Pesannya ditampilkan.
- Tambah sub-item baru berlaku sama.
- Export Excel dan laporan bulanan mengikuti urutan yang sama.
Pertanyaan umum: "Mengapa item saya pindah ke bawah induk lain?" Jawab: kodenya berawalan ratusan lain.

## 2. Approval timesheet project: kunci baris project pilot di Calendar > Timesheets (mode approval)
Topik: `115-calendar-timesheet` (en dan id), bagian approver, dan `193-calendar-timesheet-approval`.
- Baris project pilot yang berstatus Submitted tampil dengan ikon lapis dan tidak bisa dicentang atau diklik di daftar lama. Approve dan reject dilakukan di Calendar > Timesheet Approval.
- Project non pilot tidak berubah.

## 3. Timesheet Approval: filter, search, dan halaman (topik 193 en dan id)
- Filter langsung berganti (pencarian menunggu sekitar sedetik setelah berhenti mengetik): Search (nama, ECI, nama project, nomor IO; semua kata harus cocok), Project, Period, dan di tab History juga Result (Approved, Rejected, Still in progress, Cancelled). Clear filters mengembalikan semua.
- Tab History memakai halaman (25 paket per halaman) dengan tombol Previous dan Next.
- Approve, reject, dan approve banyak sekaligus memuat ulang daftar tanpa membuka ulang halaman, filter tetap.
- Persetujuan akhir dan perubahan status baris timesheet kini satu transaksi (aturan: paket tidak pernah setengah jadi).
- Tambahkan di Pertanyaan umum: "Mengapa saya tidak menemukan paket?" jawab: cek filter Project, Period, Result.

## 4. Letak approval (untuk topik 115 dan 193)
- Project pilot: Calendar > Timesheet Approval. Project lain dan tipe lain (Non Project, Support, Office): tetap Calendar > Timesheets (mode approval).

## Tambahan 29 Des 2026 (untuk User Guide Timesheet Approval)
- Lencana kuning di sidebar (Calendar dan Timesheet Approval): jumlah paket menunggu giliran Anda, 99+ bila lebih dari 99, hilang bila 0, hanya untuk pemegang menu.
- Antrean dibagi 50 paket per halaman (Previous dan Next). Approve selected paling banyak 50 paket sekali jalan.
- Aturan yang perlu ditulis: tanpa PM maka Owner menyetujui satu langkah; PM sama dengan Owner menyatu jadi satu langkah; PM yang mengisi sendiri otomatis lolos level 1 bila pengaturan self approve aktif; paket yang ditolak dapat dikirim ulang sebagai paket baru.

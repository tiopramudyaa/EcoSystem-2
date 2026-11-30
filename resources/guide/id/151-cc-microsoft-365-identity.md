---
key: cc-microsoft-365-identity
chapter: control-center
order: 28
title: Microsoft 365 Identity
summary: Hubungkan App Registration Microsoft 365 sekali, lalu samakan akun HCM dengan satu security group Microsoft 365.
requires: [control-center.microsoft-365]
updated: 2026-11-30
---
Pakai `Microsoft 365 Identity` untuk menyimpan App Registration perusahaan dan menyamakan akun HCM dengan sebuah security group Microsoft 365. App Registration yang sama juga menjalankan `Sign in with Microsoft` di halaman masuk. Cara orang memakai tombol masuk dijelaskan di topik masuk dan keamanan.

## Siapa yang memakai

EC Administrator, dan peran yang memiliki **Control Center › Microsoft 365 Identity** di Menu Access.

## Sebelum mulai

- App Registration di Microsoft Entra dengan izin delegated **User.Read** dan izin application **User.Read.All** serta **GroupMember.Read.All**, dengan admin consent sudah diberikan.
- `Web redirect URI` yang tampil di halaman ini sudah ditambahkan ke App Registration tersebut.
- Security group yang anggotanya adalah orang yang boleh memakai HCM.
- Sedikitnya satu akun EC Administrator yang punya password lokal. Akun ini berada di luar sinkronisasi dan menjadi jalan masuk cadangan Anda.

## Langkah demi langkah

1. Buka **Control Center › Microsoft 365 Identity**.
2. Di bawah **App Registration**, isi **Directory (tenant) ID**, **Application (client) ID**, dan **Client secret value**. Centang **Enable Microsoft login and directory connection**, lalu pilih **Save App Registration**.
3. Pilih **Test connection**. Hasilnya harus **Passed** di samping **Last connection test**.
4. Di bawah **Organization scope**, pilih **Entra security group** dan **Break-glass local administrator**, lalu pilih **Save scope**.
5. Pilih **Preview sync**. Setelah proses selesai, muat ulang halaman dan baca ringkasannya: berapa orang yang cocok, berapa yang akan dinonaktifkan atau diaktifkan kembali, dan konflik bila ada.
6. Bila preview sudah sesuai, pilih **Activate enforcement** di bawah **Safe activation**.
7. Setelah itu HCM menyinkronkan sendiri setiap 15 menit. Pilih **Sync now** untuk menjalankannya seketika, atau **Pause** untuk berhenti menegakkan.

## Yang terjadi selanjutnya

Setiap sinkronisasi membaca seluruh anggota group, termasuk group bersarang, lalu mencocokkan orang dengan akun HCM lewat Microsoft ID, kemudian lewat email. Orang yang cocok ditautkan ke akun Microsoft-nya. Akun HCM aktif yang bukan anggota group yang aktif dinonaktifkan, dan sesi serta token-nya dihapus. Orang yang dinonaktifkan oleh sinkronisasi lalu kembali ke group akan diaktifkan lagi. Hasil setiap proses tercatat di **Sync history**.

## Aturan yang perlu diketahui

- **Satu set kredensial.** Pengaturan yang disimpan di sini sama dengan yang dipakai `Sign in with Microsoft`. Pengaturan yang tersimpan sebelumnya di Settings › Security dibawa sekali, dan kedua halaman kini mengubah nilai yang sama. Nilai tenant atau client yang kosong memakai App Registration Graph milik perusahaan.
- **Preview sebelum penegakan.** Sinkronisasi tidak mengubah apa pun sampai Anda mengaktifkan sebuah preview, dan aktivasi hanya berhasil bila Microsoft 365 masih persis sama dengan preview itu. Jika tidak, proses ditandai usang dan Anda harus membuat preview lagi.
- **Mengubah tenant atau client ID** menghapus group yang dipilih dan menjeda penegakan. Mematikan opsi enable juga menjedanya.
- **Break-glass administrator.** Harus aktif, memegang peran EC Administrator, dan punya password lokal. Akun ini tidak pernah dinonaktifkan oleh sinkronisasi. Penegakan berhenti dengan pesan galat bila akun ini tidak lagi memenuhi syarat.
- **Siapa yang dianggap anggota:** akun aktif bertipe Member. Guest dan akun Microsoft yang dinonaktifkan tidak dianggap anggota.
- **Konflik menghalangi penegakan.** Jika satu identitas Microsoft cocok dengan beberapa akun HCM, atau sebaliknya, proses ditolak sampai konflik diperbaiki. Halaman menampilkan 50 yang pertama.
- **Satu proses sekali jalan.** Preview, aktivasi, atau sinkronisasi baru ditolak selama proses lain masih antre atau berjalan.
- **Mantan karyawan tetap nonaktif.** Orang yang sudah keluar tidak diaktifkan kembali oleh sinkronisasi.
- Client secret disimpan terenkripsi dan tidak pernah ditampilkan lagi. Kosongkan **Client secret value** untuk mempertahankan yang tersimpan. Penyimpanan pertama membutuhkan secret.
- Proses dijalankan oleh queue worker. Jika tidak ada yang terjadi setelah Anda mengantrekan proses, minta administrator memeriksa apakah worker berjalan.
- Perubahan kredensial tercatat di Audit Log. Secret-nya sendiri tidak pernah dicatat.

## Pertanyaan umum

**Seseorang tidak bisa masuk setelah sinkronisasi.** Kemungkinan ia bukan anggota aktif dari group. Tambahkan di Microsoft 365, lalu pilih **Sync now**.

**Bisakah saya membatalkan yang dilakukan sinkronisasi?** Pilih **Pause** untuk menghentikannya. Akun yang sudah dinonaktifkan tetap nonaktif sampai orangnya kembali ke group atau administrator mengaktifkannya lagi.

**Preview tidak kunjung selesai.** Proses menunggu queue worker. Muat ulang setelah semenit, dan lihat **Sync history** untuk pesan galat.

<!-- sources: routes/web.php, routes/console.php, app/Http/Controllers/Microsoft365IdentityController.php, app/Services/Microsoft365/M365DirectorySyncService.php, app/Services/Microsoft365/M365DirectoryClient.php, app/Support/MicrosoftLoginSettings.php, resources/views/admin/microsoft-365.blade.php -->

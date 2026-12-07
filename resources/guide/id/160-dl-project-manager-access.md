---
key: dl-project-manager-access
chapter: delivery
order: 10
title: "Project: Akses Project Manager"
summary: Apa yang bisa dilihat dan diubah Project Manager sebuah delivery project di project-nya sendiri, walaupun role-nya tidak punya menu Project.
requires: [delivery.project]
updated: 2026-12-08
---
Orang yang ber-role `Project Manager` di `Team Members` sebuah project mendapat akses ke project itu di `Delivery` › `Project`, walaupun role-nya di Menu Access tidak memuat menu tersebut. Topik ini menjelaskan cakupan akses itu.

## Siapa yang menggunakan

Project manager delivery project, serta project head dan administrator yang menambahkannya ke `Team Members`.

## Sebelum Anda mulai

- Akses hanya berasal dari `Team Members` project. Orang dengan role project lain seperti `Lead` atau `Co Project Manager` tidak mendapatkannya.
- Bila role Anda di Menu Access sudah memberi `Delivery` › `Project`, tidak ada yang dikurangi: akses ini hanya menambah.

## Langkah demi langkah

### Jadikan seseorang project manager

1. Orang yang boleh mengelola `Team Members` membuka project lalu memilih `Add Team Member`, atau mengubah role baris yang sudah ada.
2. Pilih role `Project Manager` lalu simpan. Biarkan tanggal selesai kosong, atau isi dengan hari terakhir penugasannya. Orang itu bisa membuka project pada pemuatan halaman berikutnya setelah tanggal mulai tiba.

### Bekerja sebagai project manager

1. Buka `Delivery` › `Project`. Tanpa menu itu di role Anda, daftar hanya menampilkan project yang Anda pimpin.
2. Klik sebuah project. Semua bagian ditampilkan.
3. Ubah bagian yang boleh Anda ubah, tercantum di bawah. Bagian yang hanya boleh dilihat tidak menampilkan ikon pensil maupun tombol `Add`.

## Aturan yang perlu diketahui

- Akses hanya berlaku di project tempat Anda menjadi `Project Manager`. Project lain tidak muncul di daftar dan tidak bisa dibuka lewat tautan.
- Project manager yang tersimpan di project lama sebelum ada `Team Members` juga dihitung, kecuali orang itu sudah punya baris lain di `Team Members` project tersebut.
- Hanya lihat: `General Information`, `Delivery Data`, `Delivery Information` (termasuk `Term Of Payment`), `Team Members`, dan `Plan Cost`.
- Lihat dan ubah: `Location Information`, `Project Documents` (termasuk `Create Folder`), `Stakeholders`, `Issues`, `Risks`, `WRICEF`, dan `Project Planning` (phase, activity, impor, dan reset).
- Tidak termasuk: `Add New`, `Import Excel`, `Close Project`, `Reopen Project`, dan `Delete Project`.
- `Export Excel` hanya menawarkan `Project List`, dan filenya hanya berisi project Anda. `Project Revenue` dan `Invoiced Terms of Payment` mencakup semua project, jadi tidak ditawarkan.
- Tab `Issues` dan `Planning` dibatasi dengan cara yang sama: Anda hanya melihat issue dan planning project Anda.
- Akses langsung mengikuti `Team Members`. Bila role diubah atau barisnya dihapus, akses berakhir pada pemuatan halaman berikutnya.
- `Period` baris itu harus sedang berjalan: tanggal mulainya kosong atau hari ini atau sebelumnya, dan tanggal selesainya kosong (`Present`) atau hari ini atau sesudahnya. Akses mulai pada tanggal mulai dan berakhir setelah tanggal selesai.
- Project yang ditutup tetap hanya bisa dibaca oleh siapa pun, termasuk project manager.

## Apa yang terjadi selanjutnya

Perubahan Anda tersimpan ke project seperti perubahan lain dan memperbarui `Last Update`.

## Pertanyaan umum

**Saya project manager tetapi tidak bisa membuka project.** Pastikan Anda ber-role `Project Manager` di `Team Members` project itu. `Co Project Manager` tidak dihitung. Pastikan juga hari ini masih di dalam `Period` baris itu.

**Saya tidak bisa mengubah `Team Members` atau `Plan Cost`.** Memang begitu. Bagian ini hanya bisa dilihat oleh project manager. Hubungi project head.

**Saya tidak bisa mengubah apa pun di project.** Kemungkinan project sudah ditutup. Hanya orang yang role-nya punya `Close / Reopen Project` yang bisa membukanya kembali.

<!-- sources: app/Support/ProjectManagerAccess.php, app/Http/Middleware/CheckMenuAccess.php, app/Http/Middleware/CheckMenuOrProjectOwner.php, app/Http/Middleware/ShareMenuPermissions.php, app/Http/Middleware/EnsureProjectNotClosed.php, app/Http/Controllers/DeliveryProjectController.php (index, export, listableProjectIds), app/Http/Controllers/DeliveryProjectIssueController.php (index), app/Http/Controllers/DeliveryProjectPlanningController.php (index), routes/web.php, resources/views/delivery/project/projects/show.blade.php, resources/views/delivery/project/projects/index.blade.php -->

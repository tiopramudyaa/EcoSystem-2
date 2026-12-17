---
key: mg-menu-management
chapter: management
order: 16
title: Menu Management
summary: Sembunyikan menu dari sidebar atau nonaktifkan sepenuhnya untuk semua orang, lindungi menu penting, dan kelola item menu ESS di satu tempat.
requires: [management.menu-settings]
updated: 2026-12-17
---
`Management` › `Menu Management` memiliki dua tab. `Menu Settings` memungkinkan Anda menyembunyikan menu dari sidebar, atau menonaktifkannya sehingga halaman dan API-nya berhenti berfungsi, untuk seluruh perusahaan. `ESS Settings` adalah halaman untuk item layanan mandiri karyawan, yang tampil sebagai tab kedua. Di sidebar hanya ada satu entri `Menu Management`; tautan `ESS Settings` yang terpisah sudah tidak ada.

## Siapa yang menggunakan

Administrator, dan role mana pun yang diberi menu `Management` › `Menu Management` di Menu Access. Secara bawaan hanya role EC Administrator yang memilikinya. Entri `Menu Management` di sidebar tampil bila Anda boleh membuka minimal satu tab. Akses tetap terpisah per tab: `Menu Settings` membutuhkan `Menu Management`, dan `ESS Settings` membutuhkan `ESS Settings` (atau `Menu Access`). Bila hanya satu tab yang boleh Anda lihat, hanya tab itu yang tampil dan tab lainnya tidak bisa dimuat atau diubah. Alamat lama `ESS Settings` tetap membuka tabnya.

> [!WARNING]
> Pengaturan ini bersifat global dan berlaku untuk semua role. Untuk mengatur siapa yang boleh membuka sebuah halaman, gunakan [[roles-and-menu-access]].

## Sebelum Anda mulai

- Tentukan apakah Anda hanya ingin merapikan sidebar (`Hidden`) atau juga menghentikan orang memakai halamannya (`Disabled`). `Hidden` membiarkan halaman tetap berfungsi bagi yang punya tautan dan akses.
- Siapkan alasannya. Sistem selalu meminta alasan setiap kali Anda menyembunyikan atau menonaktifkan menu.
- Status sebuah grup berlaku untuk semua isinya. Grup yang berisi halaman yang dilindungi tidak bisa disembunyikan atau dinonaktifkan. Lepas dulu perlindungan halaman itu (perlindungan yang terkunci tidak bisa dilepas).

## Langkah demi langkah

1. Buka `Management` › `Menu Management` dan tetap di tab `Menu Settings`.
2. Cari menunya. Ketik sebagian nama atau kode di kotak pencarian (tekan `/` untuk langsung ke kotak itu). Persempit daftar dengan chip status (`All`, `Visible`, `Hidden`, `Disabled`, `Protected`, masing-masing dengan jumlah), daftar `Group`, tombol jenis, dan `Recently changed`. Filter bisa digabung, `Showing X of Y` menghitung yang cocok, `Reset filters` menghapusnya, dan muat ulang tidak menghilangkannya.
3. Menu berada di bawah grup tingkat atasnya. Pilih nama grup untuk membuka atau menutupnya, atau pakai `Expand all` dan `Collapse all`. Grup awalnya tertutup, kecuali yang cocok dengan pencarian atau filter. Grup panjang menampilkan 200 baris, lalu `Show more`.
4. Di baris menu, pilih `Visible`, `Hidden`, atau `Disabled`. Bila baris tidak bisa diubah, tombolnya redup dan tooltip menjelaskan alasannya.
5. Untuk `Hidden` dan `Disabled`, sebuah kotak terbuka. Ketik alasannya. Untuk `Disabled`, kotak itu juga mengingatkan bahwa URL halaman dan API diblokir. Pilih `Apply`. Untuk `Visible`, sebuah kotak meminta konfirmasi; pilih `Show`, tanpa alasan. `Cancel` atau `Esc` membiarkan menu seperti semula.
6. Untuk mengubah beberapa menu, centang kotaknya (mencentang grup mencentang semua isinya) atau pilih `Select all ... matching`. Di bar bagian bawah pilih status, ketik alasan, lalu pilih `Apply`, atau `Cancel` untuk mengosongkan.
7. Untuk melindungi menu, buka menu tiga titik di barisnya lalu pilih `Protect this menu`. Untuk melepas perlindungan, pilih `Remove protection` lalu konfirmasi. Menu yang dilindungi menampilkan ikon gembok.
8. Pilih `History` untuk membuka 50 perubahan terakhir. Pilih `Restore` pada sebuah baris untuk mengembalikan menu itu seperti sebelumnya.
9. Pilih `Clean orphan slugs` untuk menghapus baris status yang menunya sudah tidak ada.

Menu yang termasuk daftar layanan mandiri karyawan menampilkan label `ESS`. Pilih label itu untuk pindah ke tab `ESS Settings`, tempat menu tersebut diatur.

## Aturan yang perlu diketahui

- **Tiga status.** `Visible` (bawaan), `Hidden`, dan `Disabled`. `Hidden` hanya menghapus menu dari sidebar. `Disabled` menghapusnya dari sidebar dan juga memblokir halaman serta API-nya untuk semua orang, apa pun rolenya.
- **Alasan dan konfirmasi.** `Hidden` dan `Disabled` butuh alasan (maksimal 255 karakter) dan konfirmasi. `Visible` butuh konfirmasi tetapi tanpa alasan. Berlaku untuk satu baris, grup, bar massal, dan `Restore`.
- **Menu yang dilindungi.** Menu yang dilindungi tidak pernah bisa disembunyikan atau dinonaktifkan, langsung maupun lewat grupnya. Grup yang berisi menu yang dilindungi juga tidak bisa disembunyikan atau dinonaktifkan, karena sidebar akan menyembunyikan seluruh blok; pesan galatnya menyebut menu yang dilindungi itu. Melindungi menu yang sedang tersembunyi atau nonaktif menampilkannya kembali, begitu juga melindungi halaman di dalam grup yang sudah tersembunyi (grupnya tampil lagi, halaman lain di dalamnya tetap tersembunyi). Beberapa menu (seperti halaman ini dan `Menu Access`) terkunci: perlindungannya tidak bisa dilepas, sehingga jalan kembali selalu terbuka.
- **Apa yang terjadi pada halaman nonaktif.** Orang yang membuka halaman nonaktif dikembalikan ke dashboard dengan pesan "Halaman ini dinonaktifkan." Panggilan ke API-nya mendapat galat dengan pesan yang sama dan status 403.
- **Hanya halaman dengan pemeriksaan menu yang bisa diblokir.** Halaman atau API tanpa pemeriksaan menu (misalnya dashboard, `My Profile`, atau login) tidak bisa dinonaktifkan, walaupun menunya berstatus `Disabled`.
- **Grup menurun ke isinya.** Status sebuah grup berlaku juga untuk semua halaman di dalamnya, kecuali yang dilindungi. Hanya grup dan halaman yang bisa diatur, bukan tombol.
- **Global dan terpisah dari akses.** Status sama untuk semua role. Status ini tidak mengubah akses role maupun penanda `Active` pada menu, yang ditampilkan hanya sebagai informasi.
- **Item ESS.** Item daftar layanan mandiri hanya diubah di tab `ESS Settings`. Jika menu di balik sebuah item ESS disembunyikan atau dinonaktifkan di sini (misalnya lewat grupnya), item itu ikut hilang dari sidebar. `Loans` tidak punya menu di baliknya dan hanya diatur oleh tab `ESS Settings`.
- **Apa yang diizinkan tiap izin.** Diatur di `Menu Access` pada baris `Menu Management`. `View` membuka halaman, menampilkan pohon menu dan `History`. `Edit` mengubah status menu (`Visible`, `Hidden`, `Disabled`), menerapkan status ke banyak menu sekaligus, dan memulihkan baris `History`. `Create` menambah perlindungan pada menu (`Protect this menu`). `Delete` melepas perlindungan (`Remove protection`) dan membersihkan slug yatim (`Clean orphan slugs`). Masing-masing diperiksa di server, jadi orang tanpa izin itu mendapat pesan akses ditolak walaupun memanggil alamatnya langsung. `Edit` saja tidak bisa menambah atau melepas perlindungan.
- **Kontrol yang tidak boleh dipakai dimatikan atau disembunyikan.** Dengan `View` saja, tombol status tampil redup (tooltip menjelaskan alasannya), sedangkan kotak centang, aksi perlindungan, `Restore`, dan `Clean orphan slugs` tidak ditampilkan. Tombol status juga redup untuk menu yang dilindungi dan untuk item yang diatur di tab `ESS Settings`.
- **Memulihkan baris perlindungan.** `Restore` pada baris tentang perlindungan membutuhkan `Edit` dan juga izin sesuai yang dilakukannya: mengembalikan perlindungan membutuhkan `Create`, dan melepasnya lagi membutuhkan `Delete`. Tanpa izin itu tombol `Restore` tidak tampil.
- **Bawaan.** Hanya role EC Administrator yang memiliki keempat izin. Role lain tidak mendapat apa pun sampai Anda mencentangnya di `Menu Access`.
- **Siapa yang boleh mengubah.** Hanya orang dengan menu `Menu Management` dan izin yang sesuai di atas. Sistem memeriksanya di setiap perubahan. Perubahan dibatasi 20 permintaan per menit, dan layar mengirim pilihan yang besar dalam kelompok 100 menu. Menu yang dilindungi dalam perubahan massal dilewati. Selain yang terkunci, menu yang dilindungi secara bawaan adalah `Home`, `My Profile`, dan `Role`.
- **Audit dan pemulihan.** Setiap perubahan dicatat di audit log dan tampil di `History`. `Restore` mengembalikan status atau perlindungan menu seperti sebelumnya. Pemulihan gagal dengan pesan jika menu itu kini dilindungi. Perlindungan menu yang terkunci tidak pernah dilepas, bahkan oleh administrator.

## Apa yang terjadi selanjutnya

Sidebar semua orang diperbarui saat mereka memuat halaman berikutnya. Halaman yang dinonaktifkan langsung berhenti berfungsi. Tidak ada yang dihapus: kembalikan menu ke `Visible` untuk memulihkan semuanya.

## Pertanyaan umum

**Saya menyembunyikan menu tetapi orang masih bisa membukanya.** `Hidden` hanya menghapus entri sidebar. Gunakan `Disabled` untuk memblokir halaman, dan ingat bahwa halaman tanpa pemeriksaan menu tidak bisa diblokir.

**Saya tidak bisa mengubah menu ke Hidden atau Disabled.** Menunya dilindungi, atau alasannya kosong. Perlindungan harus dilepas lebih dulu, dan yang terkunci tidak bisa dilepas.

**Menu yang tidak pernah saya atur ternyata tersembunyi.** Salah satu grupnya disembunyikan atau dinonaktifkan. Ubah grupnya, atau lindungi halamannya.

**Bisakah saya mengunci diri sendiri?** Halaman yang dibutuhkan untuk membatalkan perubahan (`Menu Management`, `Menu Access`, `ESS Settings`) dilindungi dan terkunci, dan grup `Management` yang memuatnya juga tidak bisa disembunyikan atau dinonaktifkan, jadi jalan kembali selalu terbuka. Halaman terlindungi lainnya (seperti `Role`) perlindungannya bisa dilepas oleh orang dengan izin `Delete`; setelah itu grupnya baru bisa disembunyikan.

## Topik terkait

- [[ess-settings]]
- [[roles-and-menu-access]]

<!-- sources: routes/web.php, app/Http/Controllers/Management/MenuSettingsController.php, app/Services/MenuVisibilityService.php, app/Http/Middleware/BlockDisabledMenus.php, resources/views/management/menu-management/index.blade.php, resources/views/management/menu-management/_menu-settings.blade.php, resources/views/partials/sidebar.blade.php -->

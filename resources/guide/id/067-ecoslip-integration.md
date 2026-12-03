---
key: ecoslip-integration
chapter: administration
order: 67
title: EcoSlip Integration
summary: Hubungkan EcoSystem ke EcoSlip, pilih data apa saja yang boleh diterima EcoSlip, dan pantau pengirimannya.
requires: ["@role:EC Administrator"]
updated: 2026-12-03
---
`EcoSlip Integration` mengatur cara EcoSlip membaca data dari EcoSystem. Anda menentukan alamat EcoSlip, secret yang mengamankan koneksi, dan data apa saja yang dibagikan. Setiap data dapat dimatikan sendiri-sendiri.

## Siapa yang menggunakan

Hanya orang dengan Role EC Administrator. Halamannya adalah `Settings` › `EcoSlip Integration`. Role lain tidak melihat tautannya, dan membuka alamatnya langsung menghasilkan pesan "403".

## Sebelum Anda mulai

- Minta `EcoSlip base URL` dari tim EcoSlip. Harus berupa alamat aman (HTTPS) tanpa path, dan mengarah ke alamat publik.
- Siapkan satu token API untuk setiap data dan satu secret webhook minimal 32 karakter. Masukkan nilai yang sama di Pengaturan EcoSlip.

## Langkah demi langkah

1. Buka `Settings` › `EcoSlip Integration`. Bilah judul menampilkan apakah pengiriman aktif dan berapa data yang dibagikan.
2. Periksa `EcoSlip base URL` dan isi `Webhook secret` bila baru pertama kali diatur.
3. Di `Data shared with EcoSlip`, pakai saklar pada setiap baris (`Employee data`, `Attendance`, `Internal timesheets`) untuk membagikan atau berhenti membagikan data itu. Isi `API token` hanya bila ingin mengatur atau menggantinya. Kosongkan untuk tetap memakai yang tersimpan.
4. Nyalakan `Automatic delivery` bila EcoSlip perlu diberi tahu saat data yang dibagikan berubah.
5. Klik `Save changes`.
6. Pakai `Send test webhook` untuk memastikan EcoSlip menerima callback. Pakai `Copy` untuk menyalin alamat callback.

## Aturan yang perlu diketahui

- Hanya Role EC Administrator yang dapat membuka, menyimpan, menguji, atau mengulang kirim. Role lain mendapat "403".
- Data yang dimatikan ditolak untuk EcoSlip dengan pesan "This dataset is turned off in HCM." EcoSlip tetap harus mengirim token yang valid untuk menerima pesan itu; token yang salah mendapat jawaban biasa "Invalid or missing service token."
- Data yang dimatikan juga dilewati oleh pengiriman otomatis, sehingga EcoSlip tidak diberi tahu tentangnya.
- Secara bawaan semua data dibagikan. Pengaturan yang tersimpan sebelum saklar ada tetap membagikan semuanya sampai Anda mengubahnya.
- Nominal payroll, reimbursement, dan cash advance tidak dibagikan ke EcoSlip. Tiga data di atas adalah satu-satunya yang dapat diaktifkan.
- `Automatic delivery` tidak dapat dinyalakan sebelum secret webhook tersimpan.
- Secret webhook minimal 32 karakter. Bila domain diganti, secret tersimpan dibuang kecuali Anda mencentang `Reuse the saved webhook secret when changing the domain`. Token API selalu tetap.
- Setiap penyimpanan membuat versi pengaturan baru. Bila orang lain menyimpan lebih dulu, Anda melihat "Settings were changed. Reload the page and try again." Muat ulang lalu masukkan perubahan Anda lagi.
- Penyimpanan dibatasi 10 kali per menit dan `Send test webhook` 5 kali per menit.
- Setiap penyimpanan dicatat di `Audit Log` beserta alamat, status pengiriman, dan saklar data yang lama dan baru.

## Apa yang terjadi selanjutnya

EcoSlip hanya membaca data yang menyala. Tabel `Delivery history` mencantumkan setiap notifikasi beserta `Status`: `Queued`, `Waiting to retry`, `Accepted by EcoSlip`, `Failed`, atau `Superseded` (diganti karena pengaturan disimpan lagi). Notifikasi yang gagal dicoba lagi otomatis hingga 6 kali. Setelah itu, tombol `Retry` muncul pada barisnya bila `Automatic delivery` aktif.

## Pertanyaan umum

**EcoSlip menyatakan datanya dimatikan.** Nyalakan saklar pada baris data itu lalu klik `Save changes`.

**Apakah mematikan data menghapus sesuatu di EcoSlip?** Tidak. HCM hanya berhenti menyajikan dan mengumumkannya. Data yang sudah dimiliki EcoSlip tetap ada.

**Mengapa `Send test webhook` berwarna abu-abu?** Secret webhook belum tersimpan.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/EcoSlipIntegrationController.php, app/Support/EcoSlipIntegration.php, app/Console/Commands/SyncEcoSlipWebhook.php, resources/views/settings/ecoslip-integration.blade.php, resources/views/settings/index.blade.php -->

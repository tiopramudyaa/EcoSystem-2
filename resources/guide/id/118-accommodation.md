---
key: accommodation
chapter: my-workspace
order: 118
title: Accommodation
summary: Ajukan pesawat, kereta, dan hotel untuk beberapa employee pada ticket support atau project, minta persetujuan, lalu kirim lewat email.
requires: [accommodation]
updated: 2026-12-07
---
`Accommodation` adalah tempat permintaan akomodasi dibuat dan dikirim. Satu permintaan berisi daftar employee, tiap baris berupa pesawat, kereta, atau hotel, untuk ticket support atau project. Anda boleh menyimpannya sebagai draft dulu. Setelah approver setuju, EcoSystem mengirim permintaan itu lewat email, beserta lampirannya, ke alamat yang Anda ketik.

## Siapa yang menggunakan

Siapa pun yang rolenya memegang menu `Accommodation` di Menu Access. Menu ini berdiri sendiri di sidebar.

- Dengan fungsi `Create Accommodation Request`, `Create` tampil dan Anda dapat menyimpan, mengedit, mengajukan, dan menghapus draft.
- Dengan fungsi `Approve or Reject Accommodation Request`, Anda melihat semua permintaan yang sudah diajukan dan dapat menyetujui, menolak, serta mengirim ulang.
- Tanpa keduanya, halaman dapat dibuka tetapi hanya permintaan Anda sendiri yang terlihat.

## Sebelum Anda mulai

- Siapkan alamat penerima, misalnya bagian perjalanan, serta nomor ticket atau project.

## Langkah demi langkah

### Membuat permintaan

1. Buka `Accommodation` di sidebar lalu pilih `Create`.
2. `Request Number`, `Request Date`, `Request By`, dan `Approved By` diisi sistem. `Approved By` kosong sampai ada keputusan.
3. Pilih `Type`. Untuk `Support`, ketik minimal tiga karakter nomor ticket di `Ticket` lalu pilih ticketnya. Untuk `Project`, pilih `Project`.
4. Ketik `Description` singkat, lalu `To`, serta `CC` atau `BCC` bila perlu (beberapa alamat dipisah koma).
5. Isi `Notes` untuk penerima bila ingin, dan `Attachment`.
6. Di tabel `Employees` isi satu baris per employee dan jenisnya: `Employee`, `Start Date`, `Finish Date`, `Leave From`, `Destination`, `Accommodation Type` (`Plane`, `Train`, atau `Hotel`), dan `Notes`. Pakai `Add row` untuk baris lain: baris baru dimulai dengan tanggal, jenis, dan rute dari baris di atasnya, jadi tinggal mengganti employee, dan tombol salin pada baris menggandakannya. Memilih tanggal mulai mengisi `Finish Date` yang wajar (hari yang sama untuk pesawat dan kereta, hari berikutnya untuk hotel); ubah bila perjalanannya berbeda.
7. Pilih `Save as Draft` untuk menyimpannya, atau `Submit Request` untuk langsung mengajukannya.

Permintaan yang diajukan tampil sebagai `Submitted` dan approver mendapat notifikasi. Belum ada email yang dikirim.

### Mengelola draft

Klik sebuah draft di daftar untuk membukanya. Pilih `Edit` untuk mengubahnya (baris dan lampiran dapat berubah), `Submit Request`, atau `Delete Draft`. Di form edit, `Submit Request` menyimpan perubahan lalu mengajukannya sekaligus.

### Menyetujui atau menolak permintaan

1. Klik permintaan berstatus `Submitted` untuk membuka halamannya dan baca detail, catatan, serta lampirannya.
2. Untuk menyetujui, pilih `Approve and Send Email`. Permintaan disetujui dan email dikirim dalam satu langkah.
3. Untuk menolak, pilih `Reject`, tulis alasannya, lalu pilih `Confirm Reject` (`Cancel` untuk membatalkan).

### Berbicara tentang permintaan

Buka permintaan yang bukan draft. Bagian tengah halamannya adalah chat. Pesan Anda di kanan, pesan orang lain di kiri, dan baris abu-abu mencatat apa yang terjadi: diajukan, disetujui, ditolak beserta alasannya, email terkirim atau gagal. Ketik di kotak lalu tekan Enter untuk mengirim, atau Shift+Enter untuk baris baru. Pakai untuk bertanya atau menjelaskan sebelum keputusan, atau menindaklanjuti sesudahnya.

### Membaca daftar

Setiap baris menampilkan `Type`, `Request For` (nomor ticket atau nama project), `Desc`, `Request Number`, `Date` (hari dibuat), `Requestor`, `Approved By`, `Status` (`Draft`, `Submitted`, `Approved`, atau `Rejected`), dan `Email` (`Sent`, `Failed`, atau `Not sent yet`, untuk permintaan yang disetujui). Cari berdasarkan nomor, deskripsi, request for, requestor, atau employee, dan pindah antara `All`, `Draft`, `Submitted`, `Approved`, dan `Rejected` lewat tab, yang menampilkan jumlah permintaan di tiap status. Klik baris untuk membuka permintaan itu di halamannya sendiri, dengan tata letak seperti ticket support: permintaan di kiri (`Back to Accommodation` kembali ke daftar), percakapan di tengah, `Properties` dan `Actions` di kanan.

### Mengirim ulang email yang gagal

Baca dulu alasannya. Jika ada alamat yang salah, perbaiki `Send email to`, `CC`, atau `BCC` di sana, lalu pilih `Resend Email`.

## Aturan yang perlu diketahui

Aturan ini diperiksa di server.

### Siapa boleh apa

- Membuka halaman butuh menu `Accommodation`. Membuat, mengedit, mengajukan draft, dan mencari ticket butuh `Create Accommodation Request`. Menyetujui, menolak, dan melihat permintaan terajukan milik semua orang butuh fungsi approve.
- Draft milik pembuatnya. Orang lain tidak dapat melihat, mengedit, mengajukan, atau menghapusnya, termasuk approver atau administrator di halaman ini.
- Tidak ada yang boleh menyetujui atau menolak permintaannya sendiri, walau memegang fungsi approve.
- Tanpa fungsi approve, Anda hanya melihat permintaan sendiri, dan membuka permintaan atau lampiran orang lain ditolak.
- `Resend Email` untuk pembuat dan approver, dan boleh memperbaiki `Send email to`, `CC`, dan `BCC`. Hal lain pada permintaan yang sudah disetujui tidak dapat diubah.

### Syarat sebuah permintaan

- Wajib: `Type`, `Description`, `To`, `Ticket` (support) atau `Project` (project), dan minimal satu baris, maksimal 30. Draft butuh isian yang sama. `CC`, `BCC`, `Notes`, dan `Attachment` opsional.
- Ticket harus ada dan tidak berstatus `Closed` atau `Cancelled`. Pencarian ticket hanya memakai nomor ticket, butuh tiga karakter, dan menampilkan paling banyak 20 hasil. Project harus ada dan belum ditutup.
- Tiap baris butuh `Employee` aktif, `Destination`, dan `Accommodation Type`. `Start Date` tidak boleh di masa lalu (hari ini boleh). `Leave From` wajib untuk `Plane` dan `Train`, dan tidak dipakai untuk `Hotel`.
- Untuk `Plane` dan `Train`, `Finish Date` boleh sama dengan `Start Date` tetapi tidak boleh lebih awal. Untuk `Hotel`, `Finish Date` harus setelah `Start Date`, jadi menginap minimal satu malam. Pesan galat menyebut barisnya dan menandainya di tabel.
- Hanya malam hotel yang diperiksa tumpang tindih: satu employee tidak boleh punya dua baris hotel dengan malam yang tumpang tindih, dalam satu permintaan maupun dengan permintaan lain yang `Submitted` atau `Approved`. Check-out pada hari menginap lain dimulai tidak masalah. Draft dan permintaan yang ditolak tidak menghalangi. Diperiksa saat diajukan, jadi draft seperti itu dapat disimpan tetapi tidak dapat diajukan.
- `To` harus alamat valid. `CC` dan `BCC` masing-masing boleh sampai 10 alamat valid, huruf kecil, tanpa duplikat, dan `BCC` tidak mengulang `To` atau `CC`.
- `Description` serta tiap `Destination` atau `Leave From` muat 200 karakter, `Notes` 2000, dan catatan baris 500.
- Lampiran: paling banyak 5 berkas, masing-masing sampai 2 MB dan seluruhnya 2,5 MB, dengan jenis di atas. Berkas yang dipertahankan saat mengedit draft ikut dihitung.

### Status

- Permintaan dimulai sebagai `Draft`, atau `Submitted` bila langsung diajukan. Saat diajukan semuanya diperiksa lagi karena draft bisa menunggu berhari-hari.
- Approver memindahkan `Submitted` ke `Approved` atau `Rejected`, dan permintaan yang sudah diputuskan tidak dapat berubah lagi. Penolakan butuh alasan sampai 1000 karakter.
- Permintaan yang sudah diajukan tidak dapat diedit atau dihapus. Untuk mengubahnya, minta approver menolaknya lalu buat yang baru. Permintaan yang ditolak melepaskan malam hotelnya.
- Nomor request diberikan saat permintaan pertama kali disimpan. Nomor naik mulai dari 3000001 dan tidak pernah dipakai ulang.

### Email

- Dikirim hanya saat disetujui, dari mailbox support bersama lewat Microsoft Graph, dan tersimpan di sent items mailbox itu.
- Subjeknya `[Accommodation Request]`, nomor request, dan deskripsi. Isinya detail permintaan, tabel semua baris, catatan, serta siapa pemohon dan yang menyetujui. Penerima `BCC` mendapatnya tanpa terlihat. Lampiran ikut dikirim.
- Jika pengiriman gagal, persetujuan tetap berlaku. Permintaan menampilkan `Failed` beserta alasannya dan menawarkan `Resend Email`, yang hanya bekerja selama statusnya `Failed`, jadi email tidak pernah terkirim dua kali.
- Approver mendapat notifikasi saat permintaan diajukan (kecuali permintaan mereka sendiri). Pembuat mendapat notifikasi keputusan dan hasil emailnya. Menyimpan draft tidak memberi tahu siapa pun.

### Percakapan

- Pembuat dan semua approver dapat membaca dan menulis pada status apa pun kecuali `Draft`. Orang lain ditolak.
- Pesan tidak boleh kosong, maksimal 2000 karakter, dan tidak dapat diedit atau dihapus. Pesan memberi notifikasi ke pihak lain, tidak ke Anda sendiri.
- Baris abu-abu ditulis sistem dan tidak dapat diubah siapa pun.

### Pengaruh ke fitur lain

Tidak ada. Tidak mengubah timesheet, ticket, biaya project, mandays, maupun laporan apa pun.

## Apa yang terjadi selanjutnya

Permintaan yang sudah diputuskan tetap ada di daftar. Setelah penolakan, buat permintaan baru.

## Pertanyaan umum

**Saya tidak melihat `Accommodation` atau `Create`.** Role Anda perlu menu `Accommodation`, serta fungsi `Create Accommodation Request` untuk `Create`. Minta administrator.

**Muncul pesan tanggal tumpang tindih.** Employee itu sudah punya baris hotel pada sebagian malam tersebut, di permintaan ini atau di permintaan yang diajukan atau disetujui.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/AccommodationController.php, app/Services/AccommodationService.php, app/Services/AccommodationMailer.php, app/Models/AccommodationRequest.php, resources/views/accommodation/index.blade.php, resources/views/accommodation/show.blade.php, public/js/accommodation.js, public/js/accommodation-show.js, public/css/accommodation.css -->

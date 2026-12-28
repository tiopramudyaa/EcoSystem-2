---
key: cc-whatsapp-settings
chapter: control-center
order: 28
title: WhatsApp Settings
summary: Hubungkan Fonnte agar grup WhatsApp diberi tahu soal permintaan baru yang menunggu validasi dan balasan email customer, tiap grup dengan customer-nya sendiri.
requires: [control-center.whatsapp]
updated: 2026-12-28
---
WhatsApp Settings menghubungkan EcoSystem ke Fonnte, sebuah gateway WhatsApp. Nomor yang terhubung ke Fonnte menulis ke satu atau beberapa grup, masing-masing dengan customer-nya sendiri, berisi link langsung ke hal yang perlu ditindaklanjuti.

## Siapa yang menggunakan

Administrator, dan role mana pun yang diberi menu `Control Center` › `WhatsApp Settings` di Menu Access. Anggota grup hanya menerima pesan.

## Sebelum Anda mulai

- Buat device di Fonnte dan hubungkan nomor WhatsApp dengan memindai kode QR di sana. Fonnte bukan layanan resmi WhatsApp, jadi pakai nomor khusus.
- Tambahkan nomor itu ke setiap grup penerima, dan siapkan token device. Perlakukan seperti password.
- Membuka link butuh login dengan izin melihat halamannya. Setelah masuk, termasuk kode two-step, Anda langsung berada di halaman itu.

## Langkah demi langkah

Kartu paling atas memuat saklar `Send WhatsApp messages` serta tanda `Token`, `Group`, `Customers`, dan `Message`.

1. Buka `Control Center` › `WhatsApp Settings`.
2. Di `Fonnte connection`, tempel token ke `Fonnte token` lalu pilih `Save settings` pada bar di bawah. Device yang berfungsi menampilkan `Device connected`, beserta nomor, paket, kuota, dan tanggal kedaluwarsa.
3. Di `Groups and customers`, pilih `Add group`, lalu `Choose from my groups`. Bila grupnya tidak ada, pilih `Sync from WhatsApp` satu kali, atau `Enter the group ID manually`.
4. Di bawah `Customers for this group`, pilih `Only these customers` atau `All customers except these`, lalu centang customer-nya. Label seperti `+6 end customers` menunjukkan jumlah yang ikut.
5. Di `Messages this group receives`, centang `New requests`, `Customer replies`, atau keduanya. Agar hanya diberi tahu soal email baru, hilangkan centang `Customer replies`.
6. Di `Message used by this group`, pilih `Standard` (pesan `New ticket` dan `Customer reply`) atau `Caption Sinergi`.
7. Untuk ikut mengirim gambar email, centang `Attach a summary image of the email`. `Preview` menampilkan contoh.
8. Ulangi untuk setiap grup. `Who gets what` menunjukkan apa yang diterima tiap grup.
9. Di `Messages`, ubah `New ticket`, `Customer reply`, dan `Caption Sinergi`. Tersedia `Emoji`, `Insert {link}`, `Insert {ticket_number}`, `Insert {sinergi_link}`, `Insert {subject}`, `Reset to default`, dan `Preview`. Untuk mengirim link Freshdesk Sinergi sebagai pengganti link EcoSystem, taruh `{sinergi_link}` di tempat `{link}`.
10. Bila perlu, di `Admin group (optional)`, pilih atau ketik grup khusus administrator; tombol tempat sampah menghapusnya.
11. Pilih `Save settings`, lalu `Send test` pada tiap grup, termasuk grup admin, dan periksa.
12. Nyalakan `Send WhatsApp messages` lalu pilih `Save settings` sekali lagi.

Contoh, grup A dan B masing-masing satu customer dengan `Only these customers`, dan grup C memakai `All customers except these` dengan keduanya dicentang. `Tick customers of other groups` mencentangkannya untuk Anda.

Tidak ada yang berubah sampai Anda memilih `Save settings`; `Discard` membatalkan perubahan. `Recent messages` menampilkan 20 pesan terakhir ditambah yang `Failed`, dengan `Open`, `Refresh`, `Retry`, dan bila ada yang gagal, `Retry all failed`.

## Rincian permintaan di pesan

Selain `{link}` dan `{ticket_number}`, pesan bisa memakai `{subject}`, `{customer}`, `{sender}` dan `{received_at}`. Baris yang nilainya kosong tidak ikut dikirim. Judul dan nama pengirim terbaca oleh semua anggota grup dan dipotong pada 150 karakter (judul di `Caption Sinergi` pada 300). Untuk pesan teks saja, hilangkan centang `Attach a summary image of the email` pada grup.

## Apa yang terjadi selanjutnya

EcoSystem memeriksa kira-kira satu menit sekali dan mengirim pesan ke setiap grup yang cocok, untuk jenis yang dicentang grup itu:

- Permintaan baru yang menunggu di `Ticket Validation`. Bila pesannya memuat `{link}`, link membuka permintaan itu.
- Balasan email dari customer pada tiket yang sudah ada. Bila pesannya memuat `{link}`, link membuka tiket itu.

Link dikirim tanpa kartu pratinjau, jadi pesan tidak menampilkan logo atau judul halaman, hanya teks dan link yang bisa diklik.

Penyimpanan pengaturan, pesan tes, dan retry tercatat di `Audit Log` pada modul `WhatsApp Settings`. Token tidak pernah dicatat.

## Aturan yang perlu diketahui

**Pengaturan**

- Tidak ada yang dikirim selama saklar mati. Saklar hanya bisa dinyalakan bila ada token, minimal satu grup, dan customer sudah diatur di setiap grup. Kedua pesan harus berisi teks (`{link}`, `{ticket_number}`, dan `{sinergi_link}` opsional, jadi pesan boleh dikirim tanpa link).
- Maksimal 20 grup, tiap grup didaftarkan sekali. ID grup berakhiran `@g.us`.
- Tiap pesan maksimal 2000 karakter, termasuk baris baru dan emoji. Sebagian emoji dihitung lebih dari satu.
- Token maksimal 200 karakter, disimpan terenkripsi, dan tidak pernah ditampilkan lagi. Kosongkan kolomnya untuk mempertahankan. Matikan integrasi sebelum memakai `Remove token`.

- `{ticket_number}` menjadi nomor tiket customer, misalnya `35640`. Nomor dibaca dari judul email lebih dulu (`[#35640]` atau `#35640`), lalu dari isi email (baris seperti `35640:2955722`, yaitu angka sebelum titik dua). Jika keduanya tidak memuat nomor, seluruh baris yang berisi `{ticket_number}` tidak ikut dikirim. Pesan uji memakai nomor contoh 35640.
- `{subject}` menjadi judul tiket (subject email) dalam satu baris, maksimal 150 karakter (300 di `Caption Sinergi`), dengan nilai di dekat kata seperti password disamarkan. Bila tidak ada judul, seluruh baris yang berisi `{subject}` tidak ikut dikirim. Pesan uji memakai judul contoh.
- `Caption Sinergi` adalah satu pesan untuk permintaan baru maupun balasan customer, hanya dipakai grup yang memilihnya di `Message used by this group`. Awalnya berisi `Dear Tim AMS,`, permintaan mengecek dan menindaklanjuti tiket, baris `{subject}`, baris `{sinergi_link}`, dan ucapan terima kasih. Ubah di `Messages` lalu simpan; tidak boleh kosong dan batasnya sama, 2000 karakter. Grup lain tetap memakai `New ticket` dan `Customer reply`, begitu juga grup yang disimpan sebelum pilihan ini ada. `Send test` mengirim caption itu satu kali untuk grup seperti itu.
- `{sinergi_link}` menjadi `sinergilestari.freshdesk.com/a/tickets/` diikuti nomor tiket tersebut, hanya bila customer atau end customer-nya Sinergi (kode customer `SML`) atau salah satu end customer-nya. Untuk customer lain, atau bila nomornya tidak ditemukan, isinya menjadi link EcoSystem; bila pesan juga memuat `{link}`, baris berisi `{sinergi_link}` tidak ikut dikirim. `Preview` dan `Send test` selalu menampilkan bentuk Sinergi. Membuka link itu butuh akun Freshdesk.

**Kejadian yang dikirim**

- Tiap grup memilih jenisnya di `Messages this group receives`: `New requests` (permintaan yang menunggu di `Ticket Validation`, dari email atau dari portal) dan `Customer replies`. Keduanya tercentang untuk grup baru dan untuk grup yang disimpan sebelum pilihan ini ada. Minimal satu jenis harus tetap tercentang. Jenis yang tidak dicentang tidak pernah diantrekan untuk grup itu, dan pesan jenis itu yang sudah menunggu berstatus `Skipped` setelah Anda menyimpan.
- `Only these customers` butuh minimal satu customer. Kejadian dihitung bila customer atau end customer-nya dicentang, atau merupakan end customer dari yang dicentang.
- `All customers except these` mengambil semua selebihnya, termasuk customer baru dan permintaan tanpa customer. Bila tidak ada yang dicentang, grup menerima semuanya.
- Satu kejadian dikirim sekali ke setiap grup yang cocok. Bila tidak ada yang cocok, tidak dikirim.
- Hanya kejadian setelah integrasi menyala, atau setelah grup atau customer baru disimpan, yang dikirim.
- Kejadian berumur lebih dari 24 jam (menurut tanggal email atau permintaan) tidak pernah diambil, sehingga impor, perubahan parent customer, atau server yang lama mati tidak mengirim pesan lama.
- Balasan email dihitung hanya bila pengirimnya dikenali sebagai customer lewat email perusahaan, akun login, email contact, atau domain email. Balasan portal tanpa email, balasan tim Anda, internal note, email pertama tiket yang disetujui, dan tiket terhapus tidak mengirim apa pun.
- Aturan grup diperiksa lagi saat mengirim, juga setelah `Retry`. Pesan yang tidak lagi dicakup, grupnya dihapus, atau permintaannya sudah disetujui atau ditolak berstatus `Skipped`.
- Pesan yang menunggu sejak sebelum integrasi dimatikan dilewati saat dinyalakan lagi.

**Gambar ringkasan**

- Mati di tiap grup sampai dicentang. Isinya subjek, pengirim, tanggal, Cc, customer, dan sekitar 24 baris teks email, tanpa lampiran atau gambar.
- Bila kutipan pesan lama dikenali dan ada teks di atasnya, sisanya dibuang, sehingga email terusan dengan catatan hanya menampilkan catatannya.
- Nilai di dekat kata seperti password, PW, kata sandi, PIN, OTP, token, atau API key disamarkan, kadang ikut menyembunyikan kata biasa. Penyamaran bukan jaminan. Seluruh grup bisa membaca gambar tanpa login dan isinya melewati Fonnte, jadi jangan centang untuk grup yang tidak boleh membaca emailnya.
- Butuh paket Fonnte Super, Advanced, atau Ultra. Bila gambar tidak bisa dibuat atau pengiriman gagal dua kali, teks dikirim tanpa gambar dan kolom `Note` menjelaskannya.

**Pengiriman dan peringatan**

- Pesan yang ditolak dicoba lagi setelah 1, 5, 15, dan 60 menit, lalu tiap 2 jam. Setelah percobaan kelima belas (sekitar 21 jam) statusnya `Failed`.
- `Retry` dan `Retry all failed` hanya bekerja saat integrasi menyala, juga untuk pesan lama. `Retry all failed` bertanya dulu dan tidak mengikutkan peringatan admin dan yang `Interrupted while sending`, yang dicoba satu per satu. Daftar menampilkan paling banyak 200 pesan gagal. Sekitar 20 dikirim per menit.
- Setiap EC Administrator diberi tahu di lonceng (dan push, bila aktif) saat sebuah pesan sudah gagal tiga kali dan masih menunggu, saat sebuah pesan berhenti dicoba (masing-masing paling banyak tiap 6 jam), saat token tersimpan tidak bisa dibaca (sekali sehari), dan soal masa aktif di bawah.
- Grup admin, bila diisi, juga menerima peringatan ini dalam bahasa Indonesia, kecuali soal token. Pesannya lewat device Fonnte yang sama, jadi saat gangguan baru sampai setelah pulih, hanya yang terbaru tiap jenis; lonceng tidak menunggu. Di `Recent messages` tampil sebagai `Admin alert`. Grup admin yang gagal tidak memunculkan peringatan sendiri, jadi periksa dengan `Send test`.
- Sehari sebelum paket Fonnte berakhir, satu pengingat dikirim, diperiksa tiap jam mulai 08:00. Bila hari itu terlewat, dikirim pada hari berakhirnya. Setelah lewat, satu pesan lagi memberitahukannya. Tidak ada pemeriksaan selama integrasi mati.
- `Sent` berarti Fonnte menerima pesannya, bukan bukti WhatsApp menyampaikannya.
- `Send test` mengirim pesan tersimpan untuk jenis yang diterima grup itu (satu atau dua) berawalan `[TEST]` dengan link contoh (grup admin menerima satu pesan tetap), juga saat integrasi mati. Simpan perubahan dulu. `Send test` dibatasi 5 kali per menit untuk setiap orang; lebih dari itu Anda kembali ke halaman dengan pesan untuk menunggu. `Sync from WhatsApp` (6 per menit) dan cek koneksi (20 per menit) punya batas masing-masing, jadi satu tidak menghabiskan jatah yang lain.
- Link diawali alamat aplikasi di server (`APP_URL`). Halaman memberi peringatan bila alamat itu hanya bisa dibuka di server itu sendiri.
- Tugas terjadwal `whatsapp:notify-helpdesk` muncul di `Control Center` › `Schedule Monitor` sebagai `WhatsApp Helpdesk Messages`, yang memberi tahu administrator setelah 15 menit tidak berjalan. Pemeriksaan masa aktif tampil sebagai `WhatsApp Package Expiry Check`. Bila seluruh scheduler mati, peringatan tidak mungkin dikirim.

## Pertanyaan umum

**Tidak ada pesan yang masuk.** Pastikan saklar menyala dan halaman menampilkan `Device connected`, baca catatan di `Recent messages`, lalu periksa `Who gets what` dan tugas terjadwalnya.

**Statusnya `Failed` dengan `Interrupted while sending`.** Server berhenti di tengah pengiriman. Lihat grup dulu, lalu pilih `Retry` hanya bila pesannya belum ada.

<!-- sources: routes/web.php, routes/console.php, app/Http/Controllers/WhatsappSettingsController.php, app/Services/Whatsapp/HelpdeskWhatsappService.php, app/Services/Whatsapp/AdminAlert.php, app/Services/Whatsapp/AccountExpiryReminder.php, app/Services/Whatsapp/EmailCard.php, app/Services/Whatsapp/FonnteClient.php, app/Support/FonnteSettings.php, resources/views/admin/whatsapp-settings.blade.php -->

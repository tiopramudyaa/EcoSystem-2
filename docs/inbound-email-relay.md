# Relay Email ke Ticket Validation (`POST` / `GET /api/inbound/email`)

## Latar belakang

Email customer biasanya diambil dari inbox `support@eclectic.co.id` lewat Microsoft Graph (`EmailController@processInbox`). Ada customer yang hanya bisa mengirim email ke domainnya sendiri, sehingga permintaannya masuk ke mailbox konsultan di tenant customer (contoh: `agustinus.adi@sinergilestari.id`). App Graph kita tidak bisa membaca mailbox di tenant lain.

Endpoint ini menerima subject, body, lampiran, dan gambar inline email dari luar (Postman, Power Automate, Apps Script) lalu membuatnya menjadi request di **Ticket Validation**, dengan aturan yang sama seperti inbox support@.

## Alur

```
Mailbox lain (Outlook / Gmail)
   -> kurir (Postman manual / Power Automate / Apps Script)
   -> POST /api/inbound/email  (header X-Api-Key)
   -> InboundEmailController
        1. cek API key (CheckInboundEmailApiKey) dan allowlist mailbox
        2. periksa bentuk attachments (InboundEmailAttachments::parse)
        3. lewati pengirim sistem (postmaster, mailer-daemon)
        4. bila INBOUND_EMAIL_DEDUP=true: kunci per internet_message_id (Cache::lock), lalu dedup
        5. bila INBOUND_EMAIL_DEDUP=true: balasan untuk tiket yang sudah ada -> dilaporkan, tidak disimpan
        6. cari customer (EmailCustomerResolver, sama dengan processInbox)
        7. StagingTicketService::createFromEmail(... skip_greeting = true)
        8. simpan gambar inline (cid: diganti /storage/...) dan lampiran
           (staging_attachments)
   -> muncul di Ticket Validation (channel Email)
```

## Setup server

Tambahkan di `.env` server, lalu `php artisan config:cache` (atau `config:clear`) dan restart `schedule:work` / queue worker bila ada:

```
INBOUND_EMAIL_API_KEY=<php -r "echo bin2hex(random_bytes(32));">
INBOUND_EMAIL_MAILBOXES=agustinus.adi@sinergilestari.id
INBOUND_EMAIL_DEDUP=false
```

- `INBOUND_EMAIL_API_KEY` kosong berarti endpoint menolak semua request (401).
- `INBOUND_EMAIL_MAILBOXES` kosong berarti semua mailbox diterima. Di server sebaiknya selalu diisi.
- Kunci hanya dibaca dari header `X-Api-Key`, tidak dari query string.
- `INBOUND_EMAIL_DEDUP` (default `false`): penghadang duplikat. Sementara mati karena email uji Pak Adi terbatas dan perlu bisa dikirim ulang. Saat mati, setiap request menjadi staging baru: cek Message-ID, cek balasan tiket (`existing_ticket`), dan penggabungan thread (`merged`) semuanya dilewati, dan `internet_message_id` boleh kosong. Nyalakan (`true`) saat flow live, lalu perbarui aturan duplikat di topik User Guide `Ticket Validation`.
- Rate limit 60 request per menit.

## Tes lewat Postman (untuk Pak Adi)

1. Method **POST**, URL `https://<server-ecosystem>/api/inbound/email`.
2. Headers:
   - `X-Api-Key`: kunci dari admin EcoSystem (dikirim lewat jalur aman, bukan chat grup)
   - `Accept`: `application/json`
3. Body, pilih **raw** lalu **JSON**:

```json
{
  "mailbox": "agustinus.adi@sinergilestari.id",
  "from_email": "nama.user@sinergilestari.id",
  "from_name": "Nama User",
  "subject": "Subject email customer",
  "body_text": "Isi email customer",
  "sent_at": "2026-12-04T09:15:00+07:00",
  "internet_message_id": "<id-unik-001@sinergilestari.id>"
}
```

4. **Send**. Hasil `201` dengan `"status": "created"` berarti sudah masuk Ticket Validation.

Tes lewat URL di browser tidak bisa: browser tidak mengirim header `X-Api-Key`, jadi selalu ditolak (401).

### Lewat GET (alternatif)

GET disediakan untuk alat yang hanya bisa mengirim GET. POST tetap jalur utama. Semua field dikirim sebagai query string, kunci **tetap di header** `X-Api-Key`:

```
GET https://<server-ecosystem>/api/inbound/email?mailbox=agustinus.adi%40sinergilestari.id&from_email=nama.user%40sinergilestari.id&subject=Subject%20email&body_text=Isi%20email&sent_at=2026-12-04T09%3A15%3A00%2B07%3A00&internet_message_id=%3Cid-unik-001%40sinergilestari.id%3E
```

Di Postman cukup isi tab **Params**; Postman meng-encode nilainya otomatis.

Aturan tambahan khusus GET:
- Hanya `body_text`, maksimal 4000 karakter. `body_html` dan `attachments` ditolak (422). Email HTML, panjang, atau berlampiran harus lewat POST.
- Isi query string tercatat di access log server dan proxy, dan dipindai WAF (nilai yang mirip pola serangan dicatat ke log Security Center). Jangan kirim email yang berisi kredensial atau data sensitif lewat GET.
- HEAD ditolak (405) supaya tidak membuat data.

### Field

| Field | Wajib | Keterangan |
|---|---|---|
| `from_email` | Ya | Email customer pengirim asli. Harus dikenali sebagai customer (email customer, akun login, contact person, atau domain customer). |
| `body_text` / `body_html` | Salah satu | `body_html` dipakai bila ada; `body_text` diubah ke HTML sederhana. Kutipan email lama dibuang dengan aturan yang sama seperti inbox support@. |
| `subject` | Tidak | Kosong menjadi `(no subject)`. Maksimal 1000 karakter. |
| `from_name` | Tidak | Nama pengirim. |
| `mailbox` | Ya bila allowlist diisi | Mailbox yang menerima email. |
| `sent_at` | Disarankan | Waktu customer mengirim email (ISO 8601). Menjadi awal SLA. Kosong berarti waktu request; waktu di masa depan diganti waktu sekarang. |
| `internet_message_id` | Ya bila `INBOUND_EMAIL_DEDUP=true` | Header Message-ID (bentuk `<...@domain>`). Kunci anti-duplikat bila dedup aktif: ID yang sudah pernah masuk dijawab `duplicate`, apa pun status request-nya. Pakai token **Internet Message Id**, bukan **Message Id** (`AAMk...`): Message Id adalah ID item Outlook yang berubah bila email dipindah folder. |
| `attachments` | Tidak | Array lampiran, bentuk sama dengan output trigger Outlook: `name`, `contentType`, `contentBytes` (base64), `isInline`, `contentId`. Boleh juga string JSON. Lihat *Lampiran dan gambar inline*. |
| `conversation_id` | Tidak | ID thread. Bila dedup aktif, email kedua di thread yang sama saat request pertama masih pending tidak membuat request baru (`merged`). |
| `in_reply_to` | Tidak | Header In-Reply-To. Bila dedup aktif, dipakai untuk mengenali balasan tiket yang sudah ada. |
| `cc` | Tidak | String `"a@x.com; b@y.com"` atau array. |

### Jawaban

| HTTP | `status` | Arti |
|---|---|---|
| 201 | `created` | Request baru dibuat (`staging_id`, `customer_id`, `customer`, `attachments` = jumlah lampiran tersimpan, `inline_images` = jumlah gambar inline, `skipped_attachments` = berkas yang dilewati beserta alasannya). |
| 200 | `merged` | Hanya bila dedup aktif. Thread yang sama sudah punya request pending. |
| 200 | `duplicate` | Hanya bila dedup aktif. `internet_message_id` sudah pernah masuk (`staging_id` atau `ticket_id`), atau sedang diproses request lain yang datang bersamaan (`in_progress: true`). |
| 200 | `existing_ticket` | Hanya bila dedup aktif. Balasan untuk tiket yang sudah ada. Belum disimpan (lihat batasan). |
| 200 | `accommodation_reply` | Balasan atas email Accommodation (ada kode `RA-nomor`, atau `ACC-nomor` pada email lama, dan pengirimnya orang di permintaan itu). Masuk ke chat permintaan (`accommodation_request_id`, `request_number`), tidak menjadi request baru. Berlaku juga saat dedup mati. |
| 200 | `ignored_unknown_sender` | Pengirim tidak dikenali sebagai customer. |
| 200 | `ignored_system_sender` | Pengirim postmaster / mailer-daemon. |
| 401 | | API key salah atau tidak ada. |
| 403 | | Mailbox tidak ada di `INBOUND_EMAIL_MAILBOXES`. |
| 422 | | Validasi gagal (field wajib kosong, format email salah, `attachments` bukan array, lebih dari 50 lampiran). |

Hasil yang sengaja dilewati tetap 200 supaya Power Automate tidak mengulang (retry).

### Lampiran dan gambar inline

- Gambar inline: berkas yang `contentId`-nya dirujuk body (`src="cid:..."`) disimpan di disk public (`staging-inline-images/{staging_id}/`), lalu `cid:` di body diganti `/storage/...`. Polanya sama dengan gambar inline inbox support@. Berkas bertanda inline yang tidak dirujuk body diperlakukan sebagai lampiran biasa.
- Lampiran biasa: disimpan di `staging-attachments/{staging_id}/` dan tabel `staging_attachments`, tampil di blok **Attachments** modal validasi, lalu dipindah ke `ticket_attachment` saat approve (jalur yang sama dengan upload JARVIES).
- Nama berkas di disk selalu acak. Ekstensi hanya dipertahankan untuk daftar aman (gambar, pdf, office, txt/csv/log, zip/rar/7z, eml/msg, video/audio umum); lainnya, misalnya `.php`, `.html`, `.svg`, disimpan sebagai `.bin`. Nama asli tetap dipakai saat diunduh.
- Berkas dilewati (dilaporkan di `skipped_attachments`, request tetap dibuat) bila: tanpa `contentBytes` (`no_content`, misalnya email yang dilampirkan sebagai item), base64 rusak (`invalid_base64`), atau lebih dari 25 MB (`too_large`).
- Lampiran hanya disimpan untuk request baru (`created`). Email `merged` / `duplicate` tidak menyimpan berkas.
- Ukuran request: base64 memperbesar berkas sekitar 33%. Pastikan `post_max_size` PHP dan `client_max_body_size` nginx di server cukup besar (misalnya 64M). Bila terlalu kecil, server menolak dengan 413 dan Power Automate mengulang tanpa hasil.

## Flow Power Automate

Nama flow: `EcoSystem - Inbound Email Relay`. Bentuknya dua kotak: trigger Outlook, lalu action HTTP.

### 0. Cek lisensi dulu

Action **HTTP** adalah konektor **Premium**. Flow EcoSystem yang lain sengaja dibuat tanpa action ini (lihat `docs/power-automate/README.md`). Cara cek: buat flow, tambahkan action **HTTP**, simpan, lalu jalankan sekali. Kalau flow menolak disimpan, berhenti dengan pesan lisensi, atau di-suspend, akun koneksi belum punya lisensi Premium. Dalam kasus itu jalur ini perlu diganti (perlu perubahan di EcoSystem), jangan dipaksakan.

### 1. Pilih trigger

Mailbox konsultan menerima banyak email, termasuk email internal sesama karyawan customer. Karena semua alamat di domain customer dikenali sebagai customer, **trigger yang meneruskan semua email baru akan membuat request untuk setiap email**. Pilih salah satu:

| Trigger (Office 365 Outlook) | Kapan dipakai |
|---|---|
| **When an email is flagged** (disarankan untuk Pak Adi) | Konsultan menandai (flag) email yang memang permintaan support. Hanya email itu yang diteruskan. |
| **When a new email arrives (V3)** dengan filter | Untuk demo, atau bila semua email dari pengirim tertentu memang permintaan support. Isi **From** dengan alamat pengirim tes dan **Folder** = `Inbox`. |

Pengaturan trigger lainnya: **Include Attachments** = `Yes` (wajib agar lampiran dan gambar inline ikut terkirim; tanpa ini gambar di body tampil rusak), **Only with Attachments** = `No`, **Importance** = `Any`.

### 2. Action HTTP

| Field | Isi |
|---|---|
| Method | `POST` |
| URI | `https://eco.eclectic.web.id/api/inbound/email` |
| Headers | `X-Api-Key` = API key server; `Content-Type` = `application/json`; `Accept` = `application/json` |
| Body | lihat di bawah |

Body (tulis sebagai JSON; nilai `@{...}` bisa dimasukkan lewat **Expression** atau dipilih dari **Dynamic content** trigger):

```json
{
  "mailbox": "alamat.mailbox.ini@domain",
  "from_email": "@{triggerOutputs()?['body/from']}",
  "subject": "@{triggerOutputs()?['body/subject']}",
  "body_html": "@{triggerOutputs()?['body/body']}",
  "cc": "@{triggerOutputs()?['body/ccRecipients']}",
  "sent_at": "@{triggerOutputs()?['body/receivedDateTime']}",
  "internet_message_id": "@{triggerOutputs()?['body/internetMessageId']}",
  "conversation_id": "@{triggerOutputs()?['body/conversationId']}",
  "attachments": @{triggerOutputs()?['body/attachments']}
}
```

| Field API | Dynamic content trigger |
|---|---|
| `from_email` | From |
| `subject` | Subject |
| `body_html` | Body |
| `cc` | CC |
| `sent_at` | Received Time |
| `internet_message_id` | Internet Message Id |
| `conversation_id` | Conversation Id |
| `attachments` | Attachments (ekspresi, tanpa tanda kutip) |

- `mailbox` diketik manual dan harus ada di `INBOUND_EMAIL_MAILBOXES` server.
- `attachments` ditulis **tanpa tanda kutip** supaya terkirim sebagai array. Bila terlanjur memakai tanda kutip, EcoSystem tetap menerimanya sebagai string JSON.
- `internet_message_id` tetap diisi (wajib begitu dedup dinyalakan) dan harus token **Internet Message Id**, bukan **Message Id**.
- Trigger Outlook tidak memberi nama pengirim terpisah, jadi `from_name` tidak diisi; EcoSystem memakai alamat email sebagai nama.
- Body email HTML berisi tanda kutip. Uji sekali dengan email yang mengandung tanda kutip dan baris baru, lalu pastikan jawabannya bukan 422 atau 400.
- Retry bawaan action HTTP cukup: EcoSystem menjawab 200 untuk email yang sengaja dilewati. Selama `INBOUND_EMAIL_DEDUP=false`, retry yang berhasil sampai ke server membuat request ganda; begitu dedup dinyalakan, email yang sama tidak dibuat dua kali (`duplicate`), termasuk bila dua request kembar datang bersamaan.

### 3. Uji

1. Save, lalu **Test** › **Manually**.
2. Kirim email dari alamat yang dikenali sebagai customer ke mailbox tersebut (dan flag emailnya bila memakai trigger flag).
3. Buka run di **Run history**, buka action HTTP, lihat **Outputs**: `statusCode` 201 dengan `"status": "created"`.
4. Cek Ticket Validation, lalu reject request tes.

### Untuk mailbox Pak Adi

Ada dua tempat flow bisa dibuat:

1. **Di tenant customer, oleh Pak Adi sendiri.** Langkahnya sama persis. Syaratnya, akun Pak Adi di tenant itu punya lisensi Premium.
2. **Di tenant Eclectic,** dengan koneksi Office 365 Outlook yang login sebagai `agustinus.adi@sinergilestari.id`. Syaratnya, tenant customer mengizinkan akun itu memberi consent ke konektor Power Automate dari tenant lain. Koneksi putus bila password berubah atau terkena kebijakan MFA/Conditional Access customer.

## Batasan (belum dikerjakan)

1. **Balasan customer tidak disambungkan ke tiket.** Balasan untuk tiket yang sudah ada hanya dijawab `existing_ticket`. Email kedua di thread yang masih pending dijawab `merged` dan isinya (termasuk lampiran) tidak disimpan.
2. **Greeting otomatis tidak dikirim** untuk request dari jalur ini (email tidak ada di mailbox support@, flow tidak bisa membalas ke thread-nya).
3. **Notifikasi approve/reject tetap dikirim dari support@ ke customer.** Perlu dipastikan customer bisa menerima email dari luar domainnya.
4. **Berkas request yang di-reject tidak dihapus otomatis** dari `staging-attachments/` dan `staging-inline-images/` (sama dengan upload JARVIES).

Lampiran dan gambar inline sudah didukung sejak 2026-12-04. Topik User Guide `Ticket Validation` sudah memuat aturan jalur ini.

## Berkas

- `app/Http/Controllers/InboundEmailController.php`
- `app/Http/Middleware/CheckInboundEmailApiKey.php` (alias `inbound_email.api_key`)
- `app/Support/EmailCustomerResolver.php` (dipakai juga oleh `processInbox`)
- `app/Support/InboundEmailAttachments.php` (baca, periksa, dan simpan lampiran / gambar inline)
- `app/Models/StagingAttachment.php` (`public_url` untuk tautan lampiran di modal validasi)
- `app/Services/StagingTicketService.php` (`createFromEmail` menerima `skip_greeting`)
- `routes/api.php`, `config/services.php` (`services.inbound_email`), `.env.example`
- `tests/Unit/InboundEmailEndpointTest.php`, `tests/Unit/InboundEmailAttachmentsTest.php`

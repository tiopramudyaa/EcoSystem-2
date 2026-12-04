# Relay Email ke Ticket Validation (`POST` / `GET /api/inbound/email`)

## Latar belakang

Email customer biasanya diambil dari inbox `support@eclectic.co.id` lewat Microsoft Graph (`EmailController@processInbox`). Ada customer yang hanya bisa mengirim email ke domainnya sendiri, sehingga permintaannya masuk ke mailbox konsultan di tenant customer (contoh: `agustinus.adi@sinergilestari.id`). App Graph kita tidak bisa membaca mailbox di tenant lain.

Endpoint ini menerima subject dan body email dari luar (Postman, Power Automate, Apps Script) lalu membuatnya menjadi request di **Ticket Validation**, dengan aturan yang sama seperti inbox support@.

## Alur

```
Mailbox lain (Outlook / Gmail)
   -> kurir (Postman manual / Power Automate / Apps Script)
   -> POST /api/inbound/email  (header X-Api-Key)
   -> InboundEmailController
        1. cek API key (CheckInboundEmailApiKey) dan allowlist mailbox
        2. lewati pengirim sistem (postmaster, mailer-daemon)
        3. dedup via internet_message_id
        4. balasan untuk tiket yang sudah ada -> dilaporkan, tidak disimpan
        5. cari customer (EmailCustomerResolver, sama dengan processInbox)
        6. StagingTicketService::createFromEmail(... skip_greeting = true)
   -> muncul di Ticket Validation (channel Email)
```

## Setup server

Tambahkan di `.env` server, lalu `php artisan config:cache` (atau `config:clear`) dan restart `schedule:work` / queue worker bila ada:

```
INBOUND_EMAIL_API_KEY=<php -r "echo bin2hex(random_bytes(32));">
INBOUND_EMAIL_MAILBOXES=agustinus.adi@sinergilestari.id
```

- `INBOUND_EMAIL_API_KEY` kosong berarti endpoint menolak semua request (401).
- `INBOUND_EMAIL_MAILBOXES` kosong berarti semua mailbox diterima. Di server sebaiknya selalu diisi.
- Kunci hanya dibaca dari header `X-Api-Key`, tidak dari query string.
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
- `internet_message_id` **wajib**. GET bisa diulang otomatis oleh proxy atau alat lain; tanpa ID ini request bisa dobel.
- Hanya `body_text`, maksimal 4000 karakter. `body_html` ditolak (422). Email HTML atau panjang harus lewat POST.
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
| `internet_message_id` | Disarankan | Header Message-ID. Untuk mencegah dobel. Tanpa ini, setiap kirim membuat request baru. |
| `conversation_id` | Tidak | ID thread. Email kedua di thread yang sama saat request pertama masih pending tidak membuat request baru (`merged`). |
| `in_reply_to` | Tidak | Header In-Reply-To. Dipakai untuk mengenali balasan tiket yang sudah ada. |
| `cc` | Tidak | String `"a@x.com; b@y.com"` atau array. |

### Jawaban

| HTTP | `status` | Arti |
|---|---|---|
| 201 | `created` | Request baru dibuat (`staging_id`, `customer_id`, `customer`). |
| 200 | `merged` | Thread yang sama sudah punya request pending. |
| 200 | `duplicate` | `internet_message_id` sudah pernah masuk. |
| 200 | `existing_ticket` | Balasan untuk tiket yang sudah ada. Belum disimpan (lihat batasan). |
| 200 | `ignored_unknown_sender` | Pengirim tidak dikenali sebagai customer. |
| 200 | `ignored_system_sender` | Pengirim postmaster / mailer-daemon. |
| 401 | | API key salah atau tidak ada. |
| 403 | | Mailbox tidak ada di `INBOUND_EMAIL_MAILBOXES`. |
| 422 | | Validasi gagal (field wajib kosong, format email salah). |

Hasil yang sengaja dilewati tetap 200 supaya Power Automate tidak mengulang (retry).

## Batasan fase 1 (belum dikerjakan)

1. **Lampiran dan gambar inline belum diteruskan.**
2. **Balasan customer tidak disambungkan ke tiket.** Balasan untuk tiket yang sudah ada hanya dijawab `existing_ticket`. Email kedua di thread yang masih pending dijawab `merged` dan isinya tidak disimpan.
3. **Greeting otomatis tidak dikirim** untuk request dari jalur ini (email tidak ada di mailbox support@, flow tidak bisa membalas ke thread-nya).
4. **Notifikasi approve/reject tetap dikirim dari support@ ke customer.** Perlu dipastikan customer bisa menerima email dari luar domainnya.
5. **Flow Power Automate untuk mailbox Pak Adi belum dibuat.** Rencana: trigger Office 365 Outlook "When a new email arrives (V3)" dengan koneksi akun Pak Adi, lalu action HTTP POST ke endpoint ini. Action HTTP adalah konektor premium; bila lisensi di tenant customer tidak cukup, flow dibuat di tenant Eclectic dengan koneksi Outlook yang login sebagai Pak Adi.
6. **User Guide belum diperbarui.** Endpoint belum terlihat pengguna. Saat flow live, perbarui topik `Ticket Validation` (tanpa greeting, tanpa lampiran, balasan belum tersambung).

## Berkas

- `app/Http/Controllers/InboundEmailController.php`
- `app/Http/Middleware/CheckInboundEmailApiKey.php` (alias `inbound_email.api_key`)
- `app/Support/EmailCustomerResolver.php` (dipakai juga oleh `processInbox`)
- `app/Services/StagingTicketService.php` (`createFromEmail` menerima `skip_greeting`)
- `routes/api.php`, `config/services.php` (`services.inbound_email`), `.env.example`
- `tests/Unit/InboundEmailEndpointTest.php`

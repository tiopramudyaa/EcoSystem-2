# Catatan push branch `eco_new_putra` (4 Desember 2026)

Push ini berisi dua pekerjaan. Yang pertama siap dites Pak Adi. Yang kedua sudah ditulis tetapi **belum dites live**.

## 1. Relay email ke Ticket Validation (siap dites)

Endpoint `/api/inbound/email` (POST, atau GET dengan batasan: `internet_message_id` wajib, hanya `body_text` maksimal 4000 karakter) untuk memasukkan email dari mailbox selain support@ (kasus customer Sinergi Lestari, mailbox `agustinus.adi@sinergilestari.id`) ke Ticket Validation. Detail lengkap, setup server, dan cara tes Postman: [docs/inbound-email-relay.md](../inbound-email-relay.md).

Perubahan:
- Baru: `InboundEmailController`, middleware `CheckInboundEmailApiKey`, `App\Support\EmailCustomerResolver`, test `tests/Unit/InboundEmailEndpointTest.php` (14 test lolos).
- `EmailController@processInbox`: pencarian customer dari email pengirim dipindah ke `EmailCustomerResolver` (perilaku sama), plus wrapper `extractReplyBodyPublic`.
- `StagingTicketService::createFromEmail`: opsi `skip_greeting`.
- `routes/api.php`, `bootstrap/app.php` (alias middleware), `config/services.php` (`inbound_email`), `.env.example`.

Sudah dites lokal: request Postman/PowerShell dengan pengirim `putra.palampang@eclectic.co.id` masuk sebagai staging #701 (customer Eclectic Consulting).

**Wajib sebelum Pak Adi tes di server:**
1. Isi `INBOUND_EMAIL_API_KEY` dan `INBOUND_EMAIL_MAILBOXES=agustinus.adi@sinergilestari.id` di `.env` server, lalu `php artisan config:cache`.
2. Pastikan customer Sinergi Lestari punya `domain` (`@sinergilestari.id`) di master customer dan aktif, atau pengirim terdaftar sebagai contact person. Tanpa itu jawabannya `ignored_unknown_sender`.
3. Kirim API key ke Pak Adi lewat jalur aman.

**Belum selesai (fase berikutnya):**
- Lampiran dan gambar inline belum diteruskan.
- Balasan customer belum disambungkan ke tiket (`existing_ticket` / `merged` tidak menyimpan isi).
- Greeting otomatis tidak dikirim untuk jalur ini.
- Flow Power Automate untuk mailbox Pak Adi belum dibuat (cek lisensi action HTTP premium).
- Perlu dipastikan customer bisa menerima notifikasi approve/reject dari support@.
- User Guide `Ticket Validation` diperbarui saat flow live (endpoint belum terlihat pengguna).

## 2. Teams mention dan reply dua arah, fase 1 sampai 3 (belum dites live)

Ditulis 27 November 2026. Semua unit test lolos, tetapi belum pernah dicoba di group chat Teams sungguhan.

- **Fase 1, mention dari Teams ke EcoSystem:** `TeamsMentionParser`, `TeamsInboundService::resolveMentions`. Orang yang di-mention di chat Teams mendapat notifikasi mention di EcoSystem.
- **Fase 2, reply dari Teams ke EcoSystem:** `TeamsReplyParser`, `TeamsInboundService::replyTargetId`. Reply di Teams tersambung ke pesan asalnya (`reply_to_id`); bila tidak ketemu, kutipan ditampilkan sebagai blok quote.
- **Fase 3, flow 7 membalas message id:** `PowerAutomateService::dispatchForResponse`, `TeamsOutboxService::send` menyimpan `teams_message_id`, config `TEAMS_SYNC_OUTBOX_TIMEOUT` (default 30, jangan lebih dari 30).
- Berkas: `app/Services/Teams/{TeamsMentionParser,TeamsReplyParser,TeamsInboundService,TeamsOutboxService}.php`, `app/Services/PowerAutomateService.php`, `app/Http/Controllers/TicketMessageController.php`, `config/services.php` (`teams_sync.outbox_timeout`), `docs/power-automate/README.md`, User Guide topik 016 dan 017 (EN dan ID), test `tests/Unit/Teams{MentionParser,ReplyParser,OutboxMessageId}Test.php`.

**Aman di-deploy?** Kode fase 3 tetap jalan dengan flow 7 lama (id tersimpan kosong seperti sekarang). Urutan deploy wajib: **kode EcoSystem dulu, baru perubahan designer flow 7.** Kebalikannya berisiko note terkirim dobel.

**Belum selesai:**
- Fase 3 di designer: perubahan dikerjakan di salinan flow "EcoSystem - Teams Post Message (Internal Note) v2". Tersisa: Set variable di cabang file (fallback "Post message in a chat or channel 1"), action Response, tes lokal, lalu ganti URL flow 7 production ke v2 setelah kode ter-deploy. `.env` lokal sudah menunjuk ke v2; production masih flow 7 lama.
- Fase 4, mention dari EcoSystem ke Teams (token @mention di flow 7).
- Fase 5, reply dari EcoSystem ke Teams (quote native via Graph, atau blok quote HTML).
- Tes live fase 1 dan 2 di chat Teams sungguhan.

## Bila hanya ingin push relay email

Pekerjaan kedua bisa ditahan dengan tidak men-stage berkas Teams. `config/services.php` berisi perubahan keduanya (`teams_sync.outbox_timeout` dan `inbound_email`), jadi stage sebagian dengan `git add -p config/services.php`. Berkas relay email saja: `.env.example`, `app/Http/Controllers/EmailController.php`, `app/Http/Controllers/InboundEmailController.php`, `app/Http/Middleware/CheckInboundEmailApiKey.php`, `app/Support/EmailCustomerResolver.php`, `app/Services/StagingTicketService.php`, `bootstrap/app.php`, `routes/api.php`, `tests/Unit/InboundEmailEndpointTest.php`, `docs/inbound-email-relay.md`, dan catatan ini.

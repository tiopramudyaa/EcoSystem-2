# Rencana porting fitur `eco_new_putra` ke `putra_aws`

Dibuat 21 Desember 2026. Tahap 1: analisis saja, belum ada kode yang diubah.

## 1. Kondisi kerja

| Cek | Hasil |
|---|---|
| `git status` (termasuk untracked) | Bersih. Tidak ada file untracked. Yang di-ignore hanya `.env`, `.phpunit.result.cache`, `.vscode/`, `bootstrap/cache/*.php`, `laravel.log`. Tidak ada sisa file dari `eco_new_putra` di `docs/`. |
| `git stash list` | 4 stash, semuanya lama dan dari branch lain: `eco_dev_project` (9 Jun 2026, 1 file migration push_subscriptions), `putraaaaa` (4 Mei 2026, 12 file), `multi-role-system` "Tio bilang nanti" (22 Apr 2026, 51 file), `main` (7 Apr 2026, 17 file). Tidak ada yang berkaitan dengan `eco_new_putra`. |
| `eco_new_putra` lokal vs `origin/eco_new_putra` | Sama persis (`dd82eef7`). Tidak ada commit lokal yang belum di-push, dan tidak ada commit remote yang belum ditarik. |

**Kesimpulan:** tidak ada pekerjaan yang hanya ada di lokal. Pekerjaan yang dulu tercatat "belum di-commit" (Teams mention fase 1 sampai 3, lampiran relay email) sudah masuk commit `f0610b5d` dan `591a913e` di remote.

## 2. Perbandingan branch

- Merge base: `7c68c522` (5 Des 2026, "Merge pull request #528 from tiopramudyaa/eco_new").
- Sejak merge base: `putra_aws` punya 17 commit (timesheet review, signature, late access versi baru, export, dsb.), `eco_new_putra` punya 24 commit (10 commit isi, sisanya merge).
- `git diff --stat putra_aws origin/eco_new_putra`: 212 file, +11.999 / -15.453. Angka ini menyesatkan karena sebagian besar baris "-" adalah fitur `putra_aws` yang tidak ada di `eco_new_putra` (bukan sesuatu yang perlu dibawa).

Commit isi di `eco_new_putra` sejak merge base:

| Commit | Tanggal | Penulis | Isi |
|---|---|---|---|
| `f0610b5d` | 4 Des | Putra | Relay email ke Ticket Validation + Teams mention/reply fase 1 sampai 3 |
| `8c9e8e8f` | 4 Des | Putra | Relay email: dukungan GET |
| `591a913e` | 4 Des | Putra | Relay email: lampiran dan gambar inline |
| `9019e9fb` | 6 Des | CenJavaMan | Integrasi WhatsApp Fonnte |
| `413f9e28` | 6 Des | CenJavaMan | Fix Fonnte |
| `27617b9e` | 7 Des | CenJavaMan | Accommodation, alur timesheet Support baru + Claim Mandays, placeholder nomor tiket Fonnte, penghapusan route customer-reply |
| `e1f380b5` | 7 Des | CenJavaMan | Fix link WA |
| `f8e51bc2` | 7 Des | Aldy | Late Access Request |
| `c4533fe7` | 7 Des | Aldy | Fix test `NoEnvOutsideConfigTest` |
| `dd82eef7` | 8 Des | Putra | Project Manager Access |

## 3. Sudah ada di `putra_aws` (TIDAK perlu dibawa)

Dicek dengan diff file per file antara kedua ujung branch.

### 3.1 WhatsApp Settings (Fonnte)
Commit `9019e9fb`, `413f9e28`, `e1f380b5`, dan bagian Fonnte dari `27617b9e` (`TicketNumberReader`, placeholder `{ticket_number}`).
`putra_aws` sudah memuat semuanya dalam versi yang **lebih baru**: pilihan jenis pesan per grup (`send_validation` / `send_reply`), placeholder detail pesan (`MessageDetails`), `runInBackground` di scheduler, `WhatsappThrottleTest`. Migration `2026_12_05_00000{1,2,3}` sama di kedua branch. **Tidak ada yang perlu dibawa.**

### 3.2 Late Access Request (persetujuan Head)
Commit `f8e51bc2`. `putra_aws` sudah memuat versi yang lebih lengkap (`LateAccessSettings`, pengingat `notifications:late-access-reminders`, izin `timesheet.late-access.view-project`, partial `late-access-settings`). **Tidak ada yang perlu dibawa.** Opsional: dua dokumen `docs/late-access-backdate/Panduan_UAT_dan_Deploy.docx` dan `Rencana_Pindah_Persetujuan_Head.docx` hanya ada di `eco_new_putra`; salin bila masih dipakai.

### 3.3 `IntendedUrl::sanitize`
Kedua branch memperbaiki celah open redirect yang sama dengan cara berbeda. Versi `putra_aws` lebih ketat (menolak `//` di mana pun dalam path). **Pakai versi `putra_aws`.**

## 4. Fitur yang perlu dibawa

### F1. Hapus route `customer-reply` di grup login (perbaikan keamanan)

- **Fungsi:** `POST /api/tickets/{ticketId}/customer-reply` di grup login (`routes/api.php` baris 509 di `putra_aws`) memungkinkan karyawan mana pun yang login memalsukan balasan customer di tiket mana pun, lengkap dengan notifikasi, forward ke Teams, email relay, dan pesan WhatsApp. Satu-satunya pemakai sah adalah JARVIES lewat `/api/jarvies/tickets/{id}/customer-reply` (API key, baris 956), yang tetap.
- **Status:** SELESAI di `eco_new_putra` (tersembunyi di commit Accommodation `27617b9e`).
- **Sudah dicek:** tidak ada view atau JS di `putra_aws` yang memanggil route ini.
- **File:** `routes/api.php`, test baru `tests/Unit/CustomerReplyRouteGuardTest.php`.
- **Migration:** tidak. **.env:** tidak. **Ketergantungan:** tidak ada.
- **Guide:** tidak perlu (tidak terlihat pengguna).
- **Besar:** kecil.

### F2. Fix `NoEnvOutsideConfigTest` untuk CSS `env(safe-area-inset-*)`

- **Fungsi:** test menganggap `env(safe-area-inset-bottom)` di `<style>` sebagai pemanggilan PHP `env()`.
- **Status:** SELESAI. Di `putra_aws` file `resources/views/partials/seasonal-loading.blade.php` dan `seasonal-preview.blade.php` memakai fungsi CSS ini, jadi test ini kemungkinan besar **sedang gagal** di `putra_aws` (perlu dipastikan saat tahap 2).
- **File:** `tests/Unit/NoEnvOutsideConfigTest.php` (1 baris regex).
- **Migration / .env / Guide:** tidak. **Besar:** kecil.

### F3. Relay email ke Ticket Validation (`/api/inbound/email`)

- **Fungsi:** Power Automate membaca mailbox di luar support@ (kasus Sinergi Lestari, mailbox Pak Adi) lalu meneruskan email ke EcoSystem, yang membuatnya menjadi staging ticket di Ticket Validation, termasuk lampiran dan gambar inline.
- **Status:** SELESAI untuk email baru + lampiran (unit test lolos, sudah dites lokal). BELUM SELESAI:
  1. Balasan customer tidak disambungkan ke tiket yang sudah ada (`existing_ticket` / `merged` tidak menyimpan isi).
  2. Greeting otomatis tidak dikirim untuk jalur ini.
  3. Flow Power Automate untuk mailbox Pak Adi belum dibuat; perlu cek lisensi action HTTP (Premium).
  4. Dedup masih mati (`INBOUND_EMAIL_DEDUP=false`) untuk masa uji.
  5. Berkas request yang di-reject tidak dibersihkan otomatis.
  6. Perlu dipastikan customer bisa menerima email approve/reject dari support@.
- **File:**
  - Baru: `app/Http/Controllers/InboundEmailController.php`, `app/Http/Middleware/CheckInboundEmailApiKey.php`, `app/Support/EmailCustomerResolver.php`, `app/Support/InboundEmailAttachments.php`.
  - Ubah: `app/Http/Controllers/EmailController.php` (pencarian customer dipindah ke `EmailCustomerResolver`, perilaku sama; `extractReplyBodyPublic`), `app/Services/StagingTicketService.php` (opsi `skip_greeting`, lampiran), `app/Models/StagingAttachment.php` (accessor `public_url`), `bootstrap/app.php` (alias `inbound_email.api_key`), `routes/api.php`, `config/services.php` (`inbound_email`), `.env.example`.
  - Docs: `docs/inbound-email-relay.md`, `docs/postman/inbound-email-relay-dev.postman_collection.json` (aman: API key berupa variabel `{{api_key}}`, tidak tersimpan).
  - Test: `InboundEmailEndpointTest`, `InboundEmailAttachmentsTest`.
  - Guide: `011-ticket-validation.md` (EN/ID) bagian jalur relay.
- **Migration:** tidak (tabel `staging_attachments` sudah ada sejak April).
- **.env baru:** `INBOUND_EMAIL_API_KEY`, `INBOUND_EMAIL_MAILBOXES`, `INBOUND_EMAIL_DEDUP`.
- **Ketergantungan:** tidak ada. File yang disentuh tidak berubah di `putra_aws` sejak merge base, kecuali guide 011 (perlu digabung manual dengan perubahan `putra_aws`).
- **Besar:** sedang.

### F4. Teams mention dan reply dua arah (fase 1 sampai 3)

- **Fungsi:** @mention di group chat Teams ticket memberi notifikasi mention di EcoSystem; reply di Teams tersambung ke note asal (`reply_to_id`) atau tampil sebagai kutipan; flow 7 membalas `teams_message_id` supaya pesan EcoSystem bisa dibalas.
- **Status:** BELUM SELESAI.
  - Fase 1 sampai 3: kode dan unit test selesai, **belum pernah dites di chat Teams sungguhan**.
  - Fase 3 di designer Power Automate (flow 7 v2): sisa Set variable di cabang file, action Response, tes, ganti URL flow 7 production. Urutan deploy wajib: kode dulu, baru flow.
  - Fase 4 (mention dari EcoSystem ke Teams) dan fase 5 (reply dari EcoSystem ke Teams): belum dimulai.
  - Dari `docs/teams-sync-parity-design.md`: pekerjaan 1 dan 2 (sinkron edit/hapus) belum dikerjakan; desain ini sudah ada di kedua branch, jadi tidak ada yang hilang.
- **File:** `app/Services/Teams/TeamsMentionParser.php` (baru), `TeamsReplyParser.php` (baru), `TeamsInboundService.php`, `TeamsOutboxService.php`, `app/Services/PowerAutomateService.php` (`dispatchForResponse`), `app/Http/Controllers/TicketMessageController.php` (`$senderId` nullable untuk guest Teams), `config/services.php` (`teams_sync.outbox_timeout`), `.env.example`, `docs/power-automate/README.md` (+124 baris), guide `016-ticket-teams-chat.md` dan `017-ticket-teams-mention.md` (baru), test `TeamsMentionParserTest`, `TeamsReplyParserTest`, `TeamsOutboxMessageIdTest`.
- **Migration:** tidak (kolom `teams_message_id` sudah ada di `ticket_message_teams`).
- **.env baru:** `TEAMS_SYNC_OUTBOX_TIMEOUT` (default 30, jangan lebih dari 30 karena lock 15 menit `teams:flush-outbox`).
- **Ketergantungan:** tidak ada ke fitur lain. Berkas Teams tidak berubah di `putra_aws` sejak merge base, jadi port bersih. `config/services.php` juga disentuh F3: bila F3 dan F4 jalan di branch terpisah, waspadai konflik kecil di file itu.
- **Catatan production:** kode fase 3 aman dengan flow 7 lama (id tersimpan kosong seperti sekarang). Gap lama yang masih terbuka (pagination Graph lebih dari 50, outbox macet di `sending`) tidak disentuh fitur ini.
- **Besar:** sedang.

### F5. Project Manager Access

- **Fungsi:** baris `Project Manager` di `Team Members` sebuah delivery project memberi akses tambahan hanya di project itu (lihat semua section; ubah Location, Documents, Stakeholders, Issues, Risks, WRICEF, Planning; tidak bisa Add/Import/Close/Reopen/Delete). Daftar Project, export Project List, Issues, dan Planning disaring ke project miliknya.
- **Status:** SELESAI (test `ProjectManagerAccessTest`, guide lengkap).
- **Belum ada di `putra_aws` (dicek 21 Desember 2026):** tidak ada `app/Support/ProjectManagerAccess.php`, middleware tidak punya jalur PM, guide `160-dl-project-manager-access.md` tidak ada, dan `/issues`, `/issues/{project}`, `/planning` masih tanpa middleware menu. Yang sudah ada di `putra_aws` adalah jalur **Project Owner** (`CheckMenuOrProjectOwner`, alias `menu.owner`, 4 route): cocok nama di kolom teks `project_owner` dengan nama lengkap karyawan. Itu fitur lain, bukan berdasarkan baris `Project Manager` di `Team Members`.
- **Perubahan perilaku yang perlu disadari:** route `/issues`, `/issues/{project}`, `/planning`, dan seluruh `planning/{project}/*` **sekarang butuh menu `delivery.project`**. Di production saat ini sebagian route ini terbuka untuk semua yang login. Pengguna tanpa menu itu (dan bukan PM) akan kehilangan akses. Ini disengaja sebagai pengetatan, tetapi perlu dikonfirmasi.
- **File:** baru `app/Support/ProjectManagerAccess.php`; ubah `app/Http/Middleware/CheckMenuAccess.php`, `CheckMenuOrProjectOwner.php`, `ShareMenuPermissions.php`, `app/Http/Controllers/DeliveryProjectController.php` (index, export), `DeliveryProjectIssueController.php`, `DeliveryProjectPlanningController.php`, `routes/web.php`; guide baru `160-dl-project-manager-access.md`, ubah `160-dl-project.md`, `161`, `162`, `163` (EN/ID).
- **Migration / .env:** tidak.
- **Ketergantungan / risiko gabung:** `putra_aws` sudah banyak mengubah halaman delivery project (`DeliveryProjectController`, `index.blade.php`, `show.blade.php`, checklist, soft limit, kolom `assignment_type` di `delivery_project_employee`, standard direct cost lines). Saat port:
  1. Tulis ulang ke versi `DeliveryProjectController` milik `putra_aws`, jangan salin file.
  2. Cocokkan ulang daftar `VIEW_ONLY_SLUGS` / `EDITABLE_SLUGS` dengan slug `delivery-project.*` yang ada di `putra_aws` (cek apakah ada slug baru sejak merge base).
  3. Putuskan apakah `assignment_type` (Main / Additional / SubCon) ikut menentukan siapa PM. Di `eco_new_putra` hanya kolom `role` dan periode `start_date..end_date` yang dipakai.
  4. Guide 160, 161, 163 juga diubah di `putra_aws`: gabung manual.
- **Besar:** sedang.

### F6. Accommodation

- **Fungsi:** permintaan pesawat, kereta, dan hotel untuk satu atau lebih karyawan pada support ticket atau project. Alur `draft -> submitted -> approved | rejected`; setelah approve, email (dengan lampiran) dikirim lewat Microsoft Graph ke alamat yang diisi, bisa dikirim ulang bila gagal. Ada chat per permintaan dan notifikasi.
- **Status:** SELESAI (test besar `AccommodationTest` 1.486 baris, `AccommodationGrantMigrationTest`, guide lengkap).
- **File:**
  - Backend: `app/Http/Controllers/AccommodationController.php`, `app/Services/AccommodationService.php`, `app/Services/AccommodationMailer.php`, `app/Exceptions/AccommodationException.php`, model `AccommodationRequest`, `AccommodationItem`, `AccommodationAttachment`, `AccommodationMessage`; `app/Models/Notification.php` (4 tipe notifikasi).
  - Route: `routes/api.php` (`/api/accommodation-requests/*`, hanya GET/POST sesuai aturan WAF), `routes/web.php` (halaman).
  - Frontend: `resources/views/accommodation/index.blade.php`, `show.blade.php`, `public/js/accommodation*.js`, `public/css/accommodation.css`, sidebar di `resources/views/dashboard.blade.php`, ikon notifikasi di `resources/views/notifications/index.blade.php` dan `dashboard.blade.php`.
  - Menu: `database/seeders/MenuSeeder.php` (`accommodation`, `accommodation.create`, `accommodation.approve`; menu level atas, `order_seq` 17).
  - Guide: `118-accommodation.md` (EN/ID), `tests/Unit/Guide/UserGuideMenuCoverageTest.php` (`COVERED_GROUPS` + `accommodation`).
- **Migration baru (4):** `create_accommodation_requests_tables`, `add_accommodation_menu`, `grant_accommodation_to_delivery_users` (memberi `accommodation` dan `accommodation.create` ke role **Delivery Support User** dan **Delivery Project User**, dicari lewat nama role), `create_accommodation_messages_table`. Semuanya menambah, tidak mengubah data lama.
- **.env / config:** tidak ada yang baru. Memakai `services.microsoft_graph.sender_email` dan token Graph yang sudah ada (`PasswordSetupController::getGraphToken()`). Lampiran disimpan di storage lokal.
- **Ketergantungan:** tidak bergantung ke fitur lain di daftar ini. Hanya memakai `Ticket` dan `DeliveryProject`.
- **Catatan:** nomor urut guide 118 tidak bentrok. Bila Accommodation dianggap menu grup baru, cek apakah perlu bab baru di `config/user_guide.php` (sekarang memakai bab `my-workspace`).
- **Besar:** besar (tetapi terisolasi, risiko gabung rendah).

### F7. Claim Mandays + alur timesheet Support baru (DIBATALKAN)

> **Keputusan 21 Desember 2026:** tidak dibawa. Timesheet dan mandays memakai alur yang sudah ada di `putra_aws` (Timesheet Review / Timesheet Review Support). Versi `eco_new_putra` ditinggalkan. Catatan di bawah disimpan sebagai arsip saja.

- **Fungsi:**
  - Timesheet `Support` menjadi catatan kerja biasa: tanpa MD, tanpa periode saat disimpan, tidak di-submit atau di-approve satu per satu. Batas total 16 jam per tanggal aktivitas per karyawan (semua tipe dihitung, hanya Support yang dihentikan), endpoint baru `GET /api/timesheets/daily-hours`.
  - Halaman baru `Calendar` > `Claim Mandays`: karyawan memilih entri Support lalu mengklaim MD terhadap kuota tiket. Head (izin `timesheet.approve.support`) approve atau reject klaim. Reject mengembalikan entri ke "Not claimed".
  - Kuota terpakai di semua laporan dihitung dari klaim, bukan dari `timesheets.md_consumed`: MD Validation, Consultant Workload, peringatan sisa kuota di approve proposal mandays, daftar tiket di form timesheet, export timesheet (kolom baru Start/End/Duration/Claim No).
- **Status:** SELESAI di `eco_new_putra` (test `MandaysClaimTest`, `MandaysClaimMigrationTest`, `TimesheetWafCompatibilityTest`).
- **KONFLIK BESAR dengan `putra_aws`:** production sudah punya **Timesheet Review Support** (`TimesheetReviewSupportController`, `TimesheetSupportFormService`, `TimesheetSupportFormExport`, tanda tangan dan PDF). Fitur itu membaca dan **mengedit `md_consumed` per timesheet Support** (validasi `md_consumed` di controller, kolom `md` di form). Model Claim Mandays justru mengosongkan `md_consumed` untuk entri Support baru. Kedua desain bertabrakan, jadi perlu keputusan bisnis sebelum port:
  1. Apakah Claim Mandays tetap dipakai, dan form Timesheet Review Support mengambil MD dari klaim (`MandaysClaimService::claimShares`)?
  2. Atau Claim Mandays ditunda/dibatalkan karena production sudah memakai alur Timesheet Review?
- **File:** baru `app/Http/Controllers/MandaysClaimController.php`, `app/Services/MandaysClaimService.php`, `app/Models/MandaysClaim.php`, `app/Exceptions/MandaysClaimException.php`, `resources/views/calendar/claim-mandays.blade.php`, `public/js/calendar-claim-mandays.js`; ubah `TimesheetController.php` (+/- 400 baris), `CalendarController.php` (`claimMandays`), `ReportingController.php`, `MandaysController.php`, `ConsultantWorkloadController.php`, `TicketController.php` (`myTicketsForTimesheet`), `app/Exports/TimesheetApprovalExport.php`, `TimesheetSupportExport.php`, `public/js/calendar-timesheets.js` (+/- 600 baris), `resources/views/calendar/timesheets.blade.php`, `partials/timesheet-detail-panel.blade.php`, `Notification.php`, `notifications/index.blade.php`, `dashboard.blade.php`, `routes/web.php`, `routes/api.php`, `MenuSeeder.php`; guide `100-report-md-validation`, `115-calendar-timesheet`, `116-timesheet-delete-any-status`, `117-calendar-claim-mandays` (EN/ID).
  - Hampir semua file yang diubah (`TimesheetController`, `calendar-timesheets.js`, `timesheets.blade.php`, `CalendarController`, `ReportingController`, `TicketController`, guide 115) **juga diubah besar di `putra_aws`**. Tidak bisa disalin; harus ditulis ulang di atas versi `putra_aws`.
  - Nomor guide `117` sudah dipakai `117-calendar-timesheet-review.md` di `putra_aws`: perlu nomor lain.
- **Migration baru (3):** `create_mandays_claims_tables` (`mandays_claims`, `mandays_claim_timesheets`), `add_claim_mandays_menu`, dan **`backfill_claims_from_support_timesheets`: mengubah data production**. Setiap timesheet Support berstatus submitted/approved dijadikan satu klaim (MD = `md_consumed`, atau durasi/480 bila kosong). Wajib backup dan uji di salinan database production dulu.
- **.env:** tidak.
- **Ketergantungan:** sebaiknya setelah F6 (keduanya menambah tipe notifikasi dan item sidebar di file yang sama, jadi lebih mudah berurutan). Bergantung pada keputusan bisnis di atas.
- **Besar:** besar, risiko tertinggi.

## 5. Ringkasan

| # | Fitur | Status | Migration | .env baru | Besar | Risiko gabung |
|---|---|---|---|---|---|---|
| F1 | Hapus route customer-reply | Selesai | - | - | kecil | rendah |
| F2 | Fix test env CSS | Selesai | - | - | kecil | rendah |
| F3 | Relay email Ticket Validation | Sebagian (balasan, greeting, flow PA) | - | 3 | sedang | rendah |
| F4 | Teams mention/reply fase 1 sampai 3 | Kode selesai, belum dites live; fase 4-5 belum | - | 1 | sedang | rendah |
| F5 | Project Manager Access | Selesai | - | - | sedang | sedang (delivery project berubah di `putra_aws`) |
| F6 | Accommodation | Selesai | 4 | - | besar | rendah |
| F7 | Claim Mandays + timesheet Support baru | DIBATALKAN, pakai alur `putra_aws` | - | - | - | - |
| - | WhatsApp Fonnte | Sudah di `putra_aws` | - | - | - | - |
| - | Late Access Request | Sudah di `putra_aws` | - | - | - | - |

## 6. Urutan pemindahan yang diusulkan

1. **F1 + F2** (`feature/security-test-fixes`): kecil, aman, dua commit terpisah. Membuat suite test bersih dulu supaya fitur berikutnya bisa diverifikasi.
2. **F3 Relay email** (`feature/inbound-email-relay`): independen, file tidak bentrok. Bagian yang belum selesai ditandai `TODO(inbound-email):` di controller (balasan customer, greeting, pembersihan berkas reject).
3. **F4 Teams mention/reply** (`feature/teams-mention-reply`): independen, aman di production dengan flow 7 lama. Tandai `TODO(teams-phase4)` dan `TODO(teams-phase5)` di `TeamsOutboxService`, dan catat sisa kerja designer flow 7 di `docs/power-automate/README.md`.
4. **F5 Project Manager Access** (`feature/project-manager-access`): setelah keputusan soal `assignment_type` dan konfirmasi pengetatan route Issues/Planning.
5. **F6 Accommodation** (`feature/accommodation`): besar tetapi terisolasi. Migration diberi tanggal baru setelah migration terakhir `putra_aws` (`2026_12_20_000001`), misalnya `2026_12_22_*`.
6. ~~F7 Claim Mandays~~: dibatalkan (keputusan 21 Desember 2026).

Catatan untuk F6: Accommodation di `eco_new_putra` ikut menambah tipe notifikasi dan item sidebar di file yang sama dengan Claim Mandays. Saat port, hanya bagian Accommodation yang dibawa.

Catatan umum untuk tahap 2:
- Semua migration dari `eco_new_putra` bertanggal 6 sampai 7 Desember, lebih tua dari migration `putra_aws`. Laravel tetap menjalankannya, tetapi untuk riwayat yang rapi akan diberi tanggal baru.
- Setiap fitur yang terlihat pengguna disertai guide EN/ID yang diverifikasi ulang terhadap kode `putra_aws`, lalu `php docs/HRGA/tools/guide-check.php` dan `php artisan test tests/Unit/Guide` harus bersih.
- Sesuai aturan proyek, tidak ada commit atau push ke GitHub oleh Claude; branch kerja dan commit dibuat lokal, push dilakukan sendiri.

## 7. Yang perlu diputuskan sebelum tahap 2

1. ~~F7~~: diputuskan, tidak dibawa.
2. **F5:** diputuskan 21 Desember 2026: dibawa. Sisa pertanyaan: pengetatan route `/issues` dan `/planning` (butuh menu `delivery.project`) disetujui? Apakah `assignment_type` (Main / Additional / SubCon, ditambahkan di `putra_aws` commit `a5e2fd97`, 15 Des) ikut menentukan PM? Usulan: tidak, semua `Project Manager` yang periodenya berjalan dihitung, apa pun tipe penugasannya.
3. **F3:** perlu dibawa sekarang walau flow Power Automate untuk mailbox Pak Adi belum ada, atau tunggu flow siap?
4. **Commit:** aturan memori proyek menyebut "jangan commit/push". Tahap 2 meminta satu fitur per commit. Konfirmasi bahwa commit lokal di branch `feature/*` boleh dibuat (push tetap oleh Anda).

## 8. Status pengerjaan tahap 2 (21 Desember 2026)

Keputusan: F5 dibawa (semua `Project Manager` dihitung apa pun Assignment Type-nya, route Issues/Planning diperketat), F3 dibawa, F7 dibatalkan, commit lokal di `feature/*` diizinkan (push oleh pemilik repo).

Setiap branch dibuat dari `putra_aws` (`0ea8dd17`) dan berdiri sendiri. Belum ada yang di-push.

| Fase | Branch | Commit | Isi |
|---|---|---|---|
| 1 | `feature/security-test-fixes` | `ebecf50f`, `b4e8b908` | F1 hapus route customer-reply di grup login + test; F2 fix `NoEnvOutsideConfigTest` |
| 2 | `feature/inbound-email-relay` | `480770d5` | F3 relay email + lampiran; perbaikan `StagingAttachment::public_url`; guide 011; `TODO(inbound-email)` |
| 3 | `feature/teams-mention-reply` | `456a2bc1` | F4 fase 1-3; `TEAMS_SYNC_OUTBOX_TIMEOUT` di `.env.example`; guide 016/017; `TODO(teams-phase4/5)` |
| 4 | `feature/project-manager-access` | `41ca1db5` | F5; guide baru + 160-163 |
| 5 | `feature/accommodation` | `59dead96` | F6 tanpa Claim Mandays; migration `2026_12_22_00000{1-4}`; guide 118 |

Verifikasi:
- Baseline `putra_aws`: 635 lolos, 2 gagal (`NoEnvOutsideConfigTest`, `RoleAccessEnforcementTest`).
- Kelima branch digabung di branch uji sementara (sudah dihapus): 0 konflik, 780 lolos, 1 gagal.
- Sisa kegagalan `RoleAccessEnforcementTest::test_mandays_notifications_follow_role_access_not_role_ids` sudah ada sebelum porting: commit `541e0c8a` (27 Nov) menghapus notifikasi "siap dikirim" di `CustomerMandaysApprovalService`, test-nya belum disesuaikan. Perlu keputusan: kembalikan notifikasinya atau ubah test-nya.
- `php docs/HRGA/tools/guide-check.php` belum dijalankan karena butuh MySQL lokal (sedang mati). `php artisan test tests/Unit/Guide` lolos di setiap branch.

Saran urutan merge ke `putra_aws`: sesuai urutan fase. Sebelum deploy:
- F3: isi `INBOUND_EMAIL_API_KEY`, `INBOUND_EMAIL_MAILBOXES` di `.env` server, lalu `php artisan config:cache`.
- F4: deploy kode dulu, baru ganti flow 7 ke versi v2 di Power Automate.
- F5: beri tahu pengguna yang selama ini membuka Issues/Planning tanpa menu `Delivery` > `Project`.
- F6: `php artisan migrate` (4 migration, hanya menambah).

### Pembaruan 21 Desember 2026 (sore)

- `RoleAccessEnforcementTest` disesuaikan ke penerima notifikasi per level approval (commit `6918b3bd` di `feature/security-test-fixes`).
- guide-check dijalankan dengan MySQL. Topik 161 diringkas (`1f9c3e69` di `feature/project-manager-access`), aturan relay di topik 011 dipadatkan (`a66a0b19` di `feature/inbound-email-relay`).
- Gabungan kelima branch: 0 konflik, **781 test lolos, 0 gagal**, guide-check **0 galat, 12 peringatan** (11 bawaan `putra_aws` + `en/011-ticket-validation.md` 1357 kata, batas 1300).

## 9. Lanjutan di `putra_aws` (21 sampai 29 Desember 2026)

Kelima branch `feature/*` sudah di-merge ke `putra_aws` (merge `47c2c726` sampai `7f185e57`). Pekerjaan berikutnya langsung di `putra_aws`:

| Commit | Isi |
|---|---|
| `daafa6c7` | Teams fase 4 dan 5: mention dan reply dari EcoSystem tampil asli di Teams, lewat cabang Graph flow 7 (tanpa perubahan designer). Saklar `TEAMS_SYNC_OUTBOUND_REFS`. Diuji langsung dua arah di tiket uji 26120488. |
| `78203e61`, `5da6ae3e`, `8ccdb5be` | Group chat dihapus dari Teams saat tiket Closed/Cancelled, dipulihkan saat dibuka lagi (`teams:cleanup-chats`, `teamwork/deletedChats/{id}/undoDelete`). Butuh izin `Chat.ManageDeletion.All` (sudah diberikan ke app "Jarvies Mail"). Saklar `TEAMS_SYNC_DELETE_CLOSED_CHATS`. Migration `2026_12_23_000001`. 29 Des: hanya tiket yang ditutup setelah saklar dinyalakan (`close_cleanup_armed_at`, migration `2026_12_29_000001`). |
| `e19d79c6` | Employee nonaktif, di-block, atau kena deletion flag tidak dimasukkan ke grup, tidak diundang, dan tidak di-@mention (`TeamsEligibility`). Anggota lama tidak dikeluarkan. |

Verifikasi terakhir: **813 test lolos, 0 gagal**; guide-check **0 galat, 12 peringatan** (semuanya bawaan).

### Checklist deploy production

1. Deploy kode `putra_aws`, lalu `php artisan migrate` (4 migration Accommodation + 2 migration `ticket_teams_chat`).
2. `.env`:
   - `TEAMS_SYNC_OUTBOX_TIMEOUT=30`
   - `POWER_AUTOMATE_FLOW_TEAMS_POST_MESSAGE` = URL flow "EcoSystem - Teams Post Message (Internal Note) v2". **Setelah** kode baru terdeploy, bukan sebelumnya (risiko note dobel).
   - `TEAMS_SYNC_OUTBOUND_REFS=true`
   - `INBOUND_EMAIL_API_KEY` (kunci baru), `INBOUND_EMAIL_MAILBOXES` (mailbox SML yang dipakai flow Pak Adi), `INBOUND_EMAIL_DEDUP` sesuai keputusan saat go-live (kalau `true`, perbarui aturan duplikat di topik Ticket Validation).
   - `TEAMS_SYNC_DELETE_CLOSED_CHATS=true`. Hanya tiket yang ditutup setelahnya; chat tiket yang sudah Closed sebelumnya dibiarkan, jadi putaran pertama tidak menghapus apa pun.
3. `php artisan optimize:clear`, restart scheduler dan queue worker.
4. Uji singkat: satu internal note (cek `teams_message_id` terisi), satu note dengan reply + @mention (cek tampil asli di Teams), buka halaman Accommodation sekali.

Catatan lokal: migration Accommodation gagal di DB lokal `ecosystem23` karena tabel `accommodation_requests` sudah ada dari branch lama. Di production tabel itu belum ada.

---
key: ticket-teams-mention
chapter: work-service
order: 17
title: Mention dan balasan di chat Teams ticket
summary: Bagaimana @mention dan balasan terbawa di antara ticket di EcoSystem dan group chat-nya di Microsoft Teams, ke dua arah.
requires: [tickets.inbox]
updated: 2026-12-29
---
Saat Anda menyebut rekan dengan @mention atau membalas pesan tertentu di group chat ticket pada Microsoft Teams, keduanya ikut terbawa ke ticket di EcoSystem. Pesannya menjadi internal note yang bekerja sama seperti note yang ditulis di ticket: mention tampil sebagai `@Nama` berwarna biru dan memberi notifikasi ke orang itu, dan balasan menampilkan kutipan pesan aslinya di atasnya.

Arah sebaliknya juga berlaku: @mention atau balasan di internal note yang ditulis di EcoSystem sampai di chat sebagai mention Teams dan balasan Teams yang asli.

## Siapa yang menggunakan

Semua yang berdiskusi tentang ticket di group chat Teams-nya: consultant, ticket lead, ticket member, Module Lead, tim Delivery Support, dan helpdesk. Kegunaan chat itu dijelaskan di [[ticket-teams-chat]].

## Sebelum mulai

- Ticket harus sudah punya group chat Teams, yang dibuat saat ticket divalidasi.
- Orang yang Anda sebut harus menjadi anggota chat itu.
- Mention dicocokkan lewat email kerja. Rekan mendapat notifikasi di EcoSystem hanya bila email akun Teams-nya sama dengan email kerja di data employee-nya.

## Langkah demi langkah

### Menyebut seseorang

1. Buka group chat ticket di Teams.
2. Ketik `@` lalu nama rekan, dan pilih dari daftar. Untuk menyapa semua orang di chat, pilih `Everyone`.
3. Tulis sisa pesan Anda, lalu kirim.
4. Dalam sekitar satu menit, pesan muncul di ticket sebagai internal note atas nama Anda. Nama yang disebut tampil sebagai `@Nama` berwarna biru, memakai nama lengkap dari data employee.
5. Orang yang Anda sebut melihat notifikasi `Nama Anda mentioned you in Ticket` di EcoSystem. Membukanya membawa ke ticket tepat di note tersebut.

### Membalas pesan di Teams

1. Di group chat ticket, arahkan kursor ke pesan yang ingin dijawab, buka `More options`, lalu pilih `Reply`. Pesan itu tampil sebagai kutipan di atas kotak ketik.
2. Tulis balasan Anda, lalu kirim.
3. Dalam sekitar satu menit, balasan muncul di ticket sebagai internal note dengan kutipan pesan asli di atasnya, sama seperti balasan yang ditulis lewat `Reply` di ticket. Mengklik kutipan menggulir ke note aslinya.
4. Penulis pesan asli melihat notifikasi `Nama Anda replied to your message` di EcoSystem.

### Mention atau balasan dari EcoSystem

1. Di ticket, tulis internal note. Untuk menyebut seseorang, ketik `@` lalu pilih rekan atau role dari daftar. Untuk menjawab sebuah note, klik `Reply` pada note itu lebih dulu.
2. Kirim note-nya.
3. Dalam sekitar satu menit, note muncul di group chat ticket. Rekan yang disebut tampil sebagai mention Teams dan mendapat notifikasi Teams. Balasan menampilkan pesan aslinya sebagai kutipan Teams di atas note Anda.

## Aturan yang perlu diketahui

- Mention mengirim notifikasi di EcoSystem hanya ke orang yang tertaut ke employee lewat email kerja. Orang lain tetap tampil sebagai `@Nama` berwarna biru di note, tanpa notifikasi.
- `@Everyone` mengirim notifikasi mention ke setiap anggota chat yang tertaut ke employee.
- Bila Teams memecah satu nama menjadi beberapa mention, misalnya `@Rani` `@Kusuma`, keduanya digabung menjadi satu `@Rani Kusuma` di ticket.
- Anda tidak pernah mendapat notifikasi karena menyebut diri sendiri atau membalas pesan Anda sendiri.
- Balasan tertaut ke note asli hanya bila note asli itu sudah ada di ticket yang sama. Bila tidak, misalnya pesan yang ditulis sebelum ticket tersinkron, balasan menampilkan kutipan abu-abu berisi penulis asli dan 200 karakter pertama, tanpa tautan dan tanpa notifikasi balasan.
- Balasan ke pesan yang diposting EcoSystem di chat, misalnya internal note, pesan customer, balasan ke customer, atau kartu meeting, tertaut ke pesan itu di ticket bila EcoSystem mencatat pesan yang diposting di Teams. Penulisnya mendapat notifikasi balasan hanya bila ia employee, jadi balasan ke pesan customer tertaut tanpa notifikasi.
- Pesan yang diposting EcoSystem sebelum pencatatan ini tersedia tidak punya catatan, jadi balasan ke pesan itu menampilkan kutipan abu-abu.
- Bila seseorang disebut sekaligus penulis pesan yang dikutip, ia mendapat satu notifikasi mention, bukan dua.
- Meneruskan (forward) pesan di Teams bukan balasan. Pesan yang diteruskan masuk ke ticket sebagai note biasa.
- Hanya pesan dari orang yang disalin. Mention di dalam kartu, pesan bot, atau pesan dari akun EC Support tidak terbawa.
- Setelah ticket berstatus `Closed` atau `Cancelled`, pesan chat tidak lagi disalin, jadi mention yang ditulis saat itu tidak mengirim notifikasi di EcoSystem.
- Dari EcoSystem, mention menjadi mention Teams hanya untuk orang yang menjadi anggota chat, dicocokkan lewat email kerja atau email login (guest lewat akun yang dipakai saat diundang). Orang lain tetap tampil sebagai teks `@Nama` biasa di Teams.
- Employee yang nonaktif, di-block, atau kena deletion flag di Basic Data tidak di-tag di Teams, termasuk lewat mention role. `@Nama`-nya tetap tampil sebagai teks biasa.
- Mention role dari EcoSystem menandai anggota chat yang memegang role itu, paling banyak 20 orang, di belakang nama role. Penulis note tidak ikut ditandai.
- Balasan dari EcoSystem tampil sebagai kutipan Teams hanya bila pesan aslinya ada di chat dan sudah dicatat EcoSystem di sana. Bila tidak, note diposting dengan kotak kutipan berisi penulis asli dan 200 karakter pertama.
- Di Teams, kutipan pesan yang diposting EcoSystem menampilkan `EC Support` sebagai pengirim, karena EcoSystem memposting atas nama akun itu. Penulis sebenarnya adalah nama di awal teks kutipan.
- Bila Teams tidak menerima mention atau kutipannya, note tetap diposting, dengan mention sebagai teks biasa dan balasan sebagai kotak kutipan.

## Langkah selanjutnya

Rekan yang disebut menindaklanjuti dari notifikasi, baik di ticket maupun di chat Teams. Keduanya tercatat di riwayat ticket.

## Pertanyaan umum

**Saya disebut di Teams tetapi tidak mendapat notifikasi di EcoSystem.** Pastikan email akun Teams Anda sama dengan email kerja di data employee Anda. Bila berbeda, minta administrator menyamakannya. Note-nya tetap muncul di ticket.

**Ada nama berwarna biru di note tetapi tidak ada yang mendapat notifikasi.** Orang itu tidak tertaut ke employee, misalnya guest yang emailnya tidak ada di data employee.

**Balasan saya di ticket menampilkan kutipan abu-abu, bukan tautan.** EcoSystem tidak bisa mencocokkan pesan aslinya dengan pesan di ticket, misalnya pesan dari sebelum chat tersinkron, atau pesan lama yang diposting EcoSystem sebelum pesan Teams-nya tercatat. Balasan Anda tetap tersimpan utuh.

**Saya menyebut seseorang di ticket pada EcoSystem tetapi ia tidak ter-tag di Teams.** Orang itu bukan anggota group chat ticket, atau email akun Teams-nya berbeda dengan data employee-nya. Ia tetap mendapat notifikasi mention di EcoSystem.

## Topik terkait

- [[ticket-teams-chat]]

<!-- sources: app/Services/Teams/TeamsInboundService.php, app/Services/Teams/TeamsMentionParser.php, app/Services/Teams/TeamsReplyParser.php, app/Http/Controllers/TicketMessageController.php, app/Services/Teams/TeamsOutboxService.php, app/Services/Teams/TeamsOutboundReferences.php, app/Support/TeamsEligibility.php, app/Services/PowerAutomateService.php, resources/views/notifications/index.blade.php -->

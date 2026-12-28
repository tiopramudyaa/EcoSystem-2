---
key: calendar-timesheet
chapter: my-workspace
order: 115
title: Timesheets
summary: Catat jam kerja pada project, ticket, atau pekerjaan kantor, kirim entri project dan office untuk persetujuan, dan minta akses terlambat.
requires: [calendar.timesheets]
updated: 2026-12-28
---
`Calendar` › `Timesheets` adalah tempat Anda mencatat jam kerja dan mengirimnya untuk persetujuan.

## Siapa yang menggunakan

Employee yang memiliki `Timesheets` di bawah `Calendar`. Head dan approver memakai halaman yang sama untuk memeriksa timnya.

## Sebelum Anda mulai

- Ketahui project atau ticket yang Anda kerjakan, tanggalnya, jam mulai dan selesai, serta apa yang Anda lakukan.
- Untuk `Support`, timesheet hanya mencatat pekerjaan Anda. Untuk memakai kuota mandays, Anda mengklaim entri itu kemudian di `Calendar` › `Claim Mandays`.
- Tombol `Create Timesheet` hanya tampil bila role Anda mengizinkan. Jika tidak ada, hubungi administrator.
- Tipe yang bisa Anda catat (`Project`, `Non Project`, `Support`, `Office`) bergantung pada role Anda. Lihat `Aturan yang perlu diketahui`. Jika suatu tipe tidak ada, hubungi administrator.

## Langkah demi langkah

### Mencatat jam kerja

![Halaman Timesheets dengan periode, kartu ringkasan, tombol Create Timesheet, dan daftar entri beserta statusnya](images/guide/timesheets.png)

*Tangkapan layar dengan data contoh.*

1. Buka `Calendar` › `Timesheets`. Label di samping tombol menunjukkan periode pelaporan, misalnya `October 2026`, serta apakah statusnya `Open`.
2. Pilih `Create Timesheet`. Formulirnya berjudul `Log Working Hours`.

3. Pilih `Type`: `Project`, `Non Project`, `Support`, atau `Office`.
4. Untuk `Support`, atur `Activity Date`, yaitu hari pekerjaan itu terjadi. `Total Working Hours` menampilkan semua jam yang sudah Anda catat pada tanggal itu, termasuk entri ini, dari batas 16 jam. Untuk tipe lain, periksa `Submit Date`. `Reporting Period` terisi otomatis.
5. Periksa `Time` mulai dan selesai. Untuk entri baru, keduanya terisi dari absensi Anda pada tanggal itu: jam check-in dan check-out, dengan catatan seperti `From attendance 08:03 to 17:30`. Bila tidak ada absensi yang bisa dipakai, jamnya dimulai dari `08:00` dan `17:00`, dan catatan menjelaskan alasannya. Anda boleh mengubah kedua jam itu. Formulir menampilkan `Duration`. Jam selesai harus lebih besar dari jam mulai. Daftar jam terbuka di bawah isian, atau di atasnya bila ruang di sana lebih lega, sehingga tidak terpotong.
6. Untuk `Support`, pilih `Ticket`. `Customer` terisi dari ticket itu. Centang `On Site` bila Anda bekerja di lokasi customer, dan isi `Location` dengan tempat Anda bekerja. `Location` wajib diisi, begitu pula lokasi perangkat Anda: formulir memintanya ke browser, seperti pada `Project`. Bila jam mulai dan selesai bertumpuk dengan entri Project, Non Project, atau Support Anda yang lain pada tanggal itu, formulir memberi tahu jam mana yang sudah terpakai dan tidak menyimpan.
7. Jelaskan pekerjaan di `Work Description`. `Notes` bersifat opsional.
8. Pilih `Save Timesheet`. Entri dimulai sebagai `Draft`, dan masih dapat Anda ubah atau hapus.

Untuk `Project`, pilih `Project` dan `Activity`, lalu `Presence` dan `Location`, dan jelaskan pekerjaan di `Activity Detail`. `Non Project` memiliki isian yang sama tanpa `Project` dan `Activity`. Untuk entri `Project`, `Location` mengikuti `Presence`: dipilih dari daftar bila `Remote`, dan terisi dari project bila `On-site`. `Office` meminta `Presence` dan `Location`.

### Menghapus draft

1. Centang kotak pada entri `Draft` Anda.
2. Pilih `Delete` di atas daftar lalu konfirmasi di dialog `Delete Timesheets`.

Ini satu-satunya cara menghapus di halaman ini. `Timesheet Detail` dan menu klik kanan tidak punya `Delete`, begitu pula tampilan approval.

### Mengirim untuk persetujuan

1. Pilih entri yang masih draft di daftar.
2. Pilih `Submit Timesheets` lalu konfirmasi.
3. Status berubah menjadi `Submitted`. Setelah itu Anda tidak dapat mengubahnya sendiri.

Entri `Support` tidak dikirim dengan cara ini. Entri itu diklaim di `Calendar` › `Claim Mandays`, dan klaimlah yang disetujui Head Anda. Statusnya mengikuti klaim dan memakai istilah klaim: `Not claimed` selama belum diklaim, `Claim pending` selama klaim menunggu, `Claimed` setelah klaim disetujui. Kolom `Claim` di samping `Status` menautkan ke klaimnya. Bila klaim ditolak, entri kembali ke `Not claimed` dan menampilkan `Returned from` klaim itu, dengan alasannya saat kursor diarahkan dan di `Detail`. Kolom `Period` adalah periode pelaporan klaim, jadi kosong sampai entri diklaim.

Kartu di atas daftar menghitung entri Anda sebagai `Draft`, `Submitted`, `Approved`, dan `Rejected`. Di tab `Support` kartu hanya menghitung entri Support dan berbunyi `Not claimed`, `Claim pending`, `Claimed`, dan `Rejected`, serta ada catatan yang mengingatkan bahwa kuota dipakai di `Claim Mandays`. Di daftar `Support`, `Ticket Description` adalah deskripsi ticket dan `Work Description` adalah yang Anda tulis di entri. Pilih baris mana pun untuk membuka `Timesheet Detail`, entri lengkap di sebuah jendela (baris Project juga menampilkan peta GPS); klik kanan lalu `Detail` juga bisa. Jendela itu punya `Edit` untuk entri `Draft` atau `Rejected` milik Anda, dan `Review` bila Anda yang menyetujuinya. Untuk mencentang baris bagi aksi massal, pakai kotak centangnya.

### Meminta akses terlambat

1. Pilih `Request Late Access`, lalu pilih `Closed Period` atau `Back Date`.
2. `Closed Period` meminta periode dan alasan. `Back Date` meminta paling banyak 5 tanggal lampau, project, dan alasan.
3. Kirim. Head Anda memutuskan lebih dulu, lalu RPMO. Lihat [[late-access-request]].

> [!NOTE]
> Jika Anda berwenang menyetujui timesheet, Anda juga melihat `Approve` dan `Reject`, termasuk untuk beberapa entri sekaligus. Selalu tulis alasan yang jelas saat menolak.

### Ekspor timesheet

1. Di `Calendar` › `Timesheets`, pilih `Export Timesheet` di atas daftar. Tombol hanya muncul untuk orang yang boleh menyetujui timesheet dan memegang fungsi `Export Timesheet` di `Menu Access`. Sebuah jendela terbuka.
   Di `Rows`, biarkan `As shown in the table` untuk mengekspor isi daftar beserta filternya, atau pilih periode pelaporan (21 sampai 20) atau `Custom range` dengan `From` dan `To`. Untuk periode atau rentang, atur juga `Type`, `Status` (awalnya `Approved`), `Project`, dan `Employee`. Pilih `Next`; `Cancel` atau tombol Esc menutup jendela.
2. Jendela kedua berjudul `Export Timesheet (tipe)` terbuka. Isinya daftar `Template` dan semua kotak centang `Fields`.
3. Centang field yang ingin masuk ke file. Ketik di `Search fields` untuk mencari satu field di daftar panjang. `Select all` mencentang semua field dan `Unselect all` menghapus semua centang.
4. Untuk memakai pilihan ini lagi, ketik nama di bawah `Save these fields as a template`, pilih `Personal` atau `Global`, lalu pilih `Save`. Template itu kemudian muncul di daftar `Template` dengan tanda `(Personal)` atau `(Global)`.
5. Lain kali, buka jendela yang sama dan pilih template di `Template`. Field-nya sudah tercentang. Template `Global` buatan rekan ada di daftar yang sama. Pilih `Delete` untuk menghapus template Anda yang tidak dipakai lagi.
6. Pilih `Export`. File hanya berisi field yang dicentang. `Reimbursement No.` menunjukkan reimbursement yang memuat entri itu, atau `-`. Tata letak Support tidak memilikinya.

### Mencetak atau menyimpan sebagai PDF

1. Atur daftar sesuai keinginan: tab tipe, kartu status, filter kolom, rentang tanggal, dan urutan.
2. Pilih `Print / PDF` di atas daftar. Tombol hanya muncul bila Anda memegang fungsi `Export Timesheet` di `Menu Access`, dan hanya selama daftar menampilkan entri satu orang. Di daftar milik Anda sendiri itu selalu terpenuhi. Di halaman approval, saring kolom `Employee` ke satu orang lebih dulu. Bila di layar ada beberapa orang, atau tidak ada entri, tombol disembunyikan.
3. Tab baru terbuka berisi PDF entri yang ditampilkan daftar, dengan urutan yang sama, dan total durasi di bagian bawah. Pakai penampil PDF untuk mencetak atau menyimpannya. Bila browser memblokir tab baru, file diunduh.

PDF memuat kolom `Date`, `Time`, `Duration`, `Type`, `Project / Ticket`, `Activity`, `Description`, dan `Status`. Bila tidak ada entri untuk filter saat ini, muncul pesan dan tidak ada file. Pencetakan dibatasi 2000 entri sekali cetak: persempit filter untuk mencetak lebih banyak.

### Membuat reimbursement dari timesheet

Orang yang punya izin `Reimbursement - Create from timesheets` juga melihat `Create RB` di atas daftar. Tombol itu mengubah entri yang sudah disetujui menjadi reimbursement: jumlah hari dikali tarif harian dari Reimbursement Settings. Entri yang sudah dipakai sebuah reimbursement tidak dibayar lagi.

## Aturan yang perlu diketahui

Aturan ini diperiksa saat Anda menyimpan atau mengirim. Bila ada yang dilanggar, EcoSystem menampilkan pesan dan tidak menyimpan.

### Untuk setiap entri

- Di daftar timesheet Anda sendiri dan di halaman approval (tab `All`), setiap header kolom membuka panel untuk mencari atau menyaring kolom itu (`Type` berupa daftar pilihan, `Duration` berupa minimum dan maksimum dalam jam) dan panah di sebelahnya mengurutkan daftar. Ikon corong yang menyala berarti kolom itu sedang disaring.
- Di tab `All`, kolom `Type` menunjukkan apakah tiap entri bertipe `Project`, `Non Project`, `Support`, atau `Office`. Di halaman approval, `Action By` menyebut siapa yang bertindak pada entri: yang menyetujui atau menolak, atau pemiliknya selama entri masih draft atau submitted. Entri `Support` disetujui lewat klaimnya, jadi yang disebut adalah orang yang menyetujui klaim itu. Penolakan sebelum kolom ini ada tidak punya nama.
- Membuat timesheet memerlukan fungsi `Create Timesheet` di `Menu Access`. Tanpa fungsi itu permintaan ditolak, meskipun dikirim langsung.
- Tipe yang bisa Anda catat diatur per tipe di `Menu Access`, di bawah `Timesheets`: `Log Project Timesheet`, `Log Non Project Timesheet`, `Log Support Timesheet`, dan `Log Office Timesheet`. Tab dan pilihan `Type` hanya menampilkan tipe yang Anda pegang, digabung dari semua role Anda. Jika tidak memegang satu pun, halaman menampilkan pemberitahuan dan `Create Timesheet` disembunyikan. Tidak ada cadangan "semua tipe". Menyimpan, mengubah, atau mengirim entri milik sendiri dengan tipe yang tidak Anda pegang ditolak, meskipun dikirim langsung.
- Secara bawaan `Log Project` dan `Log Non Project` untuk Delivery Project Head, Delivery Project User, dan Helpdesk, `Log Support` untuk Delivery Support User, Delivery Support Head, dan Helpdesk, serta `Log Office` untuk EC User, Delivery RPMO Head, dan Helpdesk. EC Administrator memegang keempatnya. Role lain, misalnya External Consultant, tidak memegang satu pun sampai administrator mengaktifkannya.
- Approver (siapa pun yang memegang fungsi `Approve or Reject`) melihat halaman persetujuan untuk tipe itu, bukan entri miliknya sendiri.
- Tanggal tidak boleh di masa depan.
- Anda hanya bisa membuat entri untuk diri sendiri, kecuali EC Administrator, RPMO Head, serta Head of Project dan Head of Support.
- Memindahkan entri Project, Non Project, atau Office yang sudah ada ke tanggal lain memeriksa lagi batas periode untuk tanggal baru.
- Jam selesai harus lebih lambat dari jam mulai, dan deskripsi aktivitas wajib diisi.
- Saat Anda membuka entri baru, `Start` dan `End` disarankan dari absensi Anda pada tanggal di formulir (`Activity Date` untuk Support, `Submit Date` untuk tipe lain). Check-in dan check-out dipakai hanya bila keduanya ada dan check-out lebih lambat dari check-in. Selain itu formulir menampilkan `08:00` dan `17:00` dengan catatan: tidak ada catatan absensi, atau check-in ada tetapi check-out belum bisa dipakai. Tanggal di masa depan tidak menampilkan catatan. Jam itu hanya saran: Anda boleh mengubahnya, dan aturan biasa tetap berlaku saat menyimpan (urutan, tumpang tindih, total 16 jam). Setelah Anda mengubah salah satu jam sendiri, memilih tanggal atau tipe lain tidak lagi menggantinya. Mengubah entri yang sudah tersimpan tidak pernah mengganti jamnya.
- Bila role Anda termasuk domain Project atau Support, Anda hanya dapat mencatat waktu Project, Non Project, dan Office di periode berjalan atau periode sebelumnya, dan hanya selama periode itu terbuka. Periode terbuka bila RPMO sudah membukanya dan Head domain Anda sudah membuka domain Anda. Saat draft dikirim, aturan ini diperiksa lagi, jadi draft yang periodenya sudah ditutup tidak dapat dikirim. Bila sudah lewat atau ditutup, minta akses `Closed Period`. Role yang tidak termasuk domain mana pun tidak dibatasi oleh aturan periode ini. Entri `Support` tidak dibatasi periode saat disimpan: periode berlaku saat Anda mengklaimnya.
- Anda dapat mengubah entri sendiri selama berstatus `Draft` atau `Rejected`. Hanya EC Administrator, RPMO Head, serta Head of Project dan Head of Support yang juga dapat mengubah entri orang lain. Entri `Submitted` dan `Approved` tidak bisa diubah, begitu pula entri `Support` yang berada dalam klaim. Bila entri dikirim atau diklaim saat masih Anda buka, perubahan atau penghapusan Anda ditolak.
- Total semua entri Anda pada satu tanggal aktivitas, dari semua tipe, tidak boleh lebih dari 16 jam (2 MD). Lihat bagian berikutnya.

### Entri support (dengan ticket)

- Entri `Support` adalah catatan kerja biasa: `Activity Date`, `Ticket`, jam mulai dan selesai, `Duration`, dan deskripsi Anda. Entri ini tidak membawa MD, dan tidak dikirim sendiri untuk persetujuan.
- `Activity Date` wajib diisi dan tidak boleh di masa depan. Tanggal itu juga menjadi tanggal entri. Tidak ada periode pelaporan pada entri.
- Total entri Anda pada satu tanggal aktivitas, dari semua tipe dan tidak menghitung entri yang ditolak atau dihapus, tidak boleh lebih dari 16 jam (2 MD). Menyimpan atau mengubah entri yang akan melewati batas ditolak, dan pesannya menyebut sisa jam yang masih ada. `Total Working Hours` di formulir menampilkan total yang sama sebelum Anda menyimpan. Entri Project, Non Project, dan Office tetap dihitung dalam total, tetapi hanya entri `Support` yang dihentikan oleh batas ini.
- Entri `Support` tidak boleh memakai jam yang sudah Anda pakai pada entri `Project`, `Non Project`, atau `Support` lain di tanggal yang sama, apa pun ticketnya. Misalnya, bila ada entri Project pukul 08:00 sampai 10:00, entri Support pukul 08:00 sampai 12:00 ditolak. Formulir menampilkan jam yang sudah terpakai di bawah isian waktu, dan menyimpan atau mengubah entri ke jam yang sudah terpakai ditolak beserta entri yang bentrok. Rentang yang hanya bersentuhan, misalnya 08:00 sampai 12:00 lalu 12:00 sampai 15:00, diperbolehkan. Entri yang ditolak atau dihapus membebaskan jamnya lagi. Entri `Office` tidak termasuk aturan ini, tetapi semua tipe tetap dihitung dalam total 16 jam.
- `Location` wajib diisi dan paling banyak 255 karakter. Isinya tampil di kolom `Location` pada daftar `Support`, di `Detail`, dan di export `Support`.
- Seperti `Project`, lokasi perangkat (GPS) wajib untuk entri `Support`. Bila browser memblokir akses lokasi, atau halaman tidak memakai koneksi HTTPS yang aman, entri tidak tersimpan. Daftar menampilkan alamat lokasi itu sebagai tautan ke Google Maps. Mengubah entri kemudian tetap memakai lokasi yang direkam saat entri dibuat. Entri `Support` lama yang belum punya lokasi mendapatkannya saat Anda menyimpannya berikutnya.
- Daftar `Ticket` menampilkan ticket tempat Anda menjadi lead, anggota, atau Co-PM (ditambah ticket Delivery Support yang Anda kelola), tetapi hanya jika Head sudah menyetujui hari untuk Anda. Draft yang sedang diedit tetap bisa memilih ticketnya sendiri.
- Ticket diperiksa lagi saat entri disimpan, meskipun dikirim langsung: Anda harus lead, anggota, atau Co-PM-nya, mengelola Delivery Support-nya, atau punya hari yang sudah disetujui di ticket itu, dan ticketnya tidak disembunyikan atau dihapus. Ini berlaku juga saat Anda memindahkan entri ke ticket lain. Entri selalu boleh mempertahankan ticket yang sudah dimilikinya.
- Anda dapat mencatat waktu pada ticket sebelum kuotanya habis. Kuota diperiksa saat Anda mengklaim entri, di `Claim Mandays`.
- `Draft` dapat diubah dan dihapus. Entri dalam klaim yang menunggu atau disetujui tidak dapat diubah atau dihapus. Minta approver menolak klaimnya, maka entri kembali menjadi `Not claimed`.
- Entri `Support` tidak dapat dipilih di `Submit Timesheets`, dan approver tidak dapat menyetujui atau menolaknya satu per satu. Keduanya dilakukan pada klaim.

### Entri project

- Bila batas karakter `Activity Detail` atau `Location` diterapkan, form menampilkan penghitung di bawah kolom dan entri tidak bisa disimpan melebihi batas. Batas `Location` (28 karakter) diterapkan kecuali dimatikan di pengaturan `Timesheet Review`.
- Anda hanya dapat mencatat waktu di project yang timnya Anda ikuti, dan project tidak boleh sudah ditutup.
- Tanggalnya hari ini, atau hari yang akses `Back Date`-nya aktif, dipilih di `Submit Date`. Lokasi direkam saat Anda membuat entri, dan mengubahnya kemudian tidak mengubah tanggal maupun lokasi. Daftar menampilkan jarak GPS dari lokasi project di peta, jika sudah diisi.
- Waktunya tidak boleh bertumpuk dengan entri Project, Non Project, atau Support Anda yang lain di hari yang sama. Entri yang ditolak membebaskan slotnya lagi.
- Pilih aktivitas yang ditugaskan kepada Anda dan sedang berjalan pada hari itu. Pada hari non-kerja, atau bila Anda tidak punya aktivitas yang ditugaskan, centang opsi untuk mencatat tanpa aktivitas.
- `Presence` (`On-site` atau `Remote`) dan `Location` wajib diisi. `Location` mengikuti `Presence`:
   - `Remote`: pilih `Rumah` atau `Kantor EC` dari daftar.
   - `On-site`: `Location` terisi dengan `Location Name` pada `Location Information` project dan tidak bisa diubah. Bila project belum punya `Location Name`, ketik nama gedungnya.
- Saat mengedit entri tanpa mengubah project, `Presence`, dan `Location`, teks lama di `Location` tetap diterima.
- Di formulir `Timesheet Review` dan export-nya, kota yang dibaca dari GPS perangkat ditambahkan di belakang `Location` Anda, misalnya `Rumah, Surabaya`.

### Entri non project

- Tanggal selalu hari ini: `Back Date` tidak berlaku. Seperti Project, lokasi perangkat wajib, dan waktunya tidak boleh bertumpuk dengan entri Project, Non Project, atau Support Anda yang lain di hari itu.
- Tidak ada project dan tidak ada aktivitas. `Presence`, `Location`, dan `Activity Detail` wajib diisi.
- Persetujuannya adalah fungsi `Approve or Reject Non Project Timesheet`, yang secara bawaan dipegang Head of Project.

### Entri office

- `Presence` dan `Location` wajib diisi, begitu pula deskripsi. Tidak ada tipe aktivitas terpisah yang dipilih.

### Mengirim dan menyetujui

- Project Head yang memegang `Manage Project Domain` dan menyetujui timesheet Project juga melihat `Late Access Requests` di tab `Project`, untuk memutuskan tahap pertama permintaan `Closed Period` dan `Back Date`.
- Anda hanya dapat mengirim entri `Draft` milik sendiri, dan bukan entri `Support` (itu diklaim di `Claim Mandays`). Pengiriman memberi notifikasi ke semua orang yang rolenya boleh menyetujui tipe itu (lihat poin berikutnya).
- Menyetujui dan menolak diatur per tipe di `Menu Access`, di bawah `Timesheets`: `Approve or Reject Project Timesheet`, `Approve or Reject Non Project Timesheet`, `Approve or Reject Support Timesheet`, dan `Approve or Reject Office Timesheet`. Masing-masing mencakup menyetujui dan menolak, dan Anda hanya melihat dan memproses tipe yang Anda pegang. Secara bawaan Head of Project memegang Project dan Non Project, Head of Support memegang Support, RPMO Head memegang Office, dan EC Administrator memegang keempatnya. Hanya entri `Submitted` yang dapat disetujui atau ditolak, satu per satu atau sekaligus. Untuk `Support`, fungsi yang sama dipakai untuk menyetujui atau menolak klaim di `Claim Mandays`, karena entrinya sendiri tidak pernah diputuskan satu per satu.
- Penolakan memerlukan alasan tertulis. Karyawan melihatnya, dapat memperbaiki entri (kembali ke `Draft`), dan mengirimnya lagi.
- Entri yang sudah disetujui bersifat final di halaman ini: tidak dapat dibuka kembali atau diubah di sini. Hanya orang dengan `Timesheet Review - Edit` yang dapat mengoreksinya di `Calendar` › `Timesheet Review`.
- Hanya entri `Draft` milik sendiri yang bisa dihapus dari halaman ini, lewat kotak centangnya. Entri `Submitted`, `Approved`, atau `Rejected` tidak punya kontrol hapus, dan sistem menolak permintaan hapusnya, siapa pun pengirimnya.
- Entri yang dihapus tidak lagi dihitung di `Timesheets`, `MD Recap`, export-nya, dan laporan lain.
- Anda tidak bisa menyetujui timesheet milik sendiri. Approver lain yang harus melakukannya. Pada persetujuan massal, entri milik Anda dihitung gagal.

### Saat mengekspor

- Siapa yang boleh mengekspor diatur di `Menu Access`, di bawah `Timesheets`, lewat fungsi `Export Timesheet`. Fungsi ini mencakup `Export Timesheet` (Excel) sekaligus `Print / PDF`. Tanpa fungsi itu tombolnya disembunyikan dan server menolak permintaannya, meskipun dikirim langsung. Saat fungsi ini diperkenalkan, setiap role yang boleh menyetujui satu tipe timesheet langsung mendapatkannya, dan EC Administrator memegangnya. Role lain, termasuk karyawan yang hanya mencatat jam sendiri, mendapatkannya bila administrator mengaktifkannya.
- `Print / PDF` hanya mencetak apa yang memang boleh Anda lihat di daftar: entri milik Anda sendiri, ditambah tipe yang boleh Anda setujui. Tidak pernah menambah baris, dan export Excel tetap memerlukan fungsi persetujuan juga.
- `Print / PDF` untuk satu orang sekali cetak. Server menolak cetakan yang akan memuat entri lebih dari satu karyawan, meskipun permintaannya dikirim langsung, dan meminta Anda menyaring `Employee` lebih dulu.
- Ekspor per periode atau rentang memakai `Submit Date`, paling lama satu tahun, dan hanya memuat tipe yang boleh Anda setujui.
- Field yang bisa dicentang bergantung pada tab tipe yang sedang terbuka (`All`, `Project`, `Non Project`, `Support`, atau `Office`), karena tiap tab punya kolom sendiri. Hanya tipe yang boleh Anda setujui yang diekspor.
- Template hanya memilih kolom. Baris yang diekspor tetap ditentukan oleh filter, kartu, dan pencarian yang aktif di daftar.
- Di semua export timesheet, teks ketikan yang diawali `=` ditulis sebagai teks biasa, sehingga Excel tidak pernah menjalankannya sebagai rumus.
- Bila semua field dicentang, hasilnya export penuh yang biasa. Bila field lebih sedikit, file berisi sel polos: baris judul merah, baris pertama dibekukan dan lebar kolom menyesuaikan, tanpa format angka dan perataan seperti export penuh.
- Minimal satu field harus dicentang, dan template butuh nama sampai 80 karakter.
- Template `Personal` hanya dilihat dan dipakai oleh Anda. Template `Global` dilihat dan dipakai semua orang yang bisa membuka export ini, dan diberi tanda nama pembuatnya.
- Hanya pembuatnya yang boleh mengubah template. Orang lain boleh memakai template `Global` tetapi tidak boleh mengubah atau menghapusnya; untuk menyimpan variasi, mereka menyimpannya dengan nama lain. EC Administrator boleh menghapus template `Global` mana pun.
- Setiap daftar punya field dan template sendiri. Untuk timesheet artinya satu set per tab.
- Di antara template Anda sendiri untuk satu daftar, nama harus unik, baik `Personal` maupun `Global`. Menyimpan dengan nama yang sudah Anda pakai mengganti template itu dan bisa mengubahnya antara `Personal` dan `Global`. Nama `Global` juga harus berbeda dari template `Global` lain di daftar itu.
- `Save` menyimpan field yang sedang tercentang. Mengubah centang pada template yang dipilih lalu memilih `Export` tidak mengubah template.
- Jendela terbuka dengan template yang terakhir Anda pakai di browser ini.
- Bila sebuah field kelak dihapus dari export, field itu hilang begitu saja dari template tersimpan Anda.
- Template, termasuk yang `Global`, tidak mengubah siapa yang boleh mengekspor. Tombol export tetap mengikuti akses Anda di `Menu Access`, jadi template `Global` hanya berguna bagi orang yang bisa mengekspor daftar ini.

## Apa yang terjadi selanjutnya

Entri yang ditolak menampilkan alasannya: perbaiki (entri kembali ke `Draft`) lalu kirim ulang. Permintaan akses terlambat menunggu Head, lalu RPMO. Setelah keduanya menyetujui, Anda dapat memakainya sampai berakhir.

## Pertanyaan umum

**Saya perlu timesheet `Project` untuk hari lampau.** Gunakan `Request Late Access` dan pilih `Back Date`. Bila periodenya sudah lewat, minta `Closed Period` lebih dulu.

**Bisakah saya mengubah timesheet yang sudah dikirim?** Tidak, dan juga tidak bisa dihapus. Minta orang yang menyetujuinya untuk menolak, lalu perbaiki dan kirim ulang. Untuk entri `Support` dalam klaim, minta approver menolak klaimnya.

**Di mana saya memakai kuota mandays untuk sebuah ticket?** Bukan di timesheet. Catat pekerjaan Anda di sini, lalu buka `Calendar` › `Claim Mandays`, pilih entrinya, dan isi MD yang Anda gunakan.

**Mengapa entri `Support` saya ditolak karena waktu bertumpuk?** Entri Project, Non Project, atau Support Anda yang lain sudah memakai sebagian waktu itu pada tanggal yang sama. Pilih jam yang masih kosong, atau ubah dulu entri yang lain.

**Jam di formulir bukan jam absensi saya.** Lihat catatan di bawah isian jam. Mungkin tidak ada catatan absensi pada tanggal itu, atau check-out belum ada atau tidak lebih lambat dari check-in, sehingga `08:00` dan `17:00` yang tampil. Bisa juga Anda sudah mengubah salah satu jam sendiri, dan formulir tidak lagi menggantinya. Ketik jam yang benar-benar Anda kerjakan.

**Saya tidak melihat `Print / PDF`.** Minta administrator mengaktifkan fungsi `Export Timesheet` untuk role Anda di `Menu Access`.

**Mengapa entri `Support` saya ditolak karena jam?** Entri Anda pada tanggal aktivitas itu, ditambah entri ini, akan melewati 16 jam. Pindahkan sebagian pekerjaan ke tanggal lain, atau persingkat entrinya.

<!-- sources: routes/web.php, app/Http/Controllers/CalendarController.php, app/Http/Controllers/TimesheetController.php, app/Services/MandaysClaimService.php, public/js/calendar-timesheets.js, resources/views/calendar/timesheets.blade.php, resources/views/calendar/partials/timesheet-detail-panel.blade.php, resources/views/calendar/partials/timesheet-export-dialog.blade.php, resources/views/calendar/timesheets-pdf.blade.php, app/Models/Attendance/AttendanceRecord.php, database/migrations/2026_12_22_000001_add_timesheet_export_permission.php, app/Exports/TimesheetProjectExport.php -->

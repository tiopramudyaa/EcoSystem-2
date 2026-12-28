---
key: calendar-timesheet-review
chapter: my-workspace
order: 117
title: Timesheet Review
summary: Lihat siapa yang mengisi timesheet project atau support, tinjau dan koreksi formulirnya, lalu export ke Excel atau PDF A4.
requires: [calendar.timesheet-review, calendar.timesheet-review.support]
updated: 2026-12-28
---
`Calendar` › `Timesheet Review` lebih dulu menampilkan daftar semua employee yang mengisi timesheet project, beserta project dan periodenya. Buka satu baris untuk melihat formulir, mengoreksi entri, dan meng-export ke Excel atau PDF.

Halaman ini punya dua tab, `Project` dan `Support`. Anda hanya melihat tab yang diizinkan untuk role Anda. Tab `Project` dijelaskan lebih dulu. Tab `Support`, untuk timesheet yang terhubung ke tiket, dijelaskan di bagian `Tab Support` di bawah.

## Siapa yang menggunakan

Orang yang memiliki `Timesheet Review` di bawah `Calendar` pada `Menu Access`, misalnya orang yang meninjau timesheet dan project manager yang menyetujuinya. Role `Timesheet Reviewer` dibuat untuk ini. Apa yang bisa dilakukan di halaman ini bergantung pada fungsi yang dicentang untuk role Anda: `Timesheet Review - Create`, `Timesheet Review - Edit`, `Timesheet Review - Delete`, `Timesheet Review - Export`, `Timesheet Review - Signature`, dan `Timesheet Review - Settings`.

## Sebelum mulai

- Employee harus menjadi anggota tim project, dan entrinya harus timesheet project. Entri Non Project, Support, dan Office tidak ditampilkan.
- Periode berjalan dari tanggal 21 satu bulan sampai tanggal 20 bulan berikutnya.
- Jika sebuah tombol tidak ada, minta administrator memberi fungsi yang sesuai di `Menu Access`.

## Langkah demi langkah

### Mencari timesheet

1. Buka `Calendar` › `Timesheet Review`. Daftar langsung menampilkan semua timesheet: satu baris untuk setiap employee, project, dan periode, lengkap dengan hari, jam, jumlah entri per status, dan waktu update terakhir. Periode terbaru di atas.
2. Untuk mempersempit daftar, ketik ECI, nama, atau project di `Search employee, ECI, or project`, pilih project atau periode pada dua dropdown di sampingnya, atau pilih tombol status `All`, `Draft`, `Submitted`, `Approved`, atau `Rejected`. `Reset filters` menghapus semua pilihan.
3. Pilih judul kolom `Employee`, `Project`, `Period`, `Days`, `Hours`, atau `Last updated` untuk mengurutkan.
4. Gunakan `Rows`, `Prev`, dan `Next` di bawah daftar untuk berpindah pada daftar yang panjang.
5. Pilih sebuah baris atau tombol `Review` untuk membukanya.

### Meninjau formulir

1. Setelah baris dibuka, halaman punya dua tampilan. `Daily review` (tampil pertama) berisi setiap hari dalam periode, dengan akhir pekan dan hari libur diberi warna, untuk menambah, mengubah, dan menghapus entri. `Form preview` menampilkan formulir seperti yang akan di-export: data personal, data project, satu baris untuk setiap hari, `Total Days & Hours`, `Prepared By`, dan `Approved By`. Pada layar sempit, geser ke samping untuk melihat kolom di sebelah kanan.
2. Periksa baris di atas kedua tampilan itu. Baris itu menunjukkan total hari dan jam, status entri, dan siapa yang tertulis di `Approved By`. Gunakan kotak `Period` di bagian atas untuk melihat periode lain dari orang dan project yang sama.
3. Pilih `Back to list` untuk kembali ke daftar. Daftar dimuat ulang, jadi koreksi langsung terlihat pada hitungannya. Tombol Back pada browser berfungsi sama, dan filter Anda tetap ada.

### Mengoreksi entri

1. Di `Daily review`, ubah tanggal, jam, `Presence`, `Location`, atau `Activity Description` pada sebuah baris. Untuk menambah entri, pilih tombol `+` pada harinya, atau `Add entry` di atas tabel. Setiap aksi hanya tampil bila role Anda memilikinya.
2. Baris yang diubah diberi warna dan tanda `Unsaved`, dan `Save` aktif hanya untuk baris yang berubah. `Undo` mengembalikan baris ke nilai tersimpan. Kolom `Hours` ikut berubah saat jam diubah.
3. Untuk menyimpan satu baris, pilih `Save` pada baris itu. Untuk menyimpan banyak baris sekaligus, ubah semuanya lalu pilih `Save all changes` pada bilah di atas tabel. Bilah menunjukkan jumlah perubahan yang menunggu, dan `Discard all` membuangnya. Baris baru dari `Add entry` ikut tersimpan pada langkah yang sama.
4. Jendela konfirmasi menampilkan apa yang berubah (nilai lama dan baru) dan meminta `Reason for correction`, satu alasan untuk semua baris. Pilih alasan cepat atau tulis sendiri, lalu konfirmasi (atau tekan Ctrl+Enter). Untuk satu entri (`Save` pada baris, `Add entry`, `Delete`, dan `Remove GPS`), `Settings` bisa mematikan kewajiban alasan dan jendelanya, lihat `Mengubah pengaturan`. `Save all changes` dan `Remove all GPS` selalu meminta alasan.
5. Jika ada entri yang sudah `Approved`, jendela juga menanyakan pilihan: `Send for approval again` (status menjadi `Submitted`) atau `Keep it Approved`.
6. Untuk menghapus titik GPS sebuah entri, pilih `Remove GPS` di bawah tautan petanya lalu isi alasan. Untuk menghapusnya dari semua entri periode itu, pilih `Remove all GPS` di atas tabel. Keduanya meminta alasan (untuk satu entri, sesuai `Settings`), dan tombolnya menampilkan `Removing...` sampai selesai. Untuk membatalkan, pilih `Undo (restore GPS)` di tempat entri itu kini tertulis `GPS removed`, atau `Restore all GPS` di atas tabel.
7. Untuk menghapus baris, pilih `Delete`. Jendela konfirmasi menampilkan entrinya, meminta alasan, dan baru menghapus setelah Anda konfirmasi. Pesan di bagian bawah halaman memberi tahu bila simpan atau hapus berhasil. Bila Anda berpindah orang, mengganti periode, atau menutup halaman dengan perubahan yang belum disimpan, halaman meminta konfirmasi dulu.

### Export

1. Buka baris employee, project, dan periode yang dibutuhkan.
2. Pilih `Excel` atau `PDF`. Sebuah jendela meminta konfirmasi orang, project, dan periode. Setelah dikonfirmasi, file diunduh dan sebuah pesan memberi tahu bila selesai, atau mengapa gagal. Jendela itu memiliki kotak `File name` yang sudah terisi nama employee, nomor project (IO number), dan periode, misalnya `Budi_Santoso_7600000098_2026-12`. Anda bisa mengubahnya sebelum konfirmasi. File hanya memuat data yang sudah tersimpan, jadi simpan dulu perubahan Anda (halaman memberi peringatan bila masih ada yang belum tersimpan).
3. Untuk mencetak tanpa mengunduh, pilih `Print`. Setelah dikonfirmasi, jendela cetak browser terbuka dengan form yang sama seperti tombol `PDF`. Tombol ini ada di kedua tab dan membutuhkan akses yang sama, `Timesheet Review - Export`. Atur skala ke `100%` (ukuran sebenarnya) agar margin tetap sesuai. Di ponsel atau tablet jendela cetak bisa saja tidak terbuka: gunakan `PDF`, lalu cetak dari pembaca PDF Anda.

### Membuat tanda tangan

1. Buka baris employee, project, dan periode yang dibutuhkan. Simpan dulu perubahan yang ada.
2. Pilih `Generate signature`. Sebuah jendela menyebut tanda tangan siapa yang akan dipasang di `Prepared By` dan `Approved By`.
3. Pilih `Generate`. Gambar muncul di formulir dan ikut tercetak di export. Sebuah pesan memberi tahu bila ada kotak yang tidak bisa diisi beserta alasannya.
4. Pilih `Remove signature` untuk mengosongkan tanda tangan yang dipasang dari halaman ini.

### Mengubah pengaturan

1. Pilih `Settings`.
2. `Activity Detail` dan `Location` masing-masing punya kotak sendiri: `Layout on the export`, `Character limit`, dan `Apply the limit when employees fill in a timesheet`. Di bawahnya ada `Allow corrections in closed periods`, perlakuan saat entri approved diubah, dan siapa yang tertulis di `Approved By`: `Approved By (PM) comes from`, `Default PM`, dan `Role printed under Approved By`.
3. Di `Corrections per entry`, pilih `Require a reason` dan `Ask for confirmation`. Keduanya menyala sejak awal. Berlaku untuk `Save`, `Add entry`, `Delete`, dan `Remove GPS` pada satu entri. Bila `Require a reason` dimatikan, kotak alasan tidak tampil dan perubahan disimpan tanpa alasan. Bila `Ask for confirmation` ikut dimatikan, perubahan langsung disimpan dan pesan di kanan atas memberi tahu hasil atau galatnya.
4. Pilih `Save settings`.

### Tab Support

1. Buka `Calendar` › `Timesheet Review` lalu pilih tab `Support`. Daftarnya berisi satu baris untuk setiap employee dan periode (tanggal 21 sampai 20) yang punya entri timesheet support, lengkap dengan jumlah tiket, hari, jam, status entri, dan pembaruan terakhir. Cari berdasarkan nama, ECI, atau nomor tiket, pilih periode atau status, lalu urutkan dan pindah halaman seperti pada tab `Project`.
2. Pilih satu baris, atau `View`. Halaman terbuka di `Daily review`, yang hanya menampilkan hari yang punya entri; akhir pekan dan hari libur diberi warna. Di atas daftar, pindah ke `Form preview` untuk melihat formulir persis seperti yang di-export.
3. Untuk menambah entri, pilih `Add entry` di atas tabel (tanggalnya dimulai dari hari pertama periode; ganti `Date` sesuai kebutuhan), atau tombol `+` pada hari yang sudah punya entri. Sebuah baris baru muncul: pilih tiket (ketik nomor atau subjek lalu pilih dari hasil pencarian), isi jam, `Presence` (`Onsite` atau `Remote`) dan `Activity Description`, lalu pilih `Save` dan tulis alasannya.
4. Untuk mengubah entri, ubah langsung barisnya. Baris yang diubah diberi warna dan tanda `Unsaved`; `Undo` mengembalikannya. Pilih `Save` pada baris itu, atau `Save all changes` untuk menyimpan semua baris yang berubah dengan satu alasan. Baris yang gagal disimpan tetap di layar beserta pesannya, baris lainnya tersimpan. Jika entri sudah `Approved`, pilih `Send for approval again` atau `Keep it Approved`. Tanpa fungsi edit, isiannya hanya bisa dibaca.
5. Untuk menghapus entri, pilih `Delete` pada barisnya, tulis alasan, lalu konfirmasi.
6. `Generate signature` dan `Remove signature` bekerja seperti pada tab `Project`. `Excel` dan `PDF` meminta konfirmasi dan menampilkan kotak `File name` yang terisi nama employee, `Support`, dan periode, serta bisa diubah. Setelah itu berkas A4 portrait diunduh. Jumlah halamannya mengikuti jumlah entri, dan judul tabel diulang di setiap halaman.
7. Dengan fungsi `Timesheet Review Support - Settings`, pilih `Settings` di daftar untuk menentukan `Approved By`, `SAP PM / Coordinator`, jabatan di bawah `Approved By`, panduan karakter tiap kolom, dan menyalakan nomor form.

## Yang terjadi berikutnya

Entri yang dikoreksi langsung tampil di formulir dan di export. Entri yang dikirim untuk persetujuan ulang menunggu di daftar persetujuan biasa pada `Timesheets`. Setiap perubahan tercatat di audit log, dan alasan yang Anda tulis ikut tersimpan.

## Aturan yang perlu diketahui

### Daftar

- Daftar hanya menampilkan timesheet project, dikelompokkan per employee, project, dan periode (tanggal 21 sampai 20). Entri tanpa project tidak ditampilkan.
- Tombol status menyisakan baris yang punya minimal satu entri dengan status itu. Satu baris bisa menampilkan beberapa status sekaligus.
- Filter periode dimulai pada `All periods`. Pencarian mencocokkan ECI, nama, atau nama project.

### Satu halaman

- Export `Project` selalu satu halaman A4 portrait. PDF memuat satu baris untuk setiap hari periode (28 sampai 31 baris); berkas Excel tetap 31 baris. Tidak ada kolom yang dipotong: teks yang terlalu panjang dicetak dengan huruf lebih kecil atau ditambah baris. Hanya teks yang sangat panjang, melebihi daya tampung satu halaman (sekitar 250 karakter untuk satu activity), yang diakhiri "...".
- Nama tidak pernah disingkat atau dijadikan inisial. `Personal Name`, `SAP Project Manager / Coordinator`, `Prepared By`, dan `Approved By` menampilkan nama lengkap; bila ruang sempit hurufnya mengecil, dan di kotak bagian atas nama boleh menjadi dua baris.
- Margin halaman 0,75 inci kiri dan kanan serta 0,25 inci atas dan bawah. Pada PDF `Project`, form dimulai di margin atas dan barisnya tetap rapat, sehingga bisa tersisa ruang di bawah tanda tangan.
- Nama berkas tidak boleh memuat `\ / : * ? " < > | %`; karakter itu diganti `-`. Nama lebih dari 150 karakter dipotong, dan kotak kosong memakai nama default.
- Batas awal 130 karakter untuk `Activity Detail` dan 28 untuk `Location`. Batas bisa diatur 20 sampai 130 dan 8 sampai 28.
- Bila sebuah entri punya titik GPS perangkat, alamatnya (atau koordinat) tampil di bawah `Location` pada daftar entri. Klik untuk membuka Google Maps di tab baru. Jarak dari lokasi project tampil bila project memilikinya. Export tidak mencetak tautan ini.
- `Quick choice` mengisi tata letak dan batas sekaligus. Untuk `Activity Detail`: satu baris 60 karakter, dua baris 130, atau show everything 130 (awal). Untuk `Location`: satu baris 28, satu baris 20, atau show everything 28 (awal). Mengetik angka lain atau mengganti tata letak melepas pilihan cepat, dan nilai Anda sendiri yang disimpan.
- `Layout on the export` diatur per kolom. `Show everything` (awal) memakai baris dan ukuran huruf sebanyak yang dibutuhkan. `One line` tetap satu baris dengan huruf mengecil; uraian muat sekitar 70 karakter di ukuran normal dan sekitar 95 di huruf terkecil, dan teks yang lebih panjang diakhiri "..." di PDF. `Up to two lines` tidak pernah memakai baris ketiga. Di Excel, `One line` mengecilkan huruf dan teks tetap lengkap.
- `Apply the limit when employees fill in a timesheet` awalnya mati untuk `Activity Detail` dan menyala untuk `Location`. Bila dinyalakan, timesheet `Project` menampilkan penghitung karakter dan tidak bisa disimpan melebihi batas. Entri lama yang teksnya tidak diubah tetap diterima.
- Pengaturan menerima batas yang lebih kecil tetapi tidak pernah lebih besar dari batas bawaan ini, karena batas yang lebih besar tidak muat dalam satu halaman.
- Baris dengan teks di atas batas diberi garis tepi pada pratinjau, dan penghitung di bawah kolom berubah oranye. Perpendek teksnya untuk memperbaiki. Entri lama yang lebih panjang dari batas tetap tersimpan apa adanya; batas hanya diperiksa saat teks itu Anda ubah.

### Isi bagian atas formulir

- `SAP Module`: level kualifikasi employee diikuti modul yang ditugaskan di tim project, misalnya `Junior - FI`.
- `SAP Project Role`: role di tim diikuti `Assignment Type`, misalnya `Member - Additional`.
- `Project ID`: hanya nama project. Deskripsi tidak dicetak. Nama yang lebih dari 60 karakter dipotong di batas kata terakhir. Sekitar 53 karakter muat satu baris; nama yang lebih panjang memakai baris kedua dengan huruf lebih kecil.
- `Customer`: kode customer diikuti namanya.

### Location

- `Presence` berisi `On-site` atau `Remote`. `Remote` memilih `Rumah` atau `Kantor EC`. `On-site` terisi `Location Name` project; berbeda dari form isi timesheet, reviewer boleh mengetik tempat lain (paling banyak sebatas batas `Location`). Project tanpa `Location Name` diketik. Entri `Hybrid` lama boleh tetap `Hybrid`, tetapi tidak ada entri yang bisa diubah menjadi `Hybrid`. Nilai lama tetap diterima selama `Presence` dan `Location` entri itu tidak diubah. `Use project location` mengganti teks lama dengan `Location Name`.
- `Remove GPS` di bawah tautan peta menghapus titik GPS sebuah entri, sehingga kotanya tidak lagi muncul di formulir. `Remove all GPS` melakukan hal yang sama untuk semua entri periode itu sekaligus, semua atau tidak sama sekali. Keduanya butuh `Timesheet Review - Edit` dan alasan, menghapus tanda tangan periode itu, dan status entri tetap. Perubahan yang belum disimpan di halaman hilang bila Anda melanjutkan, jadi halaman bertanya dulu. Titik yang dihapus tetap tersimpan, jadi `Undo (restore GPS)` mengembalikannya persis seperti semula, dan `Restore all GPS` melakukannya untuk seluruh periode. Memulihkan butuh `Timesheet Review - Edit`, menghapus lagi tanda tangan periode itu, dan mengikuti aturan alasan yang sama (`Restore all GPS` selalu butuh alasan). Bila employee kemudian mengisi titik GPS baru untuk entri itu, titik lama yang dihapus dibuang.
- Kota berasal dari alamat titik GPS. Alamat dicari sesaat setelah entri disimpan (biasanya dalam satu menit), jadi kota pada entri yang baru dibuat bisa muncul sedikit terlambat.
- Formulir dan export menambahkan kota dari GPS di belakang isian employee, misalnya `Rumah, Surabaya`. Kata `Kota`, `Kabupaten`, dan `Kab` tidak ditulis, jadi `Kota Bekasi` dan `Kabupaten Bekasi` sama-sama tampil sebagai `Bekasi`. Isian employee tidak diganti, dan alamat yang tidak dikenali diabaikan.
- Di `City name from GPS` pada `Settings`, tentukan terpisah apakah kota tampil di `Daily review`, `Form preview`, dan `Export`. Ketiganya menyala sejak awal. Bila `Daily review` dimatikan, daftar entri hanya menampilkan `View on map`. Perubahan ini tidak memengaruhi tanda tangan maupun titik GPS yang tersimpan.

### Cara satu hari menjadi satu baris

- Satu baris untuk setiap tanggal. Jika seseorang punya beberapa entri pada satu hari, `From` adalah jam mulai paling awal, `To` adalah jam selesai paling akhir, `Total` adalah jumlah durasi, dan aktivitasnya digabung dengan titik koma.
- `Presence` menampilkan `Onsite` jika ada entri onsite pada hari itu. Entri `hybrid` lama tampil `Hybrid`, dan nilai lain tampil `Remote`.
- `Total Days` menghitung tanggal yang punya minimal satu entri. `Total Hours` adalah jumlah semua durasi.

### Siapa yang tertulis di Approved By

- Dengan `Project Owner of the project` (awal), nama yang dipakai adalah `Project Owner` project itu. Bila project belum punya, atau tidak ada employee aktif dengan nama persis itu, dipakai `Default PM`.
- Dengan `Always the default PM below`, `Default PM` dipakai di semua project. Dengan `Project team`, urutannya Project Manager, Co Project Manager, Lead, lalu `Default PM`.
- Employee pemilik timesheet dilewati, jadi tidak ada yang menyetujui formnya sendiri.
- Kop menampilkan logo Eclectic dan judul `TIMESHEET PROJECT` di tengah. Halaman diberi watermark tipis `DATA CONFIDENTIAL TIMESHEET From ECLECTIC CONSULTING`; di Excel watermark hanya tampil pada print preview, hasil cetak, dan tampilan Page Layout.
- Di bawah setiap nama, export mencetak jabatannya. `Prepared By` menampilkan `SAP Consultant`, kecuali employee adalah `Project Manager`, `Co Project Manager`, `Project Admin`, atau `Coordinator Project` di tim project. `Approved By` menampilkan `Role printed under Approved By` dari `Settings` (maksimal 40 karakter, `Project Manager` bila kosong) untuk Project Owner dan `Default PM`. Dengan `Project team` yang tampil `Project Manager`, `Co Project Manager`, atau `Project Lead`.
- Kotak `SAP Project Manager / Coordinator` mengikuti pilihan yang sama: `Project Owner` (atau `Default PM` bila project belum punya), `Default PM`, atau Project Manager lalu Co Project Manager project. Nama belakang yang hanya berupa tanda baca tidak dicetak.

### Koreksi

- Setiap aksi punya fungsi sendiri di `Menu Access`: menambah entri butuh `Timesheet Review - Create`, mengubah butuh `Timesheet Review - Edit`, menghapus butuh `Timesheet Review - Delete`. Tanpa itu permintaan ditolak, bahkan bila dikirim langsung.
- Alasan minimal 3 karakter wajib untuk setiap simpan dan hapus, kecuali `Require a reason` dimatikan di `Settings` (menyala sejak awal). Pengaturan itu hanya untuk satu entri: `Save all changes` dan `Remove all GPS` selalu butuh alasan, dan pada `Save all changes` alasan yang sama dicatat untuk setiap baris di audit log. Bila `Require a reason` mati, audit log mencatat perubahan tanpa alasan. Alasan yang ditulis tetapi kurang dari 3 karakter tetap ditolak.
- `Save all changes` bersifat semua atau tidak sama sekali. Bila satu baris ditolak (misalnya tumpang tindih atau tanggal di luar periode), tidak ada yang tersimpan, pesan menyebut barisnya, dan Anda bisa memperbaikinya lalu mencoba lagi. Maksimal 60 baris sekali simpan. Baris yang disimpan bersamaan boleh bertukar jam tanpa bentrok satu sama lain, tetapi tidak boleh saling tumpang tindih.
- Tanggal harus berada di dalam periode yang dipilih, jam selesai harus lebih lambat dari jam mulai, dan employee harus anggota project.
- Jam tidak boleh tumpang tindih dengan entri Project atau Non Project lain milik employee yang sama pada hari yang sama (entri yang rejected tidak dihitung). Jam memakai format 24 jam, misalnya `09:00`.
- Pengaturan `Allow corrections in closed periods` menentukan apakah periode yang belum dibuka RPMO untuk project masih boleh dikoreksi. Bawaannya aktif. Bila dimatikan, menambah, mengubah, dan menghapus ditolak untuk periode itu. Aturan late access untuk employee tidak berlaku di sini.
- Entri baru yang ditambah di sini dimulai sebagai `Submitted`.
- Mengedit entri `Approved` mengikuti pilihan Anda di jendela. Bawaan di pengaturan adalah `Send for approval again`: status menjadi `Submitted` dan approver dikosongkan. Dengan `Keep it Approved`, status dan approver tetap.
- Ini berbeda dari halaman `Timesheets`, tempat entri submitted atau approved tidak bisa diedit.

### Tanda tangan

- `Generate signature` butuh `Timesheet Review - Signature`. Gambar selalu diambil dari master data employee milik orang yang tertulis di formulir, bukan milik orang yang menekan tombol. Orang yang menekan tombol dicatat.
- `Prepared By` diisi kecuali ada entri `Rejected` pada periode itu. `Approved By` diisi hanya setelah `Prepared By`, dan hanya bila semua entri `Approved`.
- Kotak dibiarkan kosong bila orang itu belum punya tanda tangan di master data employee. Tanda tangan ditambahkan di `My Signature` atau `Employee Signatures`. Tanda tangan yang masih berlaku tidak diganti.
- `Remove signature` mengosongkan kedua kotak periode itu.
- Pratinjau menampilkan gambarnya kepada orang yang memiliki `Timesheet Review - Signature` atau `Timesheet Review - Export`.
- Bila ada tanda tangan yang belum tersedia, export meminta konfirmasi lebih dulu dan menyebut siapa yang belum menandatangani beserta alasannya. Export tetap bisa dilanjutkan; kotaknya kosong.
- Mengoreksi, menambah, atau menghapus entri di sini membuat tanda tangan periode itu tidak berlaku lagi. Generate ulang setelah diperiksa.

- `Project Owner` tidak perlu menekan apa pun dan tidak harus menjadi anggota tim: tanda tangannya diambil dari master data saat tombol ditekan, setelah semua entri disetujui.

### Export dan pengaturan

- `Ask for confirmation` yang dimatikan hanya melewati jendela konfirmasi bila tidak ada alasan yang diminta. Jendela yang meminta alasan selalu muncul, begitu juga jendela untuk entri yang sudah `Approved`, karena di sana ada pilihan kirim ulang untuk persetujuan. Kedua pengaturan ini hanya berlaku di tab `Project`.
- Export butuh `Timesheet Review - Export`, pengaturan butuh `Timesheet Review - Settings`. Role `Timesheet Reviewer` memiliki semua fungsi kecuali `Settings`. Fungsi itu bisa diberikan ke role mana pun di `Menu Access`.
- Export memuat entri dengan semua status, jadi periksa baris status sebelum mengirim file.
- Halaman hanya terbuka untuk role yang diberi aksesnya di `Menu Access`. Menu baru aktif hanya untuk EC Administrator sampai dicentang untuk role lain.

### Tab Support

- Tab ini hanya menampilkan timesheet support: entri yang terhubung ke tiket dan tidak ke project. Judul formulirnya `Timesheet Tiket - Internal EC`, sesuai templat resmi.
- Setiap entri menjadi satu baris. `Total Days` menghitung tanggal yang punya entri dan `Total Hours` menjumlahkan semua durasi. Man day tidak diisi atau dicetak di sini: karyawan mengklaimnya di `Calendar` › `Claim Mandays`.
- `Customer` berasal dari tiket, `IO Number` dari Delivery Support yang terhubung ke tiket. Tertulis `-` bila tiket tidak punya support.
- Akses diatur di `Menu Access` untuk `Timesheet Review Support`: `View` membuka tab, `Create`, `Edit`, dan `Delete` mengizinkan tindakan itu pada entri. `Timesheet Review Support - Export`, `Timesheet Review Support - Signature`, dan `Timesheet Review Support - Settings` adalah fungsi terpisah. Role `Timesheet Support Reviewer` memegang semuanya kecuali `Settings`.
- Tanggal harus di dalam periode, jam selesai harus lebih besar dari jam mulai, dan tiket harus ada. Setiap simpan dan hapus wajib disertai alasan minimal 3 karakter yang tercatat di audit log.
- Jam tidak boleh bentrok dengan entri Project, Non Project, atau Support lain milik employee yang sama pada hari itu, dan total semua entri sehari paling banyak 16 jam. Aturannya sama dengan halaman `Timesheets`.
- Entri baru berstatus `Draft`, sehingga karyawan bisa mengklaimnya di `Calendar` › `Claim Mandays`. Mengubah entri `Approved` yang tidak sedang diklaim mengikuti pengaturan `Send for approval again` (entri kembali ke `Draft`) atau `Keep it Approved` yang dipakai di tab `Project`. Periode yang ditutup RPMO untuk support menolak perubahan, kecuali `Allow corrections in closed periods` menyala di pengaturan `Project`.
- Entri yang ada di klaim berstatus menunggu atau disetujui tidak bisa diubah atau dihapus di sini. Minta approver menolak klaimnya lebih dulu.
- `Prepared By` adalah employee itu sendiri dan terisi kecuali ada entri `Rejected`. `Approved By` adalah orang yang dipilih di `Settings`, terisi hanya setelah `Prepared By` dan bila semua entri `Approved`. Employee tidak pernah menyetujui timesheet-nya sendiri, jadi kotaknya kosong bila ia adalah approver yang dipilih. Setiap perubahan entri membuat tanda tangan tidak berlaku sampai di-generate lagi.
- Panduan karakter per kolom (bawaan: `ID Ticket` 12, `Customer` 60, `IO Number` 20, `Activity Description` 130) hanya memberi peringatan: teks yang lebih panjang diberi warna kuning, tetap tercetak utuh, dan membuat barisnya lebih tinggi. Saat teks sebuah entri diubah, `Activity Description` tidak boleh melebihi batasnya.
- Nomor form mati secara bawaan. Bila menyala, form mendapat nomor berikutnya saat pertama kali di-export, dengan bentuk seperti `TS-04/2026` (awalan, dua angka, tahun periode). Nomor itu tersimpan untuk employee dan periode tersebut dan tidak pernah dipakai dua kali.
- Export selalu A4 portrait dengan margin 0,75 inci kiri dan kanan serta 0,25 inci atas dan bawah. Teks tidak pernah dipotong.

## Pertanyaan umum

**Mengapa teks di export diakhiri "..."?** Teksnya terlalu panjang untuk `Layout on the export` yang dipilih, atau sangat panjang sekali. Ringkas entri, atau pilih `Show everything` di `Settings`.

**Mengapa `Approved By` menampilkan nama yang tidak saya duga?** Project belum punya `Project Owner`, atau namanya tidak cocok dengan satu employee aktif, jadi dipakai `Default PM`. Isi `Project Owner` atau ubah `Settings`.

**Mengapa seorang employee tidak muncul di daftar?** Daftar hanya memuat orang yang punya minimal satu entri timesheet project pada periode yang dipilih. Periksa filter periode dan project, atau pilih `Reset filters`.

**Mengapa seorang employee tidak muncul di tab `Support`?** Tab ini hanya menampilkan orang yang punya setidaknya satu entri yang terhubung ke tiket pada periode yang dipilih. Entri yang terhubung ke project ada di tab `Project`.

**Mengapa `Approved By` kosong pada formulir support?** Belum ada approver yang dipilih di `Settings`, approver-nya adalah employee pemilik formulir itu, atau orang tersebut belum punya tanda tangan di master data employee.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetReviewController.php, app/Services/TimesheetFormService.php, app/Exports/TimesheetProjectFormExport.php, resources/views/calendar/timesheet-review.blade.php, resources/views/calendar/timesheet-review-pdf.blade.php, database/migrations/2026_12_14_000001_add_timesheet_review_menu.php, database/migrations/2026_12_18_000001_add_timesheet_signature_generate.php, app/Services/TimesheetSignatureService.php, app/Http/Controllers/TimesheetReviewSupportController.php, app/Services/TimesheetSupportFormService.php, app/Services/TimesheetSupportSignatureService.php, app/Exports/TimesheetSupportFormExport.php, resources/views/calendar/partials/timesheet-review-support.blade.php, resources/views/calendar/timesheet-review-support-pdf.blade.php, database/migrations/2026_12_19_000002_add_timesheet_support_review_menu.php -->

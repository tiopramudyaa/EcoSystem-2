# Data uji Timesheet Review (server dev)

## Perintah

Isi data (aman diulang, data demo lama diganti, termasuk hasil uji sebelumnya):

    php artisan migrate
    php artisan db:seed --class=TimesheetDemoSeeder

Hapus semua data uji:

    php artisan db:seed --class=TimesheetDemoCleanupSeeder

Bila server dev memakai APP_ENV=production, seeder isi menolak berjalan. Jalankan dengan:

    ALLOW_TIMESHEET_DEMO=1 php artisan db:seed --class=TimesheetDemoSeeder --force

Jangan pernah menjalankannya di server yang dipakai untuk pekerjaan sebenarnya.

## Akun (password semua: password123)

| Username | Nama | Dipakai untuk |
|---|---|---|
| DEMO11, DEMO12 | Andi Pratama, Sari Wulandari | Konsultan, tahap demo 1 (project TSDEMO-01) |
| DEMO21, DEMO22 | Budi Santoso, Citra Anggraini | Konsultan, tahap demo 2 (project TSDEMO-02) |
| DEMO31, DEMO32 | Dimas Nugroho, Eka Puspitasari | Konsultan, tahap demo 3 (project TSDEMO-03) |
| DEMOPM | Rina Kartika | Approve timesheet |
| DEMOFER | Ferdinand Demo | Project Owner (penanda tangan `Approved By`), Delivery Project |
| DEMOREV | Dewi Lestari | Timesheet Review: lihat, koreksi, tanda tangan, export |
| DEMOADMIN | Agus Setiawan | Sama seperti DEMOREV, ditambah Settings dan Employee Signatures |

Akun berakhiran 2 sudah bertanda tangan untuk periode lalu. Akun berakhiran 1 dibiarkan untuk mencoba `Generate signature`.

## Isi data

- 3 project demo (TSDEMO-01 sampai 03) dengan planning dan activity, 1 customer demo.
- Periode lalu terisi penuh pada hari kerja dan sudah approved.
- Periode berjalan terisi sampai kemarin; 5 hari kerja terakhir masih submitted.
- Seluruh isi adalah data karangan. Skenario uji ada di `../6-uat/Panduan_UAT.html`.

## Yang perlu diperhatikan

- Password akun uji mudah ditebak. Hapus data uji setelah selesai.
- DEMOPM, DEMOREV, dan DEMOADMIN dapat melihat atau mengubah data karyawan lain di server itu sesuai izinnya.
- Josephine dan Arbin bisa melihat data demo dengan akun mereka sendiri bila sudah diberi role Timesheet Reviewer.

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
| DEMO01 | Andi Pratama | Isi timesheet; periode lalu sudah bertanda tangan lengkap |
| DEMO02 | Sari Wulandari | Isi timesheet; periode lalu baru ditandatangani karyawan |
| DEMO03 | Budi Santoso | Isi timesheet; belum ada tanda tangan (project kedua) |
| DEMOPM | Rina Kartika | Approve timesheet dan tanda tangan Approved By |
| DEMOREV | Dewi Lestari | Timesheet Review: lihat, koreksi, export |
| DEMOADMIN | Agus Setiawan | Sama seperti DEMOREV, ditambah Settings dan Employee Signatures |

## Isi data

- 2 project demo dengan planning dan activity, 1 customer demo.
- Periode lalu terisi penuh pada hari kerja dan sudah approved.
- Periode berjalan terisi sampai tanggal seeder dijalankan; 5 hari kerja terakhir masih submitted.
- Seluruh isi adalah data karangan.

## Yang perlu diperhatikan

- Password akun uji mudah ditebak. Hapus data uji setelah selesai.
- DEMOPM, DEMOREV, dan DEMOADMIN dapat melihat atau mengubah data karyawan lain di server itu sesuai izinnya.
- Josephine dan Arbin bisa melihat data demo dengan akun mereka sendiri bila sudah diberi role Timesheet Reviewer.

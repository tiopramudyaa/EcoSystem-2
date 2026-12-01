<?php

/**
 * Setelan menu Contract (HR & General → Contract) - HC-D66.
 *
 * Semua nilai di sini DIPAKAI oleh App\Services\Contracts\ContractService / App\Support\Contracts\ContractRules;
 * tidak ada setelan mati.
 */
return [

    /*
     * Nomor kontrak: {PREFIX}/{TAHUN}/{BULAN}/{KODE}{URUT}, mis. SPKWT/2026/10/010001.
     * URUT berjalan per (jenis, tahun) dan tidak pernah dipakai ulang. KODE = 2 digit kode unit.
     * ⚠ Arti dua digit setelah bulan di ESH tidak dapat dipastikan dari tangkapan layar (nilai 01-07 pada PKWT tidak
     * cocok dengan departemen/tanggal) - nilai bawaan "01" menunggu konfirmasi pemilik.
     */
    'number' => [
        'unit_code' => '01',
        'digits'    => 4,
        'prefixes'  => ['PKWT' => 'SPKWT', 'PKWTT' => 'SPKWTT', 'INTERNSHIP' => 'SPM', 'ADDENDUM' => 'ADD', 'EXTERNAL' => 'PKS'],
    ],

    /*
     * Kapan data induk karyawan + dokumen minimum (daftar `readiness` di bawah) harus lengkap:
     *   activate  Draft bebas dibuat; status Active hanya bila data 100% (keputusan pemilik 7 Okt 2026, HC-D66)
     *   create    seperti ESH: Add Contract tertutup sampai data 100%
     *   off       kartu kesiapan hanya informasi
     * Dibaca ContractService (server); layar hanya mengikuti.
     */
    'readiness_gate' => 'activate',

    /**
     * Meterai (bea meterai Rp 10.000). Placeholder {{meterai}} mencetak kotak bergaris putus-putus tempat meterai ditempel
     * (metode 1: unduh → tempel → unggah salinan). Ukuran kotak dan teksnya diatur di sini; letaknya diatur di template
     * (letakkan {{meterai}} di sel/paragraf mana pun, rata kiri/tengah/kanan).
     */
    'stamp' => [
        'label'         => 'MATERAI',
        'value'         => 'Rp 10.000',
        'width_cm'      => 3.4,
        'height_cm'     => 2.2,
        'upload_max_kb' => 10240,
    ],

    /**
     * Penandatanganan (setelah e-stamp): tanda tangan master data digambar di dasar SETIAP halaman PDF bermeterai.
     * Ukuran dalam milimeter; tiap penandatangan mendapat satu kotak, disusun dari kanan.
     * `remind_days` = berapa hari sebelum tenggat pengingat dikirim (command contracts:signing-reminders).
     */
    'signing' => [
        'slot_width_mm'  => 30,
        'slot_height_mm' => 11,
        'bottom_mm'      => 14,
        'right_mm'       => 10,
        'remind_days'    => 2,
    ],

    /** Kontrak aktif yang berakhir dalam sekian hari ditandai "Ending soon" di daftar. */
    'expiring_soon_days' => 30,

    /** Kontrak PKWT maksimal 5 tahun (PP 35/2021) - dihitung dalam bulan; server menolak lebih panjang. */
    'pkwt_max_months' => 60,

    /**
     * Syarat minimum sebelum kontrak dibuat. `check` dipahami ContractService::readiness():
     *   identification:<TIPE> · address:<kolom> · hr:<kolom> · bank:<kolom> · attachment:<kata kunci>
     * `attachment` boleh memuat beberapa kata kunci dipisah "|" (mis. KK|Kartu Keluarga): dokumen dikenali dari jenis, judul, atau nama
     * berkasnya. `optional => true` = tampil di kartu tetapi TIDAK menghalangi dan tidak dihitung dalam persen.
     * `for => 'internal'` = hanya berlaku bagi karyawan INTERNAL (kontrak External memakai ContractService yang sama dan tidak ikut disyaratkan).
     * Revisi UAT 26 Okt 2026: + NPWP, BPJS Kesehatan, BPJS Ketenagakerjaan, dokumen CV dan Ijazah; kartu NPWP opsional.
     */
    'readiness' => [
        ['key' => 'nik',            'label' => 'NIK',                     'check' => 'identification:KTP',          'section' => 'identification'],
        ['key' => 'npwp',           'label' => 'NPWP number',             'check' => 'identification:NPWP',         'section' => 'identification', 'for' => 'internal'],
        ['key' => 'bpjs_kes',       'label' => 'BPJS Kesehatan number',   'check' => 'identification:BPJS_KESEHATAN',        'section' => 'identification', 'for' => 'internal'],
        ['key' => 'bpjs_tk',        'label' => 'BPJS Ketenagakerjaan number', 'check' => 'identification:BPJS_KETENAGAKERJAAN', 'section' => 'identification', 'for' => 'internal'],
        ['key' => 'cell_phone',     'label' => 'Mobile number',           'check' => 'address:cell_phone',          'section' => 'address'],
        ['key' => 'email_personal', 'label' => 'Personal email',          'check' => 'address:email_personal',      'section' => 'address'],
        ['key' => 'street',         'label' => 'Domicile address',        'check' => 'address:street',              'section' => 'address'],
        ['key' => 'city',           'label' => 'City',                    'check' => 'address:city',                'section' => 'address'],
        ['key' => 'region',         'label' => 'Province',                'check' => 'address:region',              'section' => 'address'],
        ['key' => 'emergency_name', 'label' => 'Emergency contact name',  'check' => 'hr:emergency_contact_name',   'section' => 'family', 'for' => 'internal'],
        ['key' => 'emergency_rel',  'label' => 'Emergency contact relation', 'check' => 'hr:emergency_contact_relation', 'section' => 'family', 'for' => 'internal'],
        ['key' => 'bank_name',      'label' => 'Bank name',               'check' => 'bank:bank_name',              'section' => 'bank'],
        ['key' => 'bank_account',   'label' => 'Account number',          'check' => 'bank:account_number',         'section' => 'bank'],
        ['key' => 'bank_holder',    'label' => 'Account holder name',     'check' => 'bank:account_holder',         'section' => 'bank'],
        ['key' => 'doc_ktp',        'label' => 'KTP document',            'check' => 'attachment:KTP',              'section' => 'attachment'],
        ['key' => 'doc_kk',         'label' => 'Kartu Keluarga (KK) document', 'check' => 'attachment:KK|Kartu Keluarga', 'section' => 'attachment'],
        ['key' => 'doc_cv',         'label' => 'Curriculum Vitae (CV) document', 'check' => 'attachment:CV|Curriculum Vitae|Resume', 'section' => 'attachment', 'for' => 'internal'],
        ['key' => 'doc_ijazah',     'label' => 'Ijazah (diploma) document', 'check' => 'attachment:Ijazah|Diploma',  'section' => 'attachment', 'for' => 'internal'],
        ['key' => 'doc_npwp',       'label' => 'NPWP card document (optional)', 'check' => 'attachment:NPWP',        'section' => 'attachment', 'optional' => true, 'for' => 'internal'],
    ],
    /*
     * Peringatan kontrak berakhir di banner atas semua halaman. Muncul untuk siapa pun yang punya izin menu pada
     * `audiences` (diatur di Role & permission, bukan per nama role). Jendela = yang lebih besar antara `min_days`
     * dan setelan "Ending soon" (Management → Employee Master Settings → Contract).
     */
    'expiry_alert' => [
        'enabled'    => true,
        'min_days'   => 90, // 3 bulan (D-90) sebelum kontrak berakhir
        // Notifikasi lonceng harian ke pemegang menu: paling sering sekali per orang per cakupan per `remind_every_days` hari.
        'remind_every_days' => 7,
        'cache_secs' => 600,
        // scope => [slug menu yang dibutuhkan, nama route tujuan]
        'audiences'  => [
            'internal' => ['slug' => 'general.contracts.list',     'route' => 'general.contracts.list'],
            'external' => ['slug' => 'general.external.contracts', 'route' => 'general.external.contracts.dashboard'],
        ],
    ],
];

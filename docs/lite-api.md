# EcoSystem Lite API - Dokumentasi Integrasi

> Versi: 1.0  
> Base URL: `https://<your-domain>/api/lite`  
> Format data: `application/json`

---

## Daftar Isi

1. [Mekanisme Autentikasi](#1-mekanisme-autentikasi)
2. [Alur Penggunaan API](#2-alur-penggunaan-api)
3. [Endpoint Auth](#3-endpoint-auth)
    - [POST /auth/login](#31-post-authlogin)
    - [POST /auth/logout](#32-post-authlogout)
    - [GET /auth/me](#33-get-authme)
4. [Endpoint Dashboard](#4-endpoint-dashboard)
    - [GET /dashboard](#41-get-dashboard)
5. [Endpoint Tiket](#5-endpoint-tiket)
    - [GET /tickets](#51-get-tickets)
    - [GET /tickets/statistics](#52-get-ticketsstatistics)
    - [GET /tickets/{id}](#53-get-ticketsid)
    - [PATCH /tickets/{id}/status](#54-patch-ticketsidstatus)
    - [GET /tickets/{ticketId}/messages](#55-get-ticketsticketidmessages)
    - [POST /tickets/{ticketId}/messages](#56-post-ticketsticketidmessages)
    - [POST /tickets/{ticketId}/messages/{messageId}/internal-note](#57-post-ticketsticketidmessagesmessageidinternal-note)
    - [DELETE /tickets/{ticketId}/messages/{messageId}/internal-note](#58-delete-ticketsticketidmessagesmessageidinternal-note)
    - [GET /tickets/my](#59-get-ticketsmy)
    - [GET /employees/mentionable](#510-get-employeesmentionable)
    - [Customer Mandays Approval](#customer-mandays-approval-511-sampai-514)
    - [GET /customer-mandays/approvals](#511-get-customer-mandaysapprovals)
    - [GET /tickets/{ticketId}/customer-mandays](#512-get-ticketsticketidcustomer-mandays)
    - [POST /tickets/{ticketId}/customer-mandays/approve](#513-post-ticketsticketidcustomer-mandaysapprove)
    - [POST /tickets/{ticketId}/customer-mandays/reject](#514-post-ticketsticketidcustomer-mandaysreject)
6. [Endpoint Profil](#6-endpoint-profil)
    - [GET /profile](#61-get-profile)
    - [PATCH /profile/change-password](#62-patch-profilechange-password)
7. [Endpoint Notifikasi](#7-endpoint-notifikasi)
    - [GET /notifications](#71-get-notifications)
    - [GET /notifications/unread-count](#72-get-notificationsunread-count)
    - [PUT /notifications/{id}/read](#73-put-notificationsidread)
    - [PUT /notifications/read-all](#74-put-notificationsread-all)
    - [DELETE /notifications/{id}](#75-delete-notificationsid)
    - [DELETE /notifications/bulk-delete](#76-delete-notificationsbulk-delete)
8. [Kode Status HTTP](#8-kode-status-http)
9. [Daftar Nilai Enum](#9-daftar-nilai-enum)
10. [Catatan Penting](#10-catatan-penting)

---

## 1. Mekanisme Autentikasi

Lite API mendukung dua mekanisme autentikasi:

### a) Bearer Token (Disarankan untuk SPA)

Setelah login berhasil, gunakan nilai `data.token` dari respons login sebagai Bearer token pada setiap request yang membutuhkan autentikasi.

```
Authorization: Bearer <token>
```

**Format token:** `base64(ECI|timestamp|employee|signature)`, bertanda tangan HMAC-SHA256 dengan `APP_KEY`. Klien harus memperlakukan token sebagai nilai buram (jangan di-decode atau dibuat sendiri). Token tanpa tanda tangan yang sah ditolak dengan 401.  
**Masa berlaku:** 24 jam dari waktu login.

### b) Session Cookie (Untuk Web App tradisional)

Browser akan otomatis menyimpan dan mengirim session cookie (`ecosystem-session`) setelah login. Tidak perlu konfigurasi tambahan.

### Endpoint Publik (Tidak perlu autentikasi)

| Endpoint                    | Keterangan                                      |
| --------------------------- | ----------------------------------------------- |
| `POST /api/lite/auth/login` | Login - satu-satunya endpoint tanpa autentikasi |

### Semua Endpoint Lain

Wajib menyertakan salah satu dari:

- Header `Authorization: Bearer <token>`, **atau**
- Session cookie yang valid dari browser

---

## 2. Alur Penggunaan API

```
1. POST /api/lite/auth/login
   → Terima token + userData

2. Simpan token di frontend (localStorage / memory)

3. Setiap request berikutnya:
   → Tambahkan header: Authorization: Bearer <token>

4. Jika response 401 Unauthorized:
   → Token expired atau tidak valid
   → Arahkan user ke halaman login

5. Saat user logout:
   → POST /api/lite/auth/logout
   → Hapus token dari frontend
```

---

## 3. Endpoint Auth

### 3.1 POST /auth/login

Login ke sistem. Mengembalikan token dan data user.

**Method:** `POST`  
**URL:** `/api/lite/auth/login`  
**Auth:** Tidak diperlukan  
**Rate Limit:** 5 request/menit per IP

#### Request Headers

| Header       | Value              | Wajib |
| ------------ | ------------------ | ----- |
| Content-Type | `application/json` | Ya    |

#### Request Body

| Field      | Type      | Wajib | Deskripsi                                 |
| ---------- | --------- | ----- | ----------------------------------------- |
| `email`    | `string`  | Ya    | Email, username (ECI), atau nomor telepon |
| `password` | `string`  | Ya    | Password (min 6 karakter)                 |
| `remember` | `boolean` | Tidak | Aktifkan remember-me cookie               |

#### Contoh Request

```json
{
    "email": "john.doe@company.com",
    "password": "secretpassword123",
    "remember": false
}
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Login successful",
    "data": {
        "token": "RUNJTDE3fDE3NTExMjM0NTZ8ZW1wbG95ZWU=",
        "user": {
            "id": 42,
            "type": "employee",
            "employee_type": "Internal",
            "eci": "ECI017",
            "name": "John Doe",
            "nick_name": "John",
            "email": "john.doe@company.com",
            "phone": "081234567890",
            "position": "Consultant",
            "department": "IT Services",
            "role": {
                "id": 2,
                "name": "Delivery Support User"
            },
            "role_ids": [2],
            "roles": [{ "id": 2, "name": "Delivery Support User" }]
        }
    }
}
```

#### Contoh Response: Akun Baru - Harus Ganti Password (200)

```json
{
    "success": true,
    "require_password_change": true,
    "message": "Please check your email to set up your new password.",
    "email": "jo**@company.com"
}
```

> **Catatan:** Jika `require_password_change: true`, arahkan user ke halaman password setup. Token tidak dikembalikan pada kondisi ini.

#### Contoh Response Error (401)

```json
{
    "success": false,
    "message": "Invalid email or password"
}
```

#### Contoh Response Error (403)

```json
{
    "success": false,
    "message": "Your account does not have access to this system. Please contact your administrator."
}
```

#### Contoh Response Error Validasi (422)

```json
{
    "success": false,
    "message": "The email field is required.",
    "errors": {
        "email": ["The email field is required."],
        "password": ["The password field is required."]
    }
}
```

---

### 3.2 POST /auth/logout

Logout dari sistem. Menghapus session dan mencatat aktivitas logout.

**Method:** `POST`  
**URL:** `/api/lite/auth/logout`  
**Auth:** Diperlukan

#### Request Headers

| Header        | Value              | Wajib                        |
| ------------- | ------------------ | ---------------------------- |
| Authorization | `Bearer <token>`   | Ya (jika tidak pakai cookie) |
| Content-Type  | `application/json` | Ya                           |

#### Contoh Request

```
POST /api/lite/auth/logout
Authorization: Bearer RUNJTDE3fDE3NTExMjM0NTZ8ZW1wbG95ZWU=
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Logout successful"
}
```

#### Contoh Response Error (500)

```json
{
    "success": false,
    "message": "An error occurred during logout"
}
```

---

### 3.3 GET /auth/me

Mengambil data user yang sedang login berdasarkan token atau session.

**Method:** `GET`  
**URL:** `/api/lite/auth/me`  
**Auth:** Diperlukan

#### Request Headers

| Header        | Value            | Wajib                        |
| ------------- | ---------------- | ---------------------------- |
| Authorization | `Bearer <token>` | Ya (jika tidak pakai cookie) |

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": {
        "id": 42,
        "type": "employee",
        "employee_type": "Internal",
        "eci": "ECI017",
        "name": "John Doe",
        "nick_name": "John",
        "email": "john.doe@company.com",
        "phone": "081234567890",
        "position": "Consultant",
        "department": "IT Services",
        "role": {
            "id": 2,
            "name": "Delivery Support User"
        },
        "role_ids": [2],
        "roles": [{ "id": 2, "name": "Delivery Support User" }]
    }
}
```

#### Contoh Response Error (401)

```json
{
    "success": false,
    "message": "Unauthenticated"
}
```

---

## 4. Endpoint Dashboard

### 4.1 GET /dashboard

Mengambil data dashboard yang disesuaikan berdasarkan role user yang sedang login.

**Method:** `GET`  
**URL:** `/api/lite/dashboard`  
**Auth:** Diperlukan

#### Request Headers

| Header        | Value            | Wajib                        |
| ------------- | ---------------- | ---------------------------- |
| Authorization | `Bearer <token>` | Ya (jika tidak pakai cookie) |

#### Contoh Response Sukses (200) - EC Administrator

```json
{
    "success": true,
    "data": {
        "employee": 120,
        "customers": 85,
        "active_projects": 12,
        "total_tickets": 450,
        "ticket_stats": {
            "total": 450,
            "open": 40,
            "inprocess": 60,
            "waiting_on_customer": 15,
            "waiting_on_3rd_party": 8,
            "waiting_to_confirmation": 5,
            "hold": 10,
            "cancelled": 20,
            "closed": 292
        },
        "ticket_chart": {
            "labels": ["08 Jun", "09 Jun", "..."],
            "data": [3, 5, 2, 8]
        },
        "recent_tickets": [
            {
                "ticket_id": 101,
                "ticket_number": "TKT-2024-001",
                "description": "Tidak bisa login ke sistem",
                "status": "open",
                "ticket_priority": "High",
                "created_at": "2024-06-15T10:30:00.000000Z",
                "customer_name": "PT. ABC Indonesia",
                "pic_name": "Jane Smith"
            }
        ],
        "team_load": [
            {
                "employee_id": 12,
                "name": "Jane Smith",
                "open_count": 8
            }
        ],
        "staging_pending": 3,
        "sla_summary": {
            "total": 430,
            "met": 380,
            "breached": 20,
            "compliance_rate": 95.0
        }
    }
}
```

#### Data Dashboard Per Role

| Field                | Admin | EC User | DS Head | Helpdesk | DS Manager | DS User |
| -------------------- | :---: | :-----: | :-----: | :------: | :--------: | :-----: |
| `ticket_stats`       |   ✓   |    ✓    |    ✓    |    ✓     |     ✓      |    ✓    |
| `ticket_chart`       |   ✓   |    ✓    |    ✓    |    ✓     |     ✓      |    ✓    |
| `recent_tickets`     |   ✓   |    ✓    |    ✓    |    ✓     |     ✓      |    ✓    |
| `team_load`          |   ✓   |    ✓    |    ✓    |    -     |     ✓      |    -    |
| `sla_summary`        |   ✓   |    ✓    |    ✓    |    ✓     |     ✓      |    -    |
| `staging_pending`    |   ✓   |    ✓    |    -    |    ✓     |     -      |    -    |
| `unassigned_count`   |   -   |    -    |    -    |    ✓     |     ✓      |    -    |
| `very_high_count`    |   -   |    -    |    -    |    ✓     |     ✓      |    ✓    |
| `priority_breakdown` |   -   |    -    |    -    |    ✓     |     ✓      |    ✓    |
| `urgent_tickets`     |   -   |    -    |    -    |    ✓     |     ✓      |    ✓    |
| `as_pic_count`       |   -   |    -    |    -    |    -     |     -      |    ✓    |
| `active_count`       |   -   |    -    |    -    |    -     |     -      |    ✓    |
| `timesheet_pending`  |   -   |    -    |    ✓    |    -     |     -      |    -    |

---

## 5. Endpoint Tiket

### 5.1 GET /tickets

Mengambil daftar tiket dengan role-based filtering dan pagination.

**Method:** `GET`  
**URL:** `/api/lite/tickets`  
**Auth:** Diperlukan

#### Query Parameters

| Parameter  | Type      | Wajib | Deskripsi                                   |
| ---------- | --------- | ----- | ------------------------------------------- |
| `page`     | `integer` | Tidak | Nomor halaman (default: 1)                  |
| `per_page` | `integer` | Tidak | Jumlah per halaman (default: 20, max: 100)  |
| `status`   | `string`  | Tidak | Filter berdasarkan status tiket             |
| `priority` | `string`  | Tidak | Filter berdasarkan prioritas                |
| `search`   | `string`  | Tidak | Cari berdasarkan nomor atau deskripsi tiket |

#### Contoh Request

```
GET /api/lite/tickets?page=1&per_page=20&status=open&search=login
Authorization: Bearer <token>
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": [
        {
            "ticket_id": 101,
            "ticket_number": "TKT-2024-001",
            "description": "Tidak bisa login ke sistem",
            "ticket_priority": "High",
            "ticket_type": "Incident",
            "status": "open",
            "start_date": "2024-06-15",
            "end_date": null,
            "last_message_at": "2024-06-15T12:00:00.000000Z",
            "created_at": "2024-06-15T10:30:00.000000Z",
            "updated_at": "2024-06-15T12:00:00.000000Z",
            "customer": {
                "customer_id": 5,
                "customer_name": "PT. ABC Indonesia",
                "customer_code": "ABC001"
            },
            "pic": {
                "employee_id": 12,
                "employee_name": "Jane"
            },
            "members": [{ "employee_id": 15, "employee_name": "Bob" }],
            "sla": {
                "resolution_status": "pending",
                "resolution_due_at": "2024-06-17T10:30:00.000000Z",
                "response_status": "met"
            },
            "delivery": {
                "delivery_id": 7,
                "delivery_name": "MO CR LPPNPI 2025 - 2027",
                "delivery_type": "MO",
                "client_name": "Airnav Indonesia",
                "delivery_label": "MO CR LPPNPI 2025 - 2027 (Airnav Indonesia), MO"
            }
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 20,
        "total": 45,
        "last_page": 3
    }
}
```

`delivery` berisi info delivery support tempat tiket ini ditangani (relasi
via `delivery_support_activities`). Bernilai `null` jika tiket belum
di-assign ke delivery manapun.

| Field            | Deskripsi                                                                        |
| ---------------- | --------------------------------------------------------------------------------- |
| `delivery_id`    | ID delivery support (`delivery_support.id`)                                       |
| `delivery_name`  | Nama delivery support (`delivery_support.name`)                                   |
| `delivery_type`  | Tipe delivery support (`delivery_support.type`)                                   |
| `client_name`    | Nama customer/client pemilik delivery support                                     |
| `delivery_label` | Label gabungan siap-pakai untuk UI, format sama dengan dropdown "Assign to Delivery Support" di web: `"{delivery_name} ({client_name}), {delivery_type}"` |

#### Perilaku Berdasarkan Role

| Role                     | Tiket yang Ditampilkan                          |
| ------------------------ | ----------------------------------------------- |
| EC Administrator         | Semua tiket                                     |
| EC User                  | Semua tiket                                     |
| Delivery Support Head    | Semua tiket                                     |
| Delivery Helpdesk        | Semua tiket                                     |
| Delivery Support Manager | Semua tiket                                     |
| Delivery Support User    | Hanya tiket yang belum di-assign (unassigned)   |
| External Employee        | Hanya tiket di mana dia adalah PIC atau anggota |

---

### 5.2 GET /tickets/statistics

Mengambil ringkasan jumlah tiket per status.

**Method:** `GET`  
**URL:** `/api/lite/tickets/statistics`  
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": {
        "total": 450,
        "open": 40,
        "inprocess": 60,
        "waiting_on_customer": 15,
        "waiting_on_3rd_party": 8,
        "waiting_to_confirmation": 5,
        "hold": 10,
        "cancelled": 20,
        "closed": 292
    }
}
```

---

### 5.3 GET /tickets/{id}

Mengambil detail lengkap satu tiket berdasarkan ID.

`to_emails` dan `cc_emails` adalah penerima email yang **tersimpan terakhir**
di tiket ini (hasil reply sebelumnya, dari web maupun mobile) - dipakai untuk
pre-fill composer reply. Kirim balik nilai yang sama (atau daftar baru) di
`to_emails`/`cc_emails` saat `POST /tickets/{ticketId}/messages` untuk
mempertahankan/mengubahnya - lihat [5.6](#56-post-ticketsticketidmessages).

**Method:** `GET`  
**URL:** `/api/lite/tickets/{id}`  
**Auth:** Diperlukan

#### Aturan Akses

| User | Hasil |
| ---- | ----- |
| Semua user Lite yang login, termasuk yang **bukan** PIC atau member tiket (misalnya penyetuju Customer Mandays) | `200` |
| Tiket tersembunyi (`is_hidden`) untuk user selain EC Administrator | `404` |
| Tiket tidak ada | `404` |

Tidak ada pemeriksaan PIC atau member di endpoint ini. Jadi penyetuju Customer
Mandays yang membuka tiket dari [5.11](#511-get-customer-mandaysapprovals) atau dari
detail proposal [5.12](#512-get-ticketsticketidcustomer-mandays) selalu dapat
memuat detail tiketnya. Yang dibatasi hanya isi blok `customer_mandays`, yang
bernilai `null` bila user tidak berhak melihat Customer Mandays (aturan sama
dengan 5.12). Aksi lain tetap punya aturannya sendiri: ubah status
([5.4](#54-patch-ticketsidstatus)), kirim pesan ([5.6](#56-post-ticketsticketidmessages)),
dan internal note ([5.7](#57-post-ticketsticketidmessagesmessageidinternal-note) dan 5.8).

#### Path Parameters

| Parameter | Type      | Deskripsi |
| --------- | --------- | --------- |
| `id`      | `integer` | ID tiket  |

#### Contoh Request

```
GET /api/lite/tickets/101
Authorization: Bearer <token>
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": {
        "ticket_id": 101,
        "ticket_number": "TKT-2024-001",
        "description": "Tidak bisa login ke sistem",
        "ticket_priority": "High",
        "ticket_type": "Incident",
        "status": "open",
        "scale": "Small",
        "channel": "web",
        "man_days": 2,
        "progress_percentage": 30.0,
        "wait_close": false,
        "start_date": "2024-06-15",
        "end_date": null,
        "last_message_at": "2024-06-15T12:00:00.000000Z",
        "last_customer_reply_at": "2024-06-15T11:00:00.000000Z",
        "last_agent_reply_at": "2024-06-15T12:00:00.000000Z",
        "created_at": "2024-06-15T10:30:00.000000Z",
        "updated_at": "2024-06-15T12:00:00.000000Z",
        "customer": {
            "customer_id": 5,
            "customer_name": "PT. ABC Indonesia",
            "customer_code": "ABC001"
        },
        "end_customer_id": null,
        "end_customer_name": null,
        "to_emails": ["customer@company.com"],
        "cc_emails": [{ "address": "manager@company.com", "name": "Manager" }],
        "pic": {
            "employee_id": 12,
            "employee_name": "Jane"
        },
        "members": [{ "employee_id": 15, "employee_name": "Bob" }],
        "sla": {
            "resolution_status": "pending",
            "resolution_due_at": "2024-06-17T10:30:00.000000Z",
            "response_status": "met"
        },
        "delivery": {
            "delivery_id": 7,
            "delivery_name": "MO CR LPPNPI 2025 - 2027",
            "delivery_type": "MO",
            "client_name": "Airnav Indonesia",
            "delivery_label": "MO CR LPPNPI 2025 - 2027 (Airnav Indonesia), MO"
        },
        "sla_detail": {
            "target_response_hours": 4,
            "response_time_hours": 1.5,
            "response_status": "met",
            "target_resolution_hours": 48,
            "resolution_due_at": "2024-06-17T10:30:00.000000Z",
            "resolution_time_hours": null,
            "resolution_status": "pending"
        },
        "customer_mandays": {
            "mandays_id": 812,
            "version": 1,
            "status": "pending_approval",
            "total_mandays": 5,
            "step_order": 1,
            "waiting_step": "Admin Approval",
            "can_act": true
        }
    }
}
```

`customer_mandays` adalah ringkasan proposal Customer Mandays terbaru. Nilainya
`null` bila user tidak berhak melihat bagian ini (aturan sama dengan web, lihat
[5.11](#511-get-customer-mandaysapprovals)). Bila berhak tetapi belum ada
proposal, `status` bernilai `none` dan field lain `null`. Tampilkan tombol
**Approve** / **Reject** hanya bila `can_act` bernilai `true`, lalu buka detailnya
lewat [5.12](#512-get-ticketsticketidcustomer-mandays).

#### Contoh Response Error (404)

```json
{
    "success": false,
    "message": "Ticket not found."
}
```

---

### 5.4 PATCH /tickets/{id}/status

Mengubah status tiket. Hanya role tertentu yang diizinkan.

**Method:** `PATCH`  
**URL:** `/api/lite/tickets/{id}/status`  
**Auth:** Diperlukan

**Role yang diizinkan:** EC Administrator, Delivery Support Head, Delivery Helpdesk, Delivery RPMO Head, Delivery Support Manager

#### Path Parameters

| Parameter | Type      | Deskripsi |
| --------- | --------- | --------- |
| `id`      | `integer` | ID tiket  |

#### Request Body

| Field    | Type     | Wajib | Deskripsi                                  |
| -------- | -------- | ----- | ------------------------------------------ |
| `status` | `string` | Ya    | Status baru tiket (lihat enum di bagian 8) |

#### Contoh Request

```json
{
    "status": "inprocess"
}
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Ticket status updated successfully.",
    "data": {
        "ticket_id": 101,
        "old_status": "open",
        "new_status": "inprocess"
    }
}
```

#### Contoh Response Error (403)

```json
{
    "success": false,
    "message": "You do not have permission to update ticket status."
}
```

---

### 5.5 GET /tickets/{ticketId}/messages

Mengambil semua pesan (percakapan) untuk satu tiket.

**Method:** `GET`  
**URL:** `/api/lite/tickets/{ticketId}/messages`  
**Auth:** Diperlukan

#### Aturan Akses

Sama dengan [5.3](#53-get-ticketsid):

| User | Hasil |
| ---- | ----- |
| Semua user Lite yang login, termasuk yang **bukan** PIC atau member tiket (misalnya penyetuju Customer Mandays yang membuka room chat dari detail proposal) | `200` |
| Tiket tersembunyi (`is_hidden`) untuk user selain EC Administrator | `404` |
| Tiket tidak ada | `404` |

Endpoint ini hanya membaca. Mengirim pesan atau internal note tetap mengikuti
aturan [5.6](#56-post-ticketsticketidmessages) sampai 5.8.

#### Path Parameters

| Parameter  | Type      | Deskripsi |
| ---------- | --------- | --------- |
| `ticketId` | `integer` | ID tiket  |

#### Query Parameters

| Parameter              | Type      | Deskripsi                                                                                                                                                                                                                                                                                                                              |
| ---------------------- | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `highlight_message_id` | `integer` | Opsional. Isi dengan `message_id` dari notifikasi (mis. saat user di-tag di internal note) agar backend menandai bubble pesan tsb dengan `is_highlighted: true`, sehingga frontend tinggal scroll ke pesan yang flag-nya `true` tanpa perlu mencari sendiri di array. Diabaikan (jadi `null`) jika pesan tidak ditemukan di tiket ini. |

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": [
        {
            "id": 500,
            "ticket_id": 101,
            "sender_type": "employee",
            "sender_id": 12,
            "sender_name": "Jane Smith",
            "sender_email": "jane@company.com",
            "message_body": "Selamat siang, kami sedang menginvestigasi masalah ini.",
            "message_html": "<p>Selamat siang, kami sedang menginvestigasi masalah ini.</p>",
            "message_type": "reply",
            "reply_to_id": null,
            "reply_to_preview": null,
            "channel": "web",
            "is_read_by_customer": true,
            "is_read_by_agent": true,
            "is_deleted": false,
            "edited_at": null,
            "is_highlighted": false,
            "mentions": [],
            "mentioned_role_ids": [],
            "attachments": [],
            "created_at": "2024-06-15T11:00:00.000000Z"
        },
        {
            "id": 501,
            "ticket_id": 101,
            "sender_type": "employee",
            "sender_id": 12,
            "sender_name": "Jane Smith",
            "sender_email": "jane@company.com",
            "message_body": "@Ahmad Rizki perlu eskalasi ke tim database.",
            "message_html": "@Ahmad Rizki perlu eskalasi ke tim database.",
            "message_type": "internal_note",
            "reply_to_id": null,
            "reply_to_preview": null,
            "channel": "web",
            "is_read_by_customer": false,
            "is_read_by_agent": true,
            "is_deleted": false,
            "edited_at": null,
            "is_highlighted": true,
            "mentions": [
                { "employee_id": 45, "name": "Ahmad Rizki" }
            ],
            "mentioned_role_ids": [],
            "attachments": [],
            "created_at": "2024-06-15T12:00:00.000000Z"
        }
    ],
    "meta": {
        "highlight_message_id": 501
    }
}
```

**Alur pemakaian dari notifikasi:**

1. `GET /notifications` mengembalikan tiap item dengan `ticket_id` dan `message_id`.
2. Saat item notifikasi di-tap, frontend navigasi ke halaman tiket lalu memanggil
   `GET /tickets/{ticket_id}/messages?highlight_message_id={message_id}`.
3. Render daftar pesan, lalu scroll otomatis ke item dengan `is_highlighted: true`
   (opsional beri efek highlight sesaat pada bubble tsb).

---

### 5.6 POST /tickets/{ticketId}/messages

Menambah pesan baru ke tiket (reply atau internal note).

Untuk `message_type: reply`, endpoint ini memakai alur **email-first** yang sama
dengan web (`TicketMessageController::sendEmailThenSave`, dipanggil via method
baru `sendLiteReply()`): email dikirim dulu ke customer lewat M365 Graph
(penerima To/CC diambil dari `ticket.to_emails` / `ticket.cc_emails` - hasil
reply terakhir dari web), baru pesan disimpan dengan `channel: email`. Nama
pengirim yang tampil ke customer selalu **"Helpdesk Support"** (bukan nama
employee), persis seperti reply dari web. Jika tidak ada penerima email sama
sekali atau pengiriman gagal, pesan tetap tersimpan sebagai fallback dengan
`channel: web` dan `email_status: failed` + `email_error` berisi alasannya -
reply tidak pernah hilang, hanya tidak terkirim ke email. Reply juga memicu
SLA event dan notifikasi ke PIC/member ticket, sama seperti web.

`message_type: internal_note` **tidak pernah** dikirim ke email - perilaku ini tidak berubah, dan field `to_emails`/`cc_emails` diabaikan untuk internal note.

**To/CC bisa di-set dari mobile** dengan mengirim field `to_emails` dan/atau
`cc_emails` di request body (hanya berlaku untuk `message_type: reply`):
- Jika field **tidak dikirim** (null) → pakai To/CC yang sudah tersimpan di
  tiket saat ini (perilaku lama/legacy - tetap aman untuk klien yang belum
  update).
- Jika **dikirim** (termasuk array kosong `[]`) → menimpa To/CC tiket dengan
  daftar baru sebelum email dikirim, persis seperti composer reply di web.
  Item pertama di `to_emails` jadi primary recipient, sisanya jadi additional
  recipient. To kosong (`[]`) + ada CC tetap terkirim (CC-only); To & CC
  kosong-kosong berarti tidak ada penerima sama sekali → reply otomatis
  fallback tersimpan sebagai `channel: web`.
- Daftar To/CC yang dikirim akan **dipersist ke tiket** (`ticket.to_emails` /
  `ticket.cc_emails`), jadi reply berikutnya - dari web maupun mobile - ikut
  memakai daftar yang sama sampai diubah lagi.

> **Keterbatasan saat ini:** Lite API belum punya endpoint upload lampiran
> untuk chat, jadi reply dari mobile selalu terkirim **tanpa attachment** (baik
> ke email maupun tersimpan lokal).

**Method:** `POST`  
**URL:** `/api/lite/tickets/{ticketId}/messages`  
**Auth:** Diperlukan

#### Path Parameters

| Parameter  | Type      | Deskripsi |
| ---------- | --------- | --------- |
| `ticketId` | `integer` | ID tiket  |

#### Request Body

| Field              | Type            | Wajib | Deskripsi                                                    |
| ------------------ | --------------- | ----- | ------------------------------------------------------------ |
| `message`          | `string`        | Ya    | Isi pesan (HTML diperbolehkan)                                |
| `message_type`     | `string`        | Tidak | `reply` (default) atau `internal_note`                        |
| `is_internal_note` | `boolean`       | Tidak | `true` untuk internal note (alternatif dari `message_type`)   |
| `reply_to_id`      | `integer`       | Tidak | ID pesan yang dibalas                                         |
| `ticket_status`    | `string`        | Tidak | Ubah status tiket bersamaan reply - `inprocess`, `waiting_on_customer`, `waiting_to_confirmation`, `waiting_on_3rd_party`, atau `hold` |
| `to_emails`        | `array<string\|object>` | Tidak | Hanya untuk `reply`. Override daftar TO - array string email, atau array objek `{"address": "...", "name": "..."}`. Item pertama = primary recipient. |
| `cc_emails`        | `array<string\|object>` | Tidak | Hanya untuk `reply`. Override daftar CC - format sama seperti `to_emails`. |
| `mentioned_employee_ids` | `array<integer>` | Tidak | **Hanya untuk `internal_note`.** Daftar `employee_id` yang di-@mention di note ini (dari hasil pilihan autocomplete [`GET /employees/mentionable`](#510-get-employeesmentionable)). Tiap id yang dimasukkan akan menerima notifikasi tipe `mention` (kecuali diri sendiri). Diabaikan untuk `reply`. |
| `mentioned_role_ids`     | `array<integer>` | Tidak | **Hanya untuk `internal_note`.** Daftar `role_id` yang di-@mention (mis. `@Delivery Support Head`) - backend otomatis fan-out notifikasi ke semua employee aktif yang punya role tsb. Diabaikan untuk `reply`. |

> **Catatan tentang mention:** mention **tidak** disisipkan sebagai markup khusus (mis. `@[Nama](id)`) di `message`/`message_html` - teks tetap apa adanya yang diketik user (mis. `"@Jane Smith tolong cek"`). ID mention dikirim **terpisah** lewat `mentioned_employee_ids`/`mentioned_role_ids`, dan hasilnya dikembalikan di field `mentions` pada response (lihat contoh di bawah serta di [5.5](#55-get-ticketsticketidmessages)) - frontend tidak perlu parsing ulang teks untuk tahu siapa yang di-mention.

#### Contoh Request

```json
{
    "message": "<p>Masalah telah diselesaikan. Silakan coba login kembali.</p>",
    "message_type": "reply",
    "reply_to_id": null,
    "to_emails": ["customer@company.com"],
    "cc_emails": [{ "address": "manager@company.com", "name": "Manager" }]
}
```

#### Contoh Request - internal note dengan mention

```json
{
    "message": "@Jane Smith tolong cek log server, ada error 500 berulang.",
    "message_type": "internal_note",
    "mentioned_employee_ids": [12],
    "mentioned_role_ids": []
}
```

#### Contoh Response Sukses (201) - email terkirim

```json
{
    "success": true,
    "message": "Message sent successfully.",
    "email_failed": false,
    "email_status": null,
    "email_error": null,
    "data": {
        "id": 502,
        "ticket_id": 101,
        "sender_type": "employee",
        "sender_id": 12,
        "sender_name": "Helpdesk Support",
        "sender_email": null,
        "message_body": "Masalah telah diselesaikan. Silakan coba login kembali.",
        "message_html": "<p>Masalah telah diselesaikan. Silakan coba login kembali.</p>",
        "message_type": "reply",
        "reply_to_id": null,
        "reply_to_preview": null,
        "channel": "email",
        "email_status": null,
        "email_error": null,
        "is_read_by_customer": false,
        "is_read_by_agent": true,
        "is_deleted": false,
        "attachments": [],
        "created_at": "2024-06-15T13:00:00.000000Z"
    }
}
```

#### Contoh Response Sukses (201) - email gagal (fallback tersimpan)

```json
{
    "success": true,
    "message": "Message sent successfully.",
    "email_failed": true,
    "email_status": "failed",
    "email_error": "Alamat email tujuan tidak valid.",
    "data": {
        "id": 503,
        "channel": "web",
        "email_status": "failed",
        "email_error": "Alamat email tujuan tidak valid."
    }
}
```

> **Catatan:** `email_failed: true` berarti reply **tetap tersimpan** di tiket
> tapi TIDAK terkirim (atau hanya sebagian terkirim, saat `email_status:
> partial`) ke customer - frontend sebaiknya menampilkan indikator peringatan
> pada bubble pesan tsb, mengikuti pola yang sama dengan web.

#### Contoh Response Sukses (201) - internal note dengan mention

```json
{
    "success": true,
    "message": "Message sent successfully.",
    "email_failed": false,
    "email_status": null,
    "email_error": null,
    "data": {
        "id": 504,
        "ticket_id": 101,
        "sender_type": "employee",
        "sender_id": 12,
        "sender_name": "Jane Smith",
        "message_body": "@Jane Smith tolong cek log server, ada error 500 berulang.",
        "message_html": "@Jane Smith tolong cek log server, ada error 500 berulang.",
        "message_type": "internal_note",
        "channel": "web",
        "is_read_by_customer": false,
        "is_read_by_agent": true,
        "is_deleted": false,
        "mentions": [
            { "employee_id": 12, "name": "Jane Smith" }
        ],
        "mentioned_role_ids": [],
        "attachments": [],
        "created_at": "2024-06-15T13:05:00.000000Z"
    }
}
```

> **Catatan:** setiap id di `mentioned_employee_ids` (dan setiap employee aktif
> yang punya role di `mentioned_role_ids`) otomatis dibuatkan baris notifikasi
> tipe `mention` di [`GET /notifications`](#71-get-notifications), lengkap
> dengan `message_id` - cocok dipakai dengan `highlight_message_id` di
> [5.5](#55-get-ticketsticketidmessages) untuk auto-scroll saat notifikasi
> di-tap. Sender tidak pernah menerima notifikasi mention dari pesannya
> sendiri.

---

### 5.7 POST /tickets/{ticketId}/messages/{messageId}/internal-note

Edit isi **internal note** milik sendiri. Aturan identik dengan web
(`TicketMessageController::updateInternalNote`):

- Hanya bisa mengedit note milik sendiri (`sender_id` harus = user login) -
  tidak ada pengecualian untuk admin di endpoint ini.
- Hanya bisa diedit dalam **10 menit** sejak `created_at`. Setelah lewat,
  request akan ditolak (`403`) meski pemilik note sendiri.
- Note yang sudah dihapus (`is_deleted: true`) tidak bisa diedit.
- Hanya berlaku untuk pesan bertipe `internal_note` - reply ke customer
  **tidak bisa** diedit sama sekali (baik di web maupun Lite API), karena
  sudah terkirim sebagai email nyata ke M365.
- Setelah berhasil, `edited_at` terisi timestamp saat ini - gunakan field ini
  di UI untuk menampilkan label "diedit".

**Method:** `POST`  
**URL:** `/api/lite/tickets/{ticketId}/messages/{messageId}/internal-note`  
**Auth:** Diperlukan

#### Path Parameters

| Parameter   | Type      | Deskripsi            |
| ----------- | --------- | --------------------- |
| `ticketId`  | `integer` | ID tiket               |
| `messageId` | `integer` | ID pesan (internal note) |

#### Request Body

| Field     | Type     | Wajib | Deskripsi                    |
| --------- | -------- | ----- | ----------------------------- |
| `message` | `string` | Ya    | Isi note baru (HTML diperbolehkan) |

#### Contoh Request

```json
{
    "message": "<p>Sudah dicek, menunggu konfirmasi customer.</p>"
}
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Note updated.",
    "data": {
        "id": 504,
        "ticket_id": 101,
        "sender_type": "employee",
        "sender_id": 12,
        "sender_name": "John Doe",
        "message_body": "Sudah dicek, menunggu konfirmasi customer.",
        "message_html": "<p>Sudah dicek, menunggu konfirmasi customer.</p>",
        "message_type": "internal_note",
        "channel": "web",
        "is_deleted": false,
        "edited_at": "2024-06-15T13:05:00+00:00",
        "attachments": [],
        "created_at": "2024-06-15T13:00:00.000000Z"
    }
}
```

#### Contoh Response Gagal

```json
// 403 - bukan pemilik note
{ "success": false, "message": "You can only edit your own notes." }

// 403 - sudah lewat 10 menit
{ "success": false, "message": "Notes can only be edited within 10 minutes of posting." }

// 422 - note sudah dihapus
{ "success": false, "message": "Cannot edit a deleted note." }

// 404 - bukan internal note, atau tidak ditemukan di tiket ini
{ "success": false, "message": "Note not found." }
```

---

### 5.8 DELETE /tickets/{ticketId}/messages/{messageId}/internal-note

Soft-delete ("unsend") **internal note**. Aturan identik dengan web
(`TicketMessageController::destroyInternalNote`):

- Bisa dilakukan oleh **pengirim sendiri** (dalam 10 menit sejak `created_at`)
  atau **admin** (role `EC_ADMINISTRATOR`, tanpa batas waktu).
- Note yang sudah dihapus tidak bisa dihapus ulang (`422`).
- Ini soft-delete - hanya menandai `is_deleted: true`, data tidak benar-benar
  dihapus dari database. FE Lite sebaiknya menampilkan placeholder ("Note ini
  telah dihapus") mengikuti pola yang sama dengan web.
- Hanya berlaku untuk `internal_note` - reply ke customer tidak bisa
  di-unsend.

> **Catatan client HTTP:** jika klien mobile tidak mendukung method `DELETE`
> dengan body/header khusus, gunakan endpoint alternatif
> `POST /tickets/{ticketId}/messages/{messageId}/internal-note/delete` yang
> perilakunya identik.

**Method:** `DELETE` (atau `POST .../internal-note/delete`)  
**URL:** `/api/lite/tickets/{ticketId}/messages/{messageId}/internal-note`  
**Auth:** Diperlukan

#### Path Parameters

| Parameter   | Type      | Deskripsi                |
| ----------- | --------- | -------------------------- |
| `ticketId`  | `integer` | ID tiket                    |
| `messageId` | `integer` | ID pesan (internal note)    |

#### Contoh Response Sukses (200)

```json
{ "success": true, "message": "Note deleted." }
```

#### Contoh Response Gagal

```json
// 403 - bukan pemilik note dan bukan admin
{ "success": false, "message": "You can only delete your own notes." }

// 403 - bukan admin, dan sudah lewat 10 menit
{ "success": false, "message": "Notes can only be deleted within 10 minutes of posting." }

// 422 - sudah dihapus sebelumnya
{ "success": false, "message": "Note already deleted." }

// 404 - bukan internal note, atau tidak ditemukan di tiket ini
{ "success": false, "message": "Note not found." }
```

---

### 5.9 GET /tickets/my

Mengambil daftar tiket di mana user yang sedang login adalah **PIC** (`ticket_lead_id`) **atau anggota** (ada di `ticket_member`). Berlaku untuk semua role.

> **Konsistensi data:** `meta.total` yang dikembalikan endpoint ini identik dengan `data.ticket_stats.total` di `GET /dashboard` untuk Delivery Support User, karena keduanya menggunakan scope yang sama.

**Method:** `GET`  
**URL:** `/api/lite/tickets/my`  
**Auth:** Diperlukan  
**Role yang dapat mengakses:** Semua role

#### Request Headers

| Header        | Value            | Wajib                        |
| ------------- | ---------------- | ---------------------------- |
| Authorization | `Bearer <token>` | Ya (jika tidak pakai cookie) |

#### Query Parameters

| Parameter  | Type      | Wajib | Deskripsi                                   |
| ---------- | --------- | ----- | ------------------------------------------- |
| `page`     | `integer` | Tidak | Nomor halaman (default: 1)                  |
| `per_page` | `integer` | Tidak | Jumlah per halaman (default: 20, max: 100)  |
| `status`   | `string`  | Tidak | Filter berdasarkan status tiket             |
| `priority` | `string`  | Tidak | Filter berdasarkan prioritas                |
| `search`   | `string`  | Tidak | Cari berdasarkan nomor atau deskripsi tiket |

#### Contoh Request

```
GET /api/lite/tickets/my?page=1&per_page=20&status=inprocess
Authorization: Bearer <token>
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": [
        {
            "ticket_id": 101,
            "ticket_number": "TKT-2024-001",
            "description": "Tidak bisa login ke sistem",
            "ticket_priority": "High",
            "ticket_type": "Incident",
            "status": "inprocess",
            "start_date": "2024-06-15",
            "end_date": null,
            "last_message_at": "2024-06-15T12:00:00.000000Z",
            "created_at": "2024-06-15T10:30:00.000000Z",
            "updated_at": "2024-06-15T12:00:00.000000Z",
            "customer": {
                "customer_id": 5,
                "customer_name": "PT. ABC Indonesia",
                "customer_code": "ABC001"
            },
            "pic": {
                "employee_id": 42,
                "employee_name": "John"
            },
            "members": [{ "employee_id": 15, "employee_name": "Bob" }],
            "sla": {
                "resolution_status": "pending",
                "resolution_due_at": "2024-06-17T10:30:00.000000Z",
                "response_status": "met"
            },
            "delivery": {
                "delivery_id": 7,
                "delivery_name": "MO CR LPPNPI 2025 - 2027",
                "delivery_type": "MO",
                "client_name": "Airnav Indonesia",
                "delivery_label": "MO CR LPPNPI 2025 - 2027 (Airnav Indonesia), MO"
            }
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 20,
        "total": 12,
        "last_page": 1
    }
}
```

> **Catatan:** Struktur setiap item tiket identik dengan respons `GET /tickets`. `meta.total` pada endpoint ini konsisten dengan `ticket_stats.total` di `GET /dashboard`.

---

### 5.10 GET /employees/mentionable

Autocomplete untuk fitur **@mention** di composer internal note (lihat
`mentioned_employee_ids`/`mentioned_role_ids` di
[5.6](#56-post-ticketsticketidmessages)). Mirror dari
`GET /api/employees/mentionable` di aplikasi web utama, diadaptasi ke
autentikasi Lite (session atau Bearer token).

> **Catatan:** endpoint ini berada di path `/api/lite/employees/...`, bukan
> `/api/lite/tickets/...` - didokumentasikan di sini karena kegunaannya
> khusus untuk fitur mention di chat tiket.

**Method:** `GET`  
**URL:** `/api/lite/employees/mentionable`  
**Auth:** Diperlukan

#### Query Parameters

| Parameter | Type     | Wajib | Deskripsi                                                                                          |
| --------- | -------- | ----- | --------------------------------------------------------------------------------------------------- |
| `q`       | `string` | Tidak | Keyword pencarian - cocok terhadap nama lengkap atau nickname employee, dan nama role. Kosongkan untuk daftar default (tanpa filter). |

Hasil selalu mengecualikan user yang sedang login, dan hanya employee yang
`is_active` serta tidak `block`/`deletion_flag`. Employee dibatasi **10 hasil**
(role tidak dibatasi - biasanya jumlahnya sedikit).

#### Contoh Request

```
GET /api/lite/employees/mentionable?q=jane
Authorization: Bearer <token>
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": {
        "employees": [
            {
                "id": 12,
                "name": "Jane Smith",
                "email": "jane.smith@company.com",
                "avatar_url": null,
                "role_name": "Delivery Support User"
            }
        ],
        "roles": [
            { "id": 5, "name": "Delivery Support Head", "type": "role" }
        ]
    }
}
```

> **Catatan:** `avatar_url` saat ini selalu `null` - belum ada kolom
> foto/avatar employee di database. Field ini tetap disertakan di kontrak
> response agar frontend forward-compatible bila kolom tsb ditambahkan nanti.
> Memilih hasil dari `roles` mengisi `mentioned_role_ids` (bukan
> `mentioned_employee_ids`) saat mengirim pesan - backend otomatis fan-out
> notifikasi ke semua employee aktif yang memegang role tsb.

#### Contoh Response Error (401)

```json
{ "success": false, "message": "Unauthorized" }
```

---

### Customer Mandays Approval (5.11 sampai 5.14)

Approval Customer Mandays bertingkat: **Level 1 → Level 2 → siap dikirim
Helpdesk ke customer**. Siapa penyetuju tiap level diatur admin di web
(`Management` › `Flow` › `Customer Mandays Approval`), berupa satu role atau
beberapa orang. Aturan approve/reject sama persis dengan web karena keduanya
memakai `CustomerMandaysApprovalService`.

**Alur di PWA**

1. Penyetuju menerima notifikasi (bell + push) bertipe
   `customer_mandays_pending_approval` dengan `ticket_id` terisi. Tap untuk membuka
   ticket.
2. Atau buka menu **Approval Customer Mandays** →
   [5.11](#511-get-customer-mandaysapprovals) (daftar yang menunggu giliran user).
3. Di detail ticket ([5.3](#53-get-ticketsid)) blok `customer_mandays` menentukan
   apakah bagian ini tampil. Detail lengkap: [5.12](#512-get-ticketsticketidcustomer-mandays).
4. Bila `can_act: true`: **Approve** ([5.13](#513-post-ticketsticketidcustomer-mandaysapprove)),
   boleh dengan angka MD yang diubah, atau **Reject** dengan alasan
   ([5.14](#514-post-ticketsticketidcustomer-mandaysreject)).

**Siapa yang boleh melihat** (sama dengan panel di halaman ticket web): ticket
harus sudah punya PIC, dan user adalah penyetuju level yang sedang menunggu,
pemegang izin `Review Mandays Proposal`, atau pemegang izin `Head Mandays &
Resolution` (hanya lihat).

**Siapa yang boleh bertindak**: hanya penyetuju level yang sedang menunggu
(`can_act: true`). Satu orang dari level itu sudah cukup. PIC boleh menyetujui
proposalnya sendiri bila ia termasuk penyetuju level tsb.

**Pemeriksaan versi**: approve/reject wajib mengirim `mandays_id` dan
`step_order` dari detail yang sedang ditampilkan. Bila proposal sudah berganti
versi atau levelnya sudah diputuskan orang lain, API menolak dengan **409** dan
mengirim detail terbaru di `data`. Tampilkan pesan, lalu muat ulang layar.

**Status proposal (`status`)**

| Value              | Label di web        | Deskripsi                                                          |
| ------------------ | ------------------- | ------------------------------------------------------------------ |
| `none`             | None                | Belum ada proposal                                                 |
| `draft`            | Draft               | Masih disusun PIC                                                  |
| `pending_approval` | Level 1 / Level 2   | Menunggu approval internal, level di `step_order` / `waiting_step` |
| `pending_helpdesk` | Ready to Send       | Lolos semua level, menunggu Helpdesk mengirim ke customer          |
| `sent_to_chat`     | Sent to Chat        | Sudah dikirim ke customer, menunggu jawaban customer               |
| `approved`         | Approved            | Disetujui customer                                                 |
| `rejected`         | Rejected            | Ditolak di approval internal, PIC membuat versi baru               |
| `canceled`         | Canceled            | Dibatalkan Helpdesk                                                |

**Status tiap level di `approval_trail`**: `waiting`, `approved`, `rejected`,
`skipped` (level sesudah level yang menolak).

**Notifikasi terkait** (semuanya membawa `ticket_id`):

| `type`                              | Penerima                                   |
| ----------------------------------- | ------------------------------------------ |
| `customer_mandays_pending_approval` | Penyetuju level yang sekarang menunggu     |
| `customer_mandays_proposed`         | Pemegang izin review: siap dikirim         |
| `customer_mandays_rejected`         | PIC dan pengusul, saat sebuah level menolak |

---

### 5.11 GET /customer-mandays/approvals

Daftar ticket yang proposal Customer Mandays-nya **sedang menunggu giliran user
yang login**. Dipakai untuk menu **Approval Customer Mandays** di PWA. Ticket yang
disembunyikan atau belum punya PIC tidak ditampilkan. Urutan: yang paling lama
menunggu lebih dulu.

**Method:** `GET`  
**URL:** `/api/lite/customer-mandays/approvals`  
**Auth:** Diperlukan

#### Query Parameters

| Parameter  | Type      | Wajib | Deskripsi                                         |
| ---------- | --------- | ----- | ------------------------------------------------- |
| `page`     | `integer` | Tidak | Halaman (default `1`)                             |
| `per_page` | `integer` | Tidak | Jumlah per halaman (default `20`, maks `100`)     |
| `search`   | `string`  | Tidak | Cari di nomor ticket atau deskripsi ticket        |

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": [
        {
            "ticket_id": 1536,
            "ticket_number": "26110353",
            "description": "Penambahan laporan stok",
            "ticket_type": "Change Request",
            "status": "waiting_on_customer",
            "customer_name": "PT. ABC Indonesia",
            "pic": { "employee_id": 230, "employee_name": "Fauziah" },
            "mandays_id": 812,
            "version": 1,
            "total_mandays": 5,
            "step_order": 1,
            "waiting_step": "Admin Approval",
            "submitted_at": "2026-11-18T03:12:00.000000Z"
        }
    ],
    "meta": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 }
}
```

---

### 5.12 GET /tickets/{ticketId}/customer-mandays

Detail proposal Customer Mandays **terbaru** untuk layar approval: grid
Activity × Module, Approval Trail, dan apakah user boleh bertindak.

**Method:** `GET`  
**URL:** `/api/lite/tickets/{ticketId}/customer-mandays`  
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": {
        "mandays_id": 812,
        "version": 1,
        "status": "pending_approval",
        "step_order": 1,
        "waiting_step": "Admin Approval",
        "total_mandays": 5,
        "description": "Penambahan laporan stok",
        "proposal_notes": null,
        "proposed_by": "Fauziah Rahma",
        "proposed_at": "2026-11-18T02:50:00.000000Z",
        "customer_notes": null,
        "modules": ["CO", "FI"],
        "rows": [
            { "activity": "Build", "mandays": { "FI": 3, "CO": 2 }, "total": 5 }
        ],
        "column_totals": { "CO": 2, "FI": 3 },
        "details": [
            { "activity": "Build", "module": "FI", "mandays": 3 },
            { "activity": "Build", "module": "CO", "mandays": 2 }
        ],
        "approval_trail": [
            {
                "order_seq": 1,
                "step_name": "Admin Approval",
                "status": "waiting",
                "approver_label": "Tio Pramudya",
                "acted_by_name": null,
                "acted_at": null,
                "notes": null
            },
            {
                "order_seq": 2,
                "step_name": "Helpdesk Review",
                "status": "waiting",
                "approver_label": "Delivery Support Service Helpdesk",
                "acted_by_name": null,
                "acted_at": null,
                "notes": null
            }
        ]
    },
    "can_act": true,
    "can_act_reason": null
}
```

- `rows` dan `column_totals` siap dipakai untuk menampilkan grid. `details`
  berbentuk sama dengan body `details` saat approve, untuk mengisi grid yang bisa
  diedit.
- `data` bernilai `null` bila ticket belum punya proposal.
- `can_act_reason` berisi alasan bila `can_act` `false`, misalnya
  `You are not an approver for "Admin Approval".` atau
  `This proposal is not waiting for internal approval.`

#### Contoh Response Error

| Kode  | Pesan                                                              |
| ----- | ------------------------------------------------------------------ |
| `403` | `You do not have access to the customer mandays of this ticket.`   |
| `404` | `Ticket not found.`                                                |

---

### 5.13 POST /tickets/{ticketId}/customer-mandays/approve

Penyetuju level yang sedang menunggu menyetujui proposal. Bila ini level
terakhir, proposal menjadi `pending_helpdesk` (siap dikirim Helpdesk ke
customer). Bila belum, proposal naik ke level berikutnya dan penyetujunya diberi
notifikasi.

**Method:** `POST`  
**URL:** `/api/lite/tickets/{ticketId}/customer-mandays/approve`  
**Auth:** Diperlukan

#### Request Body

| Field                | Type      | Wajib | Deskripsi                                                                                |
| -------------------- | --------- | ----- | ---------------------------------------------------------------------------------------- |
| `mandays_id`         | `integer` | Ya    | `data.mandays_id` dari 5.12                                                              |
| `step_order`         | `integer` | Ya    | `data.step_order` dari 5.12                                                              |
| `notes`              | `string`  | Tidak | Catatan approval, maks 1000 karakter. Tampil di Approval Trail                           |
| `details`            | `array`   | Tidak | Kirim hanya bila angka MD diubah. Menggantikan **seluruh** rincian proposal              |
| `details.*.activity` | `string`  | Tidak | Nama activity, maks 255 karakter                                                         |
| `details.*.module`   | `string`  | Ya*   | Kode modul, maks 100 karakter (*wajib bila `details` dikirim)                            |
| `details.*.mandays`  | `number`  | Ya*   | Mandays, minimal 0. Baris bernilai 0 dibuang. Total semua baris harus lebih dari 0       |

#### Contoh Request

```json
{
    "mandays_id": 812,
    "step_order": 1,
    "notes": "Sesuai estimasi",
    "details": [
        { "activity": "Build", "module": "FI", "mandays": 2.5 },
        { "activity": "Build", "module": "CO", "mandays": 2 }
    ]
}
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Approved. The proposal moves to the next approval level.",
    "completed": false,
    "data": { "mandays_id": 812, "status": "pending_approval", "step_order": 2, "waiting_step": "Helpdesk Review", "...": "sama dengan 5.12" }
}
```

Bila `completed: true`, `message` berisi
`Approved. The proposal is ready for Helpdesk to send to the customer.` dan
`data.status` bernilai `pending_helpdesk`.

#### Contoh Response Error

| Kode  | Kapan                                                    | Contoh `message`                                                                     |
| ----- | -------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| `404` | Ticket tidak ada / disembunyikan                         | `Ticket not found.`                                                                  |
| `409` | Versi atau level sudah berubah sejak dibuka              | `This proposal has changed since you opened it. Reload it and review it again.`      |
| `422` | Validasi gagal (lihat `errors`)                          | `The mandays id field is required.`                                                  |
| `422` | Bukan penyetuju level ini                                | `You are not an approver for "Admin Approval".`                                      |
| `422` | Total `details` 0                                        | `Total mandays must be greater than 0.`                                              |

Respons `409` menyertakan detail terbaru di `data` (bentuk sama dengan 5.12).

---

### 5.14 POST /tickets/{ticketId}/customer-mandays/reject

Penyetuju level yang sedang menunggu menolak proposal. Versi ini ditutup sebagai
`rejected`, level berikutnya menjadi `skipped`, dan PIC serta pengusul diberi
notifikasi. PIC merevisi dengan membuat versi baru di web.

**Method:** `POST`  
**URL:** `/api/lite/tickets/{ticketId}/customer-mandays/reject`  
**Auth:** Diperlukan

#### Request Body

| Field        | Type      | Wajib | Deskripsi                                       |
| ------------ | --------- | ----- | ----------------------------------------------- |
| `mandays_id` | `integer` | Ya    | `data.mandays_id` dari 5.12                     |
| `step_order` | `integer` | Ya    | `data.step_order` dari 5.12                     |
| `notes`      | `string`  | Ya    | Alasan penolakan, 5 sampai 1000 karakter        |

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Proposal rejected and returned to the PIC.",
    "data": { "mandays_id": 812, "status": "rejected", "step_order": null, "...": "sama dengan 5.12" }
}
```

#### Contoh Response Error

Sama dengan 5.13, ditambah:

| Kode  | `message`                                       |
| ----- | ----------------------------------------------- |
| `422` | `Please explain why the proposal is rejected.`  |
| `422` | `The reason must be at least 5 characters.`     |

---

## 6. Endpoint Profil

### 6.1 GET /profile

Mengambil data profil lengkap user yang sedang login.

**Method:** `GET`  
**URL:** `/api/lite/profile`  
**Auth:** Diperlukan

#### Contoh Request

```
GET /api/lite/profile
Authorization: Bearer <token>
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": {
        "id": 42,
        "eci": "ECI017",
        "is_active": true,
        "title": "Mr.",
        "first_name": "John",
        "last_name": "Doe",
        "nick_name": "John",
        "gender": "Male",
        "religion": "Islam",
        "marital_status": "Married",
        "birth_date": "1990-05-15",
        "birth_place": "Jakarta",
        "since_date": "2020-01-01",
        "personnel_area": "Head Office",
        "employee_group": "Permanent",
        "employee_subgroup": "IT Department",
        "position": "Senior Consultant",
        "division": "Delivery",
        "department": "IT Services",
        "direct_supervision": "Manager A",
        "manager": "Director B",
        "employee_type": "Internal",
        "country": "ID",
        "region": "DKI Jakarta",
        "city": "Jakarta Selatan",
        "district": "Kebayoran Baru",
        "street": "Jl. Sudirman No. 1",
        "postal_code": "12190",
        "cell_phone": "081234567890",
        "telephone": null,
        "email_personal": "john.personal@gmail.com",
        "email_work": "john.doe@company.com",
        "roles": [{ "id": 2, "name": "Delivery Support User" }]
    }
}
```

---

### 6.2 PATCH /profile/change-password

Mengubah password user yang sedang login.

**Method:** `PATCH`  
**URL:** `/api/lite/profile/change-password`  
**Auth:** Diperlukan

#### Request Body

| Field                   | Type     | Wajib | Deskripsi                                               |
| ----------------------- | -------- | ----- | ------------------------------------------------------- |
| `password`              | `string` | Ya    | Password baru (min 8 karakter)                          |
| `password_confirmation` | `string` | Ya    | Konfirmasi password baru (harus sama dengan `password`) |

#### Contoh Request

```json
{
    "password": "newSecurePassword123",
    "password_confirmation": "newSecurePassword123"
}
```

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "message": "Password changed successfully."
}
```

#### Contoh Response Error Validasi (422)

```json
{
    "success": false,
    "message": "Password update data is invalid.",
    "errors": {
        "password": ["The password confirmation does not match."],
        "password_confirmation": [
            "The password confirmation field is required."
        ]
    }
}
```

---

## 7. Endpoint Notifikasi

Notifikasi bekerja sama persis dengan yang ada di web app (bell dropdown, badge unread, mark as read, delete) - sama-sama membaca tabel `notifications` yang sudah dipakai lintas modul (reply tiket, mention, perubahan member tiket, timesheet, mandays, late exception, reminder kontrak/invoice, dsb). Notifikasi baru otomatis dibuat oleh business logic yang bersangkutan; endpoint di bawah ini hanya untuk membaca dan mengelola status baca/hapus.

> **Catatan:** Web Push (notifikasi ke browser saat ada notifikasi baru) berjalan otomatis dan independen dari endpoint ini - tidak perlu subscribe apa pun dari Lite app. Untuk update real-time di UI, lakukan polling ke `GET /notifications/unread-count` secara berkala (misal setiap 30-60 detik).

### 7.1 GET /notifications

Mengambil 20 notifikasi terbaru milik user yang sedang login, beserta jumlah yang belum dibaca - untuk bell dropdown.

**Method:** `GET`
**URL:** `/api/lite/notifications`
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "data": [
        {
            "id": 901,
            "type": "ticket_reply",
            "ticket_id": 101,
            "ticket_number": "TKT-2024-001",
            "customer_name": "ABC001",
            "message_id": 502,
            "from_name": "Jane Smith",
            "preview": "Masalah telah diselesaikan. Silakan coba login kembali.",
            "link": "/ticket/101#msg-502",
            "is_read": false,
            "created_at": "5 minutes ago"
        }
    ],
    "unread_count": 3
}
```

---

### 7.2 GET /notifications/unread-count

Endpoint ringan khusus untuk polling badge notifikasi (tanpa mengambil isi list).

**Method:** `GET`
**URL:** `/api/lite/notifications/unread-count`
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{
    "success": true,
    "count": 3,
    "message_sound_count": 1
}
```

> `message_sound_count` adalah subset dari `count` khusus tipe `ticket_reply` / `ticket_internal_note` / `mention` - dipakai jika ingin membedakan bunyi notifikasi chat (termasuk saat di-mention) dari notifikasi umum lainnya.

---

### 7.3 PUT /notifications/{id}/read

Menandai satu notifikasi sebagai sudah dibaca.

**Method:** `PUT`
**URL:** `/api/lite/notifications/{id}/read`
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{ "success": true }
```

#### Contoh Response Error (404)

```json
{ "success": false, "message": "Notification not found." }
```

---

### 7.4 PUT /notifications/read-all

Menandai semua notifikasi milik user yang login sebagai sudah dibaca.

**Method:** `PUT`
**URL:** `/api/lite/notifications/read-all`
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{ "success": true }
```

---

### 7.5 DELETE /notifications/{id}

Menghapus satu notifikasi.

**Method:** `DELETE`
**URL:** `/api/lite/notifications/{id}`
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{ "success": true }
```

---

### 7.6 DELETE /notifications/bulk-delete

Menghapus semua notifikasi yang **sudah dibaca** milik user yang login.

**Method:** `DELETE`
**URL:** `/api/lite/notifications/bulk-delete`
**Auth:** Diperlukan

#### Contoh Response Sukses (200)

```json
{ "success": true }
```

---

## 8. Kode Status HTTP

| Kode  | Deskripsi                                             |
| ----- | ----------------------------------------------------- |
| `200` | OK - Request berhasil                                 |
| `201` | Created - Resource berhasil dibuat                    |
| `401` | Unauthorized - Token tidak valid atau belum login     |
| `403` | Forbidden - Tidak memiliki izin                       |
| `404` | Not Found - Resource tidak ditemukan                  |
| `409` | Conflict: data sudah berubah sejak dibuka, muat ulang |
| `422` | Unprocessable Entity - Validasi input gagal           |
| `429` | Too Many Requests - Rate limit tercapai               |
| `500` | Internal Server Error - Terjadi kesalahan pada server |

---

## 9. Daftar Nilai Enum

### Status Tiket

| Value                     | Deskripsi                        |
| ------------------------- | -------------------------------- |
| `open`                    | Tiket baru, belum ditangani      |
| `inprocess`               | Sedang dalam proses penanganan   |
| `waiting_on_customer`     | Menunggu respons dari customer   |
| `waiting_on_3rd_party`    | Menunggu pihak ketiga            |
| `waiting_to_confirmation` | Menunggu konfirmasi penyelesaian |
| `hold`                    | Ditahan sementara                |
| `cancelled`               | Dibatalkan                       |
| `closed`                  | Selesai dan ditutup              |

### Prioritas Tiket

| Value       | Deskripsi       |
| ----------- | --------------- |
| `Very High` | Sangat mendesak |
| `High`      | Mendesak        |
| `Medium`    | Normal          |
| `Low`       | Tidak mendesak  |

### Jenis Pesan (message_type)

| Value           | Deskripsi                                          |
| --------------- | -------------------------------------------------- |
| `reply`         | Balasan yang terlihat oleh semua pihak             |
| `internal_note` | Catatan internal, hanya terlihat oleh tim internal |

### Role ID

| ID   | Nama                           |
| ---- | ------------------------------ |
| `1`  | EC Administrator               |
| `2`  | Delivery Support User          |
| `3`  | EC User                        |
| `4`  | Delivery Project Head          |
| `5`  | Delivery Support Head          |
| `6`  | Delivery Helpdesk              |
| `7`  | Delivery RPMO Head             |
| `12` | Delivery Project Administrator |
| `14` | Delivery Support Manager       |
| `15` | Delivery Project User          |

### SLA Status

| Value      | Deskripsi                                 |
| ---------- | ----------------------------------------- |
| `pending`  | SLA masih berjalan                        |
| `met`      | SLA terpenuhi (tepat waktu)               |
| `breached` | SLA dilanggar (melewati deadline)         |
| `paused`   | SLA sedang dijeda (misal: sedang meeting) |

---

## 10. Catatan Penting

### Token & Keamanan

1. **Token berlaku 24 jam** sejak waktu login. Setelah expired, user harus login ulang.
2. **Jangan simpan token di cookie yang dapat diakses JavaScript** (gunakan `httpOnly` cookie atau memory).
3. **Rate limit login** adalah **5 request per menit per IP** untuk mencegah brute force.
4. Jika menerima response `401`, selalu arahkan user ke halaman login dan hapus token yang tersimpan.

### Scope Data per Role

5. Data yang ditampilkan di `/tickets` dan `/dashboard` **disesuaikan otomatis** berdasarkan role user yang login - tidak perlu mengirim parameter role tambahan.
6. **Delivery Support User** hanya melihat tiket yang belum di-assign (unassigned) di `GET /tickets`. Untuk melihat tiket yang dia tangani sendiri (sebagai PIC atau member), gunakan `GET /tickets/my`. Endpoint ini tersedia untuk semua role.

### Pesan (Messages)

7. Endpoint `POST /tickets/{ticketId}/messages` untuk `message_type: reply` **mengirim email ke customer** (email-first, sama seperti web) - lihat detail di [5.6](#56-post-ticketsticketidmessages). Reply belum mendukung lampiran; hanya jatuh ke `channel: web` bila email gagal/tidak ada penerima.
8. `internal_note` hanya terlihat oleh tim internal dan **tidak akan ditampilkan kepada customer**.

### Password

9. Setelah berhasil `changePassword`, **token yang ada tetap valid** (tidak di-revoke otomatis). Pertimbangkan untuk melakukan logout manual jika ingin memastikan session baru.
10. Akun baru yang belum pernah login (`require_password_change: true`) **tidak mendapatkan token** sampai mereka menyelesaikan setup password via email.

### Error Handling

11. Selalu periksa field `success` pada setiap respons (`true` / `false`) sebelum menggunakan data.
12. Untuk error `422`, gunakan field `errors` untuk menampilkan pesan validasi per field kepada user.
13. Untuk error `500`, tampilkan pesan umum kepada user dan log detail error untuk debugging.
14. Untuk error `409` (approval Customer Mandays), tampilkan `message`, lalu ganti layar dengan detail terbaru dari `data` atau muat ulang 5.12.

### Customer Mandays Approval

15. Menu **Approval Customer Mandays** memakai [5.11](#511-get-customer-mandaysapprovals), bukan `GET /tickets`. Penyetuju dengan role Delivery Support User tidak melihat ticket ber-PIC di `GET /tickets`, tetapi tetap bisa membuka detailnya lewat `GET /tickets/{id}`.
16. Penyetuju tidak ditentukan oleh izin menu, melainkan oleh konfigurasi `Management` › `Flow` di web. Mengubah konfigurasi tidak memengaruhi proposal yang sudah dikirim: proposal tetap memakai penyetuju saat ia dikirim.

---

_Dokumentasi ini dibuat berdasarkan implementasi EcoSystem Lite API v1.0. Untuk pertanyaan lebih lanjut, hubungi tim backend._

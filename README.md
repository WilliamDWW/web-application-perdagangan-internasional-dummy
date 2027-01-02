# Sistem Informasi Pengelolaan Data Perdagangan Internasional (TradeGov ID)

Prototipe sistem informasi berbasis **Laravel 13 + MySQL** untuk mengelola data perdagangan internasional multi-sumber dengan dukungan **RBAC (Operator, Verifikator, Viewer)**, **deteksi duplikasi**, **riwayat versi & audit trail**, **REST API**, **Dashboard Visualisasi**, **Simulasi Problem Solving**, dan **AI Trade Assistant** terverifikasi database.

---

## 1. Petunjuk Menjalankan Aplikasi

### Prasyarat

- PHP >= 8.4 (teruji pada PHP 8.4.0) & Composer
- MySQL (mis. XAMPP)
- Database kosong bernama `perdagangan_internasional`

### Langkah Instalasi

1. Pasang dependensi dan siapkan file `.env`:
    ```bash
    composer install
    npm install
    copy .env.example .env
    php artisan key:generate
    ```
2. Pastikan koneksi database di `.env` mengarah ke `perdagangan_internasional`:
    ```env
    DB_CONNECTION=mysql
    DB_HOST=127.0.0.1
    DB_PORT=3306
    DB_DATABASE=perdagangan_internasional
    DB_USERNAME=root
    DB_PASSWORD=
    ```
3. Jalankan migrasi dan _seeder_ (mengisi 8 data awal dari PDF + data dummy pengujian):
    ```bash
    php artisan migrate:fresh --seed
    ```
4. Build tampilan lalu jalankan server lokal:
    ```bash
    npm run build
    php artisan serve
    ```
5. Buka `http://127.0.0.1:8000` dan gunakan akun simulasi (password: `password`):
    - **Operator 1:** `operator1@kemlu.go.id`
    - **Operator 2:** `operator2@kemlu.go.id`
    - **Verifikator:** `verifikator@kemlu.go.id`
    - **Viewer (Pimpinan):** `viewer@kemlu.go.id`

Contoh file CSV untuk uji upload tersedia di `database/samples/uji_upload.csv`.

---

## 2. Database Design & ERD

### Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ TRADE_RECORD_VERSIONS : submits
    USERS ||--o{ TRADE_RECORD_VERSIONS : verifies
    USERS ||--o{ IMPORT_BATCHES : uploads
    USERS ||--o{ AUDIT_LOGS : triggers
    COUNTRIES ||--o{ TRADE_RECORDS : reporter
    COUNTRIES ||--o{ TRADE_RECORDS : partner
    PRODUCTS ||--o{ TRADE_RECORDS : classifies
    DATA_SOURCES ||--o{ TRADE_RECORDS : supplies
    IMPORT_BATCHES ||--o{ TRADE_RECORD_VERSIONS : groups
    TRADE_RECORDS ||--o{ TRADE_RECORD_VERSIONS : has_versions

    TRADE_RECORDS {
        bigint id PK
        bigint reporter_country_id FK
        bigint partner_country_id FK
        bigint product_id FK
        bigint data_source_id FK
        smallint year
        string trade_type
        bigint current_approved_version_id
        int lock_version
    }

    TRADE_RECORD_VERSIONS {
        bigint id PK
        bigint trade_record_id FK
        int version_number
        decimal value_usd
        string status
        string change_type
        text rejection_reason
        bigint import_batch_id FK
        bigint submitted_by FK
        bigint verified_by FK
    }
```

### Alasan Pemilihan Struktur, Integritas, & Penanganan Kasus Khusus

- **Normalisasi Master (`countries`, `products`, `data_sources`):** Memastikan sumber data baru (mis. BPS, Eurostat) dapat ditambahkan melalui baris baru di `data_sources` tanpa mengubah skema `trade_records`.
- **Pemisahan `trade_records` dan `trade_record_versions`:**
    - _Natural key_ unik `(reporter_country_id, partner_country_id, product_id, data_source_id, year, trade_type)` membedakan **data dari sumber berbeda** (ID 1 Trade Map vs ID 3 UN Comtrade menjadi 2 baris `trade_records` terpisah).
    - **Data duplikat** (ID 2) dideteksi saat kombinasi natural key & nilai identik sudah ada, lalu diblokir dan dicatat di `audit_logs`.
    - **Revisi data** (ID 8) membuat baris baru pada `trade_record_versions` (`version_number = 2`, `status = pending`), sementara `current_approved_version_id` tetap menunjuk ke versi resmi lama hingga disetujui Verifikator.
    - **Data tidak lengkap:** Ditolak pada tahap validasi form/CSV sebelum menyentuh tabel utama.
    - **Anti Double-Counting pada Agregasi:** Query agregasi menggunakan `ROW_NUMBER() OVER (PARTITION BY reporter, partner, product, year, trade_type ORDER BY ds.priority ASC)` dan hanya mengambil `current_approved_version_id`.

---

## 3. 5 Query SQL (Bagian 1.B)

Seluruh query SQL tersedia lengkap di [`database/sql/queries.sql`](database/sql/queries.sql) mencakup:

1. Identifikasi potensi duplikat.
2. Perbedaan nilai dari 2+ sumber.
3. Top 3 produk pertumbuhan ekspor tertinggi (2024 vs 2023).
4. Neraca perdagangan Indonesia per negara mitra.
5. Riwayat perubahan nilai berdasarkan produk, negara, tahun, dan sumber tertentu.

---

## 4. Dokumentasi REST API

### `GET /api/trades`

Mengembalikan data perdagangan yang sudah dipublikasikan (`Approved`).

**Query Parameters:**

- `reporter` (opsional): nama/kode negara reporter (mis. `Indonesia`)
- `partner` (opsional): nama/kode negara mitra (mis. `Japan`)
- `tahun` / `year` (opsional): tahun transaksi (mis. `2024`)
- `hs_code` (opsional): kode HS (mis. `2701`)
- `trade_type` (opsional): `Export` atau `Import`
- `per_page` (opsional, default `15`, maks `100`)

**Contoh Penggunaan:**

```bash
curl "http://127.0.0.1:8000/api/trades?reporter=Indonesia&partner=Japan&tahun=2024&hs_code=2701"
```

### `POST /api/trades` (Protected)

Hanya dapat diakses oleh user terautentikasi dengan role `operator` (middleware `role:operator`). Jika `viewer` mencoba mengakses endpoint ini, sistem mengembalikan `403 Forbidden`.

---

## 5. Problem Solving & System Evaluation (Bagian 4.1)

| No  | Permasalahan                                | Kemungkinan Penyebab                                         | Pencegahan di Sistem                                                                                   | Pendekatan Lanjutan                                                 |
| --- | ------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------- |
| 1   | Upload file yang sama 2x menggandakan nilai | Tidak ada _idempotency check_ terhadap isi file maupun baris | Hashing **SHA-256** (`import_batches.file_hash` unique) + deteksi duplikat per baris sebelum commit    | Tambahkan _idempotency key_ per batch upload & background queue     |
| 2   | 2 operator ubah data bersamaan              | Tidak ada _locking_ (_lost update_)                          | **Optimistic Locking** (`lock_version`) + `lockForUpdate()` pada transaksi DB                          | Tampilkan _diff_ antar-revisi jika terjadi konflik                  |
| 3   | Viewer akses API ubah data                  | Otorisasi hanya di UI frontend, API tidak diproteksi         | Middleware `EnsureRole` (`role:operator`) di backend & `routes/api.php` (`403 Forbidden`)              | Gunakan Laravel Sanctum token dengan _abilities/scopes_ per role    |
| 4   | Lambat pada 100.000+ baris                  | _Full table scan_, tidak ada index komposit                  | **Composite Index** pada `(year, trade_type)`, `(reporter, partner, year)`, dan `(status, created_at)` | _Materialized summary table_ / _read replica_ / _cursor pagination_ |
| 5   | Data disetujui tapi dashboard belum berubah | Cache dashboard tidak di-invalidate saat approval            | `TradeService::approveVersion()` memanggil `Cache::forget(DASHBOARD_CACHE_KEY)`                        | Gunakan _cache tags_ atau _event-driven cache warming_              |

Seluruh skenario di atas (1, 2, 3, dan 5) telah dibuktikan melalui simulasi uji otomatis di `tests/Feature/TradeSystemTest.php` (`php artisan test`).

---

## 6. Artificial Intelligence & Verifikasi Database (Bagian 4.2)

- Fitur AI pada `/ai-assistant` menerjemahkan pertanyaan bahasa natural ke query database terstruktur terhadap data `Approved` (dengan deduplikasi sumber prioritas).
- **Pembedaan Pertanyaan:** Jika entitas/tahun tidak tersedia di database (mis. ekspor ke Brazil 2025), sistem mengembalikan `answerable: false` (`INSUFFICIENT_DATA`) dan menolak menjawab tanpa data pendukung.
- **Verifikasi Jawaban:** Setiap jawaban disertai `verification_status: VERIFIED_AGAINST_DB` dan `evidence` JSON berisi angka mentah hasil query SQL sehingga jawaban tidak dapat bertentangan dengan database (_zero hallucination_).

---

## 7. Catatan Penggunaan AI

| Alat        | Tujuan                    | Bagian yang Dibantu                                                   | Verifikasi                            | Perubahan                                                                             |
| ----------- | ------------------------- | --------------------------------------------------------------------- | ------------------------------------- | ------------------------------------------------------------------------------------- |
| Antigravity | Membangun prototipe       | Skema migrasi, kode Laravel, query SQL, feature test                  | `php artisan test` dan uji di browser | Dipakai sebagai dasar; konfigurasi build, format kode, dan tes diperbaiki             |
| Claude      | Bantuan teknis dan materi | Instalasi Git, perbaikan CI, query SQL, materi presentasi, contoh CSV | Build, test, dan query di phpMyAdmin  | Konfigurasi Vite, paket npm, format kode, hapus tes bawaan template, baseline PHPStan |

Seluruh hasil bantuan AI diperiksa kembali, dan penulis bertanggung jawab atas seluruh hasil pengerjaan.

# API Atlet — Proyek Akhir Teknologi Web Service

**Nama:** Bulan Hidayatul Hikmah **NIM:** 23670116 **Objek UTS:** Atlet (`/atlet`)

Aplikasi utuh berbasis REST API (PHP + MySQL/MariaDB + PDO) untuk manajemen atlet dan jadwal latihan, lanjutan proyek UTS `api-atlet-auth`.

- **Resource utama:** `/atlet` (objek UTS) · **Resource kedua:** `/jadwal-latihan` (berelasi ke `atlet` dan `users` lewat foreign key)
- **Role:** `admin`, `pelatih`, `atlet` (role terendah = `atlet`)
- **API pihak ketiga (dipanggil dari server dengan cURL):** Open-Meteo (cuaca lokasi latihan) dan TheSportsDB (info klub atlet)
- **Dokumentasi:** `docs/openapi.yaml` + Swagger UI di `/docs/` + koleksi Postman (44 request) di `postman/`

## Struktur folder

```
proyek-akhir-23670116/
├── server/            API PHP (index.php = router, handlers/, jwt.php, fungsi.php, thirdparty.php, cache/)
├── client/            client web (HTML + CSS + JavaScript)
├── database/          database.sql (struktur + data awal + akun uji tiap role)
├── docs/              openapi.yaml + Swagger UI (disimpan lokal, tetap jalan tanpa internet)
├── postman/           API-Atlet.postman_collection.json
├── .env.example       contoh pengaturan (tanpa rahasia asli)
├── Dockerfile, docker-compose.yml   (bonus Docker)
└── README.md
```

## Cara menjalankan

### A. Laragon (Windows)

1. Ekstrak ZIP ke `C:\laragon\www\proyek-akhir-23670116` lalu **Start All** di Laragon (Apache + MySQL). Pastikan `mod_rewrite` aktif (bawaan Laragon).
2. Salin `.env.example` menjadi `.env`, lalu isi `JWT_SECRET` dengan teks acak minimal 32 karakter. Contoh membuatnya di terminal VS Code (PowerShell):
   ```powershell
   Copy-Item .env.example .env
   php -r "echo bin2hex(random_bytes(32));"
   ```
   Pengaturan database bawaan Laragon (`root`, tanpa password) sudah sesuai di `.env.example`.
3. Impor database (pilih salah satu):
   - **HeidiSQL / phpMyAdmin** bawaan Laragon: impor `database/database.sql`; atau
   - terminal VS Code (PowerShell, dari folder proyek):
     ```powershell
     Get-Content database\database.sql | mysql -u root
     ```
     Jika `mysql` tidak dikenali, pakai alamat lengkap `mysql.exe` di folder `C:\laragon\bin\mysql\...\bin\`, atau gunakan HeidiSQL.
4. Buka:
   - Aplikasi (client): <http://localhost/proyek-akhir-23670116/client/> (atau <http://proyek-akhir-23670116.test/client/> dengan *pretty URL* Laragon)
   - API: `http://localhost/proyek-akhir-23670116/server`
   - Swagger UI: <http://localhost/proyek-akhir-23670116/docs/>

### B. Docker (bonus)

```powershell
docker compose up -d --build
```
Aplikasi: <http://localhost:8080/client/> · API: `http://localhost:8080/server` · Swagger UI: <http://localhost:8080/docs/>.
Database otomatis dibuat dari `database/database.sql`. Secret bisa diubah lewat file `.env` (variabel `JWT_SECRET`, `DB_PASS`). Cek status: `docker compose ps`. Hentikan dan hapus data: `docker compose down -v`.

### Postman

Impor `postman/API-Atlet.postman_collection.json`. Variabel `baseUrl` bawaan `http://localhost/proyek-akhir-23670116/server` (Docker: `http://localhost:8080/server`). Jalankan **Collection Runner** dari database yang baru diimpor: token tiap role terisi otomatis dari request login, dan semua request memiliki test.

## Akun uji

| Role | Username | Password | Keterangan |
|---|---|---|---|
| admin | `admin` | `Admin12345` | kelola pengguna, atlet, jadwal, dan log |
| pelatih | `pelatih` | `Pelatih123` | kelola atlet & jadwal yang ia buat |
| atlet | `atlet01` | `Atlet12345` | terhubung ke atlet ATL-001 (Rizki Ramadhan) |
| atlet | `atlet02` | `Atlet12345` | terhubung ke atlet ATL-002 (Dewi Anggraini) |

Akun yang mendaftar sendiri lewat `/auth/register` otomatis berperan **atlet**; hanya admin yang dapat mengubah role (`PATCH /users/{id}/role`). Agar akun baru melihat jadwal, admin menghubungkannya ke data atlet (field `user_id` pada form atlet).

## Matriks akses

| Endpoint | admin | pelatih | atlet |
|---|---|---|---|
| `POST /auth/register`, `POST /auth/login` | publik | publik | publik |
| `GET /auth/me` | ✔ | ✔ | ✔ |
| `GET /users`, `PATCH /users/{id}/role` | ✔ | 403 | 403 |
| `GET /atlet`, `GET /atlet/{id}`, `GET /atlet/{id}/klub` | ✔ | ✔ | ✔ |
| `POST /atlet`, `PUT /atlet/{id}` | ✔ | ✔ | 403 |
| `DELETE /atlet/{id}` | ✔ | 403 | 403 |
| `GET /jadwal-latihan`, `GET /jadwal-latihan/{id}`, `GET /jadwal-latihan/{id}/cuaca` | semua jadwal | hanya jadwal yang ia buat | hanya jadwal miliknya* |
| `POST /jadwal-latihan` | ✔ | ✔ | 403 |
| `PUT`, `DELETE /jadwal-latihan/{id}` | semua | hanya miliknya | 403 |
| `PATCH /jadwal-latihan/{id}` | semua | hanya miliknya | miliknya, hanya `status` dan `catatan` |
| `GET /logs` | ✔ | 403 | 403 |

\* "Milik atlet" = jadwal dari atlet yang `atlet.user_id`-nya sama dengan akun yang login. Mengakses jadwal orang lain → **403**; data tidak ada → **404**; tanpa token/token rusak/kedaluwarsa → **401**.

## Ringkasan fitur (F1–F8)

| Fitur | Implementasi |
|---|---|
| F1 Pendaftaran | `POST /auth/register`; validasi nama/username (4–30 huruf/angka)/email/password (≥ 8); `password_hash()`; duplikat → 409; role dari client diabaikan (default `atlet`); respons 201 tanpa password |
| F2 Jenis akun | 3 role + matriks di atas; `GET /users`, `PATCH /users/{id}/role`; 403; kepemilikan data pada `/jadwal-latihan`. Role dibaca dari database pada setiap request sehingga perubahan role oleh admin langsung berlaku. Admin tidak boleh mengubah role akunnya sendiri |
| F3 Login & token | `POST /auth/login` → JWT HS256 (`sub, username, role, iat, exp`, maks. 1 jam); `GET /auth/me`; pesan gagal seragam; rate limit 5 gagal/5 menit/IP → 429; `alg=none` ditolak; `JWT_SECRET` dan password DB dari `.env` |
| F4 Resource | CRUD `/atlet` dan `/jadwal-latihan` (FK `atlet_id`, `created_by`); `?page=&limit=&q=&sort=` (+ filter); status 200/201/400/401/403/404/409/422; prepared statement di semua query; jadwal bentrok → 409 |
| F5 Logging | tabel `log_api` (waktu, method, path, status, IP, username, durasi ms). Hanya path yang dicatat (tanpa query/body) sehingga password/token tidak tercatat. Panggilan ke API pihak ketiga dicatat sebagai `jenis=pihak_ketiga` (berhasil/gagal; API key disamarkan). `GET /logs` khusus admin dengan `?status=&username=&jenis=&method=`, paginasi, sort |
| F6 API pihak ketiga | lihat bagian berikut |
| F7 Dokumentasi | `docs/openapi.yaml` (OpenAPI 3.0.3, bearerAuth, skema, contoh, kode error) + Swagger UI `/docs/` + Postman 44 request dengan test, variabel `baseUrl`/token, chaining login → token |
| F8 Client web | daftar, login, beranda sesuai role (hak akses dan ringkasan data), CRUD atlet & jadwal, data cuaca/klub, halaman pengguna & log (admin). Token di `sessionStorage`, dikirim via header `Authorization`. Nama dan NIM tampil di header/footer. Responsif (tabel menjadi kartu di layar ponsel) |

## API pihak ketiga (F6)

| Endpoint kita | Layanan | Data yang diolah |
|---|---|---|
| `GET /jadwal-latihan/{id}/cuaca` | [Open-Meteo](https://open-meteo.com/) `api.open-meteo.com/v1/forecast` (tanpa API key, gratis non-komersial, lisensi CC BY 4.0) | prakiraan 16 hari dari koordinat jadwal → disaring menjadi kondisi (bahasa Indonesia), suhu min/maks, peluang hujan, angin; dipilih hari jadwal + 7 hari ke depan + **saran latihan** |
| `GET /atlet/{id}/klub` | [TheSportsDB](https://www.thesportsdb.com/) `searchteams.php` (kunci uji gratis `3` di `.env`) | pencarian tim atlet → nama, liga, negara, tahun berdiri, stadion, lencana, deskripsi singkat |

- Dipanggil **dari server** dengan PHP cURL (bukan dari browser); timeout total 5 detik, koneksi 3 detik.
- **Gagal → fallback:** cache berkas JSON (`server/cache/`; cuaca segar 30 menit, klub 24 jam). Bila layanan gagal, dipakai cache lama (`"basi": true`); bila tidak ada cache sama sekali → **503** dengan pesan rapi. Aplikasi lain tetap berjalan.
- Respons mencantumkan `sumber` (nama, URL, lisensi) dan `dari_cache`/`basi`.
- API key hanya di `.env` server (tidak pernah di JavaScript client). Setiap panggilan tercatat di `log_api`.
- **Untuk demo "layanan gagal":** set `SIMULASI_API_GAGAL=true` di `.env`, lalu panggil endpoint cuaca/klub; atau matikan internet. Kembalikan ke `false` sesudahnya.
- Syarat pemakaian: Open-Meteo wajib atribusi untuk pemakaian non-komersial (dicantumkan di respons dan dokumentasi); data di-cache sehingga permintaan ke layanan luar sedikit.
- Tim yang bukan klub profesional (mis. "Klub Tirta Jateng") tidak ada di TheSportsDB; respons tetap 200 dengan `ditemukan: false`. Coba `?tim=Arsenal` untuk contoh yang ditemukan.

## Keputusan desain

- **Mengapa role admin/pelatih/atlet:** meniru organisasi pembinaan atlet — admin mengelola sistem, pelatih menyusun jadwal, atlet melihat dan melaporkan status latihan miliknya.
- **Mengapa Open-Meteo:** latihan outdoor bergantung cuaca; jadwal sudah punya lokasi/koordinat sehingga saran latihan bisa dibuat. **TheSportsDB:** melengkapi profil atlet dengan info klub.
- **Mengapa role dibaca dari database, bukan dari token:** perubahan role langsung berlaku dan akun yang dihapus tidak dapat memakai token lama; token tetap memuat role sesuai ketentuan tugas.
- **Mengapa 409 untuk jadwal bentrok:** satu atlet tidak boleh berlatih di dua tempat pada jam yang beririsan.

## Skenario demo (urut)

1. Tunjukkan aplikasi berjalan (Laragon hijau / `docker compose ps`) dan buka `/client/`.
2. Daftar akun baru → di database: `SELECT username, password_hash, role FROM users;` (hash bcrypt `$2y$…`).
3. Login → tunjukkan token di DevTools (Application → Session Storage), lalu tampilkan isi payload (`role`, `exp`) lewat Console:
   ```js
   JSON.parse(atob(sessionStorage.getItem('token').split('.')[1].replace(/-/g,'+').replace(/_/g,'/')))
   ```
4. Sebagai atlet: lihat jadwal sendiri; coba buka menu Pengguna/Log → 403 (atau di Swagger: `GET /users` → 403).
5. Login admin → ubah role akun baru di menu Pengguna; login pelatih → tambah atlet/jadwal.
6. Klik **Cuaca** pada jadwal; lalu `SIMULASI_API_GAGAL=true` untuk menunjukkan fallback cache / 503.
7. Menu **Log** → jejak langkah 2–6 (termasuk baris `pihak_ketiga`).
8. Buka `/docs/` (Swagger UI) dan jalankan Collection Runner Postman.

## Pemecahan masalah

- **`500`/"Terjadi kesalahan pada server"**: lihat log error Apache/PHP. Penyebab umum: `.env` belum dibuat, `JWT_SECRET` kurang dari 16 karakter, atau database belum diimpor.
- **Header `Authorization` tidak terbaca**: pastikan `server/.htaccess` ikut ter-ekstrak dan `mod_rewrite` aktif.
- **Cuaca/klub selalu 503 padahal internet hidup** (Laragon): kemungkinan verifikasi SSL cURL gagal. Unduh `cacert.pem` dari curl.se, lalu isi `CURL_CAINFO=C:\laragon\etc\ssl\cacert.pem` di `.env` (atau cek `curl.cainfo` di `php.ini`). Hindari `CURL_VERIFY_SSL=false` kecuali hanya untuk uji sementara.
- **429 saat login**: terlalu banyak percobaan gagal; tunggu sesuai `retry_after` atau jalankan `DELETE FROM login_gagal;`.


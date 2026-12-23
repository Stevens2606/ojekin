<div align="center">

# 🏍️ Ojekin

**Aplikasi pemesanan ojek online — versi web (Laravel) dan aplikasi Android (Flutter) — terinspirasi dari layanan ride-hailing seperti GoRide.**

Penumpang memilih titik jemput & tujuan di peta, melihat estimasi harga, memesan, lalu memantau posisi driver yang bergerak secara *real-time*. Driver menyalakan status online, menerima pesanan terdekat, dan mengantar penumpang sampai tujuan.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-default-003B57?logo=sqlite&logoColor=white)
![Flutter](https://img.shields.io/badge/Flutter-Android-02569B?logo=flutter&logoColor=white)
![Leaflet](https://img.shields.io/badge/Leaflet-OpenStreetMap-199900?logo=leaflet&logoColor=white)
![Tests](https://img.shields.io/badge/tes-151%20lulus-0b8a4a)

![Demo penumpang: memilih rute, memesan ojek, memantau driver, lalu memberi rating](docs/demo-penumpang.gif)

</div>

> Proyek portofolio. Tidak berafiliasi dengan perusahaan ride-hailing mana pun.

| | Web | Android |
|---|---|---|
| Teknologi | Laravel 13 + Blade + Leaflet | Flutter + flutter_map |
| Penumpang & driver | ✅ | ✅ (satu aplikasi, dua peran) |
| Pesan, pantau driver, waktu tiba langsung | ✅ | ✅ |
| Rating, riwayat, profil | ✅ | ✅ |
| Login | Session (cookie) | Token Bearer (`/api/v1`) |

Keduanya memakai **server dan database yang sama**, jadi penumpang bisa memesan dari aplikasi Android dan driver menerimanya dari web (atau sebaliknya).

---

## 📸 Screenshot

### Sebelum login
| Masuk | Daftar | Lupa password |
|---|---|---|
| ![Masuk](docs/screenshots/01-login.png) | ![Daftar](docs/screenshots/17-daftar.png) | ![Lupa password](docs/screenshots/18-lupa-password.png) |

### Penumpang
| Beranda | Pilih rute | Mencari driver |
|---|---|---|
| ![Beranda](docs/screenshots/02-penumpang-beranda.png) | ![Pilih rute](docs/screenshots/03-penumpang-pilih-rute.png) | ![Mencari driver](docs/screenshots/04-penumpang-mencari-driver.png) |

| Driver tiba | Chat | Rating |
|---|---|---|
| ![Driver tiba](docs/screenshots/05-penumpang-driver-tiba.png) | ![Chat](docs/screenshots/06-chat.png) | ![Rating](docs/screenshots/07-rating.png) |

| Saldo OjekinPay | Riwayat |
|---|---|
| ![Saldo](docs/screenshots/08-saldo-ojekinpay.png) | ![Riwayat](docs/screenshots/09-riwayat.png) |

### Driver
| Beranda | Pesanan masuk | Mengantar |
|---|---|---|
| ![Beranda driver](docs/screenshots/10-driver-beranda.png) | ![Pesanan masuk](docs/screenshots/11-driver-pesanan-masuk.png) | ![Mengantar](docs/screenshots/12-driver-mengantar.png) |

### Admin
| Dasbor | Pengguna |
|---|---|
| ![Dasbor](docs/screenshots/13-admin-dasbor.png) | ![Pengguna](docs/screenshots/14-admin-pengguna.png) |

| Daftar pesanan | Detail pesanan |
|---|---|
| ![Daftar pesanan](docs/screenshots/20-admin-daftar-pesanan.png) | ![Detail pesanan](docs/screenshots/19-admin-detail-pesanan.png) |

### Aplikasi Android (Flutter)
| Pesan ojek | Beranda driver |
|---|---|
| <img src="docs/screenshots/15-android-pesan.png" width="260"> | <img src="docs/screenshots/16-android-driver.png" width="260"> |

## ✨ Fitur

### 🧍 Penumpang
- **Beranda** setelah login: kotak "Mau ke mana?", menu layanan (Ride; Send & Food segera), kartu pesanan berjalan, pengingat rating, **tujuan terakhir** (pesan lagi sekali ketuk), ringkasan bulan ini
- Daftar & login sebagai **penumpang**
- Pilih **titik jemput** dan **tujuan** dengan **mengetik alamat** (saran otomatis), klik peta, geser penanda, atau tombol **GPS**
- Alamat otomatis dari koordinat (OpenStreetMap Nominatim)
- **Estimasi jarak, waktu & harga** sebelum memesan (dihitung di server dari **rute jalan sebenarnya**)
- Garis **rute mengikuti jalan** (OSRM) + tombol **zoom cepat** ke titik jemput, tujuan, driver, atau seluruh rute
- Pesan ojek, **batalkan** selama belum dijemput
- Lihat data driver (nama, plat nomor, no. HP) dan **posisi driver bergerak di peta**
- **Waktu tiba langsung**: "Driver tiba ± 5 menit lagi" saat dijemput, lalu "Sampai tujuan ± 10 menit lagi" + jam perkiraan tiba saat diantar; sisa rute ikut menyusut mengikuti posisi motor
- **Riwayat perjalanan** + total perjalanan & total pengeluaran
- **Beri rating 1–5 bintang + ulasan** untuk driver setelah perjalanan selesai (langsung di panel pesanan, atau belakangan dari halaman Riwayat)
- Lihat **rating rata-rata driver** sebelum dan selama perjalanan

### 🏍️ Driver
- **Beranda driver**: saklar online besar, pendapatan & perjalanan hari ini/minggu ini, rating, **pesanan masuk** (bisa langsung diterima), perjalanan terakhir; peta kerja terpisah di `/driver/peta`
- Daftar sebagai **driver** dengan plat nomor kendaraan
- Tombol **online / offline**
- Mengirim **lokasi GPS tiap 5 detik**
- **Penugasan otomatis**: pesanan baru ditawarkan ke driver online **terdekat** dulu dengan hitung mundur **15 detik** (`OJEKIN_OFFER_SECONDS`); kalau tidak diterima, pindah ke driver berikutnya. Setelah semua driver dalam radius 10 km ditawari, pesanan terbuka untuk semua
- Daftar **pesanan terdekat** (radius 10 km, diurutkan dari yang paling dekat)
- **Terima pesanan** — aman walau dua driver menekan bersamaan; hanya untuk pesanan dalam radius 10 km
- Ubah status: **jemput → selesai**, hanya kalau posisi driver memang dekat (≤ 500 m dari titik jemput, ≤ 1 km dari tujuan, atau setelah waktu tempuh wajar lewat supaya pesanan tidak macet)
- **Mode simulasi**: klik peta untuk menggeser posisi (untuk tes di laptop tanpa GPS)
- **Riwayat** + total perjalanan & total pendapatan
- **Rating rata-rata** di dasbor & riwayat, plus bintang dan ulasan dari tiap penumpang

### 👤 Profil
- Halaman **Profil saya**: statistik, ulasan (driver), ubah nama / no. HP / plat, dan ganti password
- **Lupa password**: tautan sekali pakai dikirim ke email, berlaku 60 menit; setelah diganti, semua perangkat harus masuk lagi (web & aplikasi Android)
- Ketuk kartu driver / penumpang saat perjalanan untuk melihat **profilnya** (rating, jumlah perjalanan, ulasan terbaru, jumlah pembatalan)
- Profil hanya bisa dilihat oleh orang yang **pernah satu perjalanan**; email & lokasi tidak ditampilkan

### 💬 Chat penumpang ↔ driver
- Chat per pesanan, terbuka setelah driver menerima pesanan sampai perjalanan selesai (setelah itu hanya bisa dibaca)
- **Balasan cepat** ("Saya sudah di titik jemput", "Mohon tunggu sebentar", …), badge **pesan belum dibaca**, centang **✓✓ dibaca**
- Ada di web & aplikasi Android (server sama); hanya penumpang & driver pesanan itu yang bisa membaca

### 💳 Pembayaran: Tunai & OjekinPay
- Penumpang memilih **Tunai** atau **OjekinPay** (saldo) saat memesan; pilihan OjekinPay ditolak kalau saldo kurang
- **OjekinPay:** harga langsung dipotong dari saldo saat memesan, dan dikembalikan kalau pesanan batal (dikurangi biaya pembatalan, kalau ada)
- **Isi saldo** lewat **Midtrans** (QRIS, GoPay, transfer bank, kartu), bisa dicoba gratis di mode *sandbox*, atau dengan tombol **Isi saldo demo** di mode simulasi
- **Komisi aplikasi 10%** dari tarif perjalanan:
  - OjekinPay → saldo driver bertambah *tarif − komisi*
  - Tunai → driver memegang uangnya, jadi komisi dipotong dari saldo driver (saldo bisa minus; kalau lebih dari **Rp 50.000**, driver hanya bisa menerima pesanan OjekinPay sampai saldo diisi, batasnya diatur dengan `OJEKIN_DRIVER_MAX_DEBT`)
- Halaman **Saldo** (web & aplikasi): saldo, riwayat transaksi, pendapatan bersih & komisi driver hari ini
- Admin melihat metode bayar, komisi per pesanan, dan komisi hari ini/bulan ini

### 🚫 Aturan pembatalan
- **Alasan wajib** saat penumpang membatalkan (Driver terlalu lama, Salah titik jemput, Berubah rencana, …)
- **Gratis** selama mencari driver dan **2 menit** pertama setelah driver menerima; setelah itu, atau kalau driver sudah tiba, kena **biaya Rp 5.000** yang ditambahkan ke **pesanan berikutnya**
- Tetap gratis kalau **driver terlambat** lebih dari 5 menit dari perkiraan tibanya
- Driver menekan **"Saya sudah sampai"** (harus ≤ 500 m dari titik jemput), penumpang langsung diberi tahu dan driver **menunggu 5 menit**
- Kalau penumpang tak muncul setelah waktu tunggu habis, driver boleh membatalkan dengan alasan **"Penumpang tidak datang"**, tanpa sanksi untuk driver
- Pesanan yang **15 menit** belum dapat driver **dibatalkan otomatis** tanpa biaya (saldo OjekinPay kembali); driver yang posisinya **5 menit** tidak diperbarui dianggap tidak online
- Semua angka bisa diatur di `.env`: `OJEKIN_CANCEL_FREE_MINUTES`, `OJEKIN_CANCEL_FEE`, `OJEKIN_CANCEL_LATE_GRACE`, `OJEKIN_WAIT_MINUTES`, `OJEKIN_SEARCH_EXPIRE_MINUTES`, `OJEKIN_DRIVER_LOCATION_MINUTES`
- Di server, jalankan scheduler Laravel (cron `* * * * * php artisan schedule:run`); di laptop tidak wajib, karena pesanan juga diperiksa saat penumpang membuka aplikasi

### 🛡️ Panel admin (web)
- **Dasbor**: pendapatan hari ini & bulan ini, pesanan hari ini, pesanan berjalan, driver online, grafik 14 hari, **peta langsung** driver & pesanan (diperbarui tiap 10 detik)
- **Verifikasi driver**: driver yang baru daftar berstatus *menunggu verifikasi* dan **tidak bisa online** sampai disetujui admin; admin bisa **menyetujui** atau **menolak** (dengan alasan)
- **Kelola pengguna**: cari & filter (peran, status), detail (statistik, ulasan, riwayat pesanan), **blokir / aktifkan kembali** akun — akun yang diblokir langsung dikeluarkan dari web & aplikasi, dan pesanannya yang berjalan dibatalkan tanpa biaya (penumpang yang sudah dijemput tetap diantar)
- **Kelola pesanan**: filter status, tanggal & kata kunci, detail dengan peta & **linimasa**, **batalkan pesanan macet** (alasan terlihat oleh penumpang)

### 🧪 Mode simulasi (untuk tes & demo)
- Driver bisa **pindah ke dekat pesanan** mana pun dan **jalan otomatis** mengikuti rute jalan (1× / 5× / 10× / 20×), sehingga alur jemput → antar & waktu tiba bisa dicoba tanpa bergerak sungguhan
- Di server publik: `OJEKIN_SIMULATION=demo` (hanya akun demo) atau `false`; bawaan di production mati

### 📱 Aplikasi Android (Flutter)
- Folder [`mobile/`](mobile/README.md): **satu aplikasi untuk penumpang & driver**, tampilan menyesuaikan peran
- Semua fitur utama web: peta OSM, cari alamat, GPS, estimasi lewat jalan, pesan, **waktu tiba langsung**, rating, riwayat, profil
- Driver: kirim GPS otomatis atau **mode simulasi** (ketuk peta), terima pesanan, ubah status
- Alamat server bisa diatur dari aplikasi (⚙️ di layar login) — emulator, HP di Wi-Fi yang sama, atau hosting
- Telepon driver / penumpang langsung dari aplikasi

### 🔌 API (`/api/v1`)
- Login & daftar mengembalikan **token Bearer**; token disimpan di database dalam bentuk **hash SHA-256**
- Logout hanya mengeluarkan **perangkat itu**; ganti password mengeluarkan **perangkat lain**
- Endpoint pesanan memakai **controller yang sama dengan web**, jadi aturan bisnisnya tetap satu

| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/login`, `/daftar` | dapat token |
| POST | `/lupa-password`, `/ganti-password` | kirim tautan ke email & ganti password dengan token dari tautan |
| GET | `/me` · POST `/logout` | akun yang sedang login |
| POST | `/penumpang/estimasi`, `/penumpang/pesan` | harga & buat pesanan |
| GET | `/penumpang/pesanan-aktif` | pantau pesanan (polling) |
| POST | `/penumpang/pesanan/{id}/batal`, `/nilai` | batal & rating |
| POST | `/driver/status`, `/driver/lokasi` | online/offline & GPS |
| GET | `/driver/pesanan` | pesanan aktif / terdekat |
| POST | `/driver/pesanan/{id}/terima`, `/jemput`, `/selesai` | ubah status |
| GET | `/riwayat`, `/profil`, `/pengguna/{id}`, `/rute` | riwayat, profil, rute jalan |
| GET | `/penumpang/beranda`, `/driver/beranda` | data Beranda |
| GET · POST | `/pesanan/{id}/chat` | chat (`?after_id=`, `?peek=1` untuk badge) |

### 🌐 Web bisa dipasang di HP (PWA)
- Ikon di layar utama, tampil tanpa address bar, halaman offline

### 🔐 Keamanan
- Middleware `role` → penumpang tidak bisa membuka halaman driver, dan sebaliknya
- **Nomor HP penumpang** baru terlihat oleh driver setelah pesanan diterima
- Harga **selalu dihitung ulang di server** (harga kiriman browser diabaikan)
- Perubahan status memakai *conditional update* sehingga tidak bisa lompat status
- Rating hanya untuk perjalanan **milik sendiri** yang **sudah selesai**, dan hanya **sekali** (`UPDATE … WHERE rating IS NULL`)
- Proteksi CSRF (web), token API di-*hash*, password di-*hash*, *rate limit* login & API
- Lupa password: jawaban sama untuk email terdaftar atau tidak, dan alamat tautan diambil dari `APP_URL`, bukan dari header permintaan

---

## 🛠️ Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | Laravel 13 (PHP 8.3) + API JSON (`/api/v1`) |
| Tampilan web | Blade + CSS biasa (mobile-first) + PWA |
| Aplikasi Android | Flutter (flutter_map, geolocator, provider) |
| Rute jalan | OSRM (data OpenStreetMap) |
| Database | SQLite (default), bisa diganti MySQL |
| Peta | Leaflet.js + OpenStreetMap |
| Real-time | Polling tiap 3 detik (rencana: Laravel Reverb) |
| Tes | PHPUnit (Feature test) + flutter_test |

---

## 🚀 Cara Install

**Kebutuhan:** PHP 8.3+, Composer, Git. (Node.js tidak wajib.)

```bash
git clone https://github.com/Stevens2606/ojekin.git
cd ojekin

composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate

# Buat database SQLite + tabel + akun demo
php artisan migrate --seed    # jawab "yes" bila diminta membuat database.sqlite

php artisan serve
```

Buka **http://localhost:8000**

### 👤 Akun demo

| Peran | Email | Password |
|---|---|---|
| Penumpang | `penumpang@demo.test` | `password` |
| Driver | `driver@demo.test` | `password` |
| Admin | `admin@demo.test` | `password` |

> Akun admin hanya bisa dipakai di versi web (`/admin`).

> 💡 **Tips tes di satu laptop:** buka penumpang di jendela biasa dan driver di jendela **Incognito** (atau browser lain), supaya bisa login dua akun sekaligus. Di halaman driver, nyalakan **Online** dan **Mode simulasi**, lalu klik-klik peta untuk "menyetir" motor.

### 💳 Mengaktifkan Midtrans (isi saldo online)
Tanpa Midtrans, saldo tetap bisa diisi dengan tombol **Isi saldo demo** (selama `OJEKIN_SIMULATION=true`).

1. Daftar gratis di [Midtrans](https://dashboard.sandbox.midtrans.com/) lalu buka **Settings → Access Keys** (mode *Sandbox*).
2. Salin kuncinya ke `.env`:
   ```env
   MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxx
   MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxx
   MIDTRANS_PRODUCTION=false
   ```
3. Jalankan `php artisan config:clear`, buka halaman **Saldo**, pilih jumlah, lalu **Bayar lewat Midtrans**.
4. Di sandbox tidak ada uang sungguhan. Untuk QRIS/GoPay, salin URL gambar QR ke simulator QRIS Midtrans.

Saldo masuk saat halaman pembayaran ditutup atau saat tombol **Cek status** ditekan. Server menanyakan statusnya langsung ke Midtrans, jadi tetap jalan di `localhost`.
Kalau server sudah punya alamat publik, isi **Payment Notification URL** di dasbor Midtrans dengan `https://alamat-kamu/midtrans/notifikasi` supaya saldo masuk otomatis. Notifikasinya diverifikasi dengan *signature key*.

> ⚠️ Jangan pernah commit `.env`: **Server Key** bersifat rahasia.

### ✉️ Mengirim email (lupa password)
Bawaannya `MAIL_MAILER=log`: email **tidak dikirim**, hanya ditulis ke `storage/logs/laravel.log`, jadi tautannya bisa disalin dari sana saat tes di laptop.
Untuk mengirim sungguhan, isi `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, dan `MAIL_FROM_ADDRESS` di `.env`, pastikan `APP_URL` alamat yang bisa dibuka pengguna, lalu jalankan `php artisan config:clear`.

### 🌍 Memasang di server publik
Lihat **[docs/HOSTING.md](docs/HOSTING.md)** (pilihan hosting, langkah, dan pengaman). Periksa pengaturannya dengan `php artisan ojekin:cek-hosting` (di hosting tanpa SSH seperti HelioHost: tombol "Cek kesiapan hosting" di halaman pemasangan).

### Pakai MySQL
Ubah `.env`:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ojekin
DB_USERNAME=root
DB_PASSWORD=
```
Lalu jalankan `php artisan migrate --seed`.

### Menjalankan tes
```bash
php artisan test
```

### 📱 Menjalankan aplikasi Android
```bash
php artisan serve                    # biarkan berjalan

cd mobile
flutter create . --org com.ojekin --project-name ojekin_mobile --platforms android   # sekali saja
flutter pub get
flutter run                          # emulator / HP Android
```
Alamat server di emulator: `http://10.0.2.2:8000` (bawaan). Untuk HP asli dan membuat APK, lihat **[mobile/README.md](mobile/README.md)**.

---

## 🔄 Alur Sistem

```mermaid
sequenceDiagram
    actor P as Penumpang
    participant S as Server Laravel
    actor D as Driver

    D->>S: Online + kirim lokasi GPS (tiap 5 dtk)
    P->>S: Pilih jemput & tujuan → minta estimasi
    S-->>P: Jarak, waktu & harga (rute jalan OSRM)
    P->>S: Pesan (status: searching)
    loop tiap 3 detik
        D->>S: Ambil pesanan terdekat
    end
    D->>S: Terima pesanan (status: accepted)
    loop tiap 3 detik
        P->>S: Cek status + posisi driver → hitung waktu tiba
    end
    D->>S: Penumpang dijemput (status: picked_up)
    D->>S: Selesai (status: completed)
```

### Status pesanan

```mermaid
stateDiagram-v2
    [*] --> searching: penumpang memesan
    searching --> accepted: driver menerima
    searching --> cancelled: penumpang batal / 15 menit tanpa driver
    accepted --> cancelled: penumpang batal / penumpang tidak datang
    accepted --> picked_up: driver menjemput
    picked_up --> completed: driver menyelesaikan
    completed --> [*]
    cancelled --> [*]
```

### 💰 Rumus harga

Jarak diambil dari **rute jalan OSRM** (disimpan di cache sehari). Kalau OSRM tidak bisa dihubungi, atau `OSRM_URL` dikosongkan di `.env`, jarak memakai perkiraan garis lurus:

```
jarak      = Haversine(jemput, tujuan) × 1,3     ← perkiraan jarak jalan
harga      = jarak × Rp 2.500
harga      = max(harga, Rp 10.000)               ← harga minimal
harga      = dibulatkan ke Rp 500 terdekat
```
Contoh: 5,5 km × 2.500 = Rp 13.750 → **Rp 14.000**

### 🛡️ Dua driver menerima bersamaan?

Penerimaan pesanan memakai satu perintah SQL bersyarat:

```sql
UPDATE rides SET driver_id = ?, status = 'accepted', accepted_at = NOW()
WHERE id = ? AND status = 'searching' AND driver_id IS NULL;
```

Database menjamin hanya **satu** driver yang berhasil (baris terubah = 1). Driver lain mendapat pesan *"pesanan sudah diambil driver lain"*.

---

## 🗄️ Struktur Database

```mermaid
erDiagram
    users ||--o{ rides : "memesan (passenger_id)"
    users ||--o{ rides : "mengantar (driver_id)"
    users ||--o{ api_tokens : "login aplikasi"
    rides ||--o{ ride_messages : "chat"
    users ||--o{ ride_messages : "mengirim"
    users ||--o{ wallet_transactions : "riwayat saldo"
    users ||--o{ topups : "isi saldo"
    rides ||--o{ wallet_transactions : "pembayaran"

    users {
        bigint id PK
        string name
        string email
        string password
        string role "passenger | driver | admin"
        string status "active | pending | suspended"
        string status_reason "alasan ditolak/diblokir"
        string phone
        string vehicle_plate "khusus driver"
        boolean is_online
        decimal lat
        decimal lng
        timestamp location_updated_at
        int cancel_fee_due "biaya batal yang belum dibayar"
        bigint balance "saldo OjekinPay (driver bisa minus)"
    }

    wallet_transactions {
        bigint id PK
        bigint user_id FK
        bigint ride_id FK "nullable"
        bigint topup_id FK "nullable"
        string type "topup | ride_payment | refund | ride_income | commission"
        bigint amount "+ masuk / - keluar"
        bigint balance_after
        string description
    }

    topups {
        bigint id PK
        bigint user_id FK
        string order_id UK
        int amount
        string method "midtrans | demo"
        string status "pending | paid | failed"
        string payment_type "qris, gopay, ..."
        timestamp paid_at
    }

    rides {
        bigint id PK
        bigint passenger_id FK
        bigint driver_id FK "nullable"
        decimal pickup_lat
        decimal pickup_lng
        string pickup_address
        decimal dest_lat
        decimal dest_lng
        string dest_address
        decimal distance_km
        int price "termasuk extra_fee"
        int extra_fee "biaya batal sebelumnya"
        tinyint rating "1-5, nullable"
        string review "nullable, maks. 500"
        string status
        string cancelled_by "passenger | driver | admin | system"
        string cancel_reason
        int cancel_fee
        string payment_method "cash | wallet"
        int commission
        int driver_earning
        timestamp paid_at
        timestamp accepted_at
        timestamp pickup_eta_at
        timestamp arrived_at
        timestamp picked_up_at
        timestamp completed_at
        timestamp rated_at
    }

    ride_messages {
        bigint id PK
        bigint ride_id FK
        bigint sender_id FK
        string body "maks. 1000"
        timestamp read_at
    }

    api_tokens {
        bigint id PK
        bigint user_id FK
        string name "nama perangkat"
        string token_hash "sha256, unik"
        timestamp last_used_at
    }
```

---

## 📁 Struktur Folder Penting

```
app/
├── Http/Controllers/
│   ├── AuthController.php        # daftar, login, logout (web)
│   ├── PassengerController.php   # estimasi, pesan, polling, batal, rating
│   ├── DriverController.php      # online, lokasi, pesanan terdekat, terima, status
│   ├── HistoryController.php     # riwayat + total
│   ├── ProfileController.php     # profil saya & profil publik
│   ├── RouteController.php       # garis rute jalan
│   ├── Admin/                    # dasbor, kelola pengguna & pesanan
│   └── Api/                      # login token, riwayat & profil untuk aplikasi
├── Http/Middleware/
│   ├── EnsureRole.php            # middleware "role"
│   └── EnsureAccountActive.php   # akun diblokir langsung dikeluarkan
├── Models/{User,Ride,ApiToken}.php
└── Services/
    ├── FareCalculator.php        # Haversine & tarif
    ├── RideDispatcher.php        # penugasan driver otomatis
    └── RouteService.php          # rute jalan OSRM + cache
routes/
├── web.php                       # halaman web
├── api.php                       # API /api/v1 untuk aplikasi
└── console.php                   # php artisan ojekin:cek-rute
public/
├── css/app.css
├── js/{common,passenger,driver,pwa}.js
├── manifest.webmanifest, sw.js   # PWA
└── icons/
resources/views/
├── layouts/app.blade.php
├── auth/ · passenger/ · driver/ · history/ · profile/ · admin/
mobile/                           # aplikasi Android (Flutter) → lihat mobile/README.md
tests/Feature/                    # Ojekin, Route, Profile, Api, Pwa, Simulation, Admin, Home, Chat, Cancellation, Payment
```

---

## 🗺️ Rencana Pengembangan

- [ ] **Laravel Reverb** (WebSocket) menggantikan polling, agar update lebih instan & hemat server
- [ ] **OjekinFood** — pesan makanan dari restoran terdekat
- [ ] **OjekinSend** — kirim paket/barang
- [x] **Pembayaran**: tunai & saldo OjekinPay, isi saldo lewat Midtrans, komisi driver
- [ ] Tarik saldo driver (pencairan ke rekening)
- [x] Rute jalan sebenarnya (OSRM) menggantikan jarak garis lurus
- [x] Rating & ulasan driver
- [x] Profil driver & penumpang
- [x] Waktu tiba langsung (ETA)
- [x] Lupa password lewat email (web, API & aplikasi Android)
- [x] PWA (web bisa di-*install* di HP)
- [x] Aplikasi Android (Flutter) + API token
- [x] Aturan pembatalan (alasan, biaya, driver tiba & penumpang tidak datang)
- [x] Penugasan driver otomatis (terdekat dulu, pindah tiap 15 detik)
- [x] Pembatalan otomatis pesanan yang terlalu lama mencari driver
- [ ] Batas jumlah pembatalan
- [ ] Notifikasi push
- [x] Panel admin tahap 1 (dasbor, verifikasi driver, kelola pengguna & pesanan)
- [ ] Panel admin tahap 2 (laporan, ekspor Excel/CSV, pengaturan tarif)
- [x] Mode simulasi (pindah ke dekat pesanan, jalan otomatis)

---

## 📄 Lisensi

MIT — bebas dipakai untuk belajar.

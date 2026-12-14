<div align="center">

# 🏍️ Ojekin

**Aplikasi pemesanan ojek online berbasis web, terinspirasi dari layanan ride-hailing seperti GoRide.**

Penumpang memilih titik jemput & tujuan di peta, melihat estimasi harga, memesan, lalu memantau posisi driver yang bergerak secara *real-time*. Driver menyalakan status online, menerima pesanan terdekat, dan mengantar penumpang sampai tujuan.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-default-003B57?logo=sqlite&logoColor=white)
![Leaflet](https://img.shields.io/badge/Leaflet-OpenStreetMap-199900?logo=leaflet&logoColor=white)
![Tests](https://img.shields.io/badge/tes-24%20lulus-0b8a4a)

</div>

> Proyek portofolio. Tidak berafiliasi dengan perusahaan ride-hailing mana pun.

---

## ✨ Fitur

### 🧍 Penumpang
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
- Daftar sebagai **driver** dengan plat nomor kendaraan
- Tombol **online / offline**
- Mengirim **lokasi GPS tiap 5 detik**
- Daftar **pesanan terdekat** (radius 10 km, diurutkan dari yang paling dekat)
- **Terima pesanan** — aman walau dua driver menekan bersamaan
- Ubah status: **jemput → selesai**
- **Mode simulasi**: klik peta untuk menggeser posisi (untuk tes di laptop tanpa GPS)
- **Riwayat** + total perjalanan & total pendapatan
- **Rating rata-rata** di dasbor & riwayat, plus bintang dan ulasan dari tiap penumpang

### 👤 Profil
- Halaman **Profil saya**: statistik, ulasan (driver), ubah nama / no. HP / plat, dan ganti password
- Ketuk kartu driver / penumpang saat perjalanan untuk melihat **profilnya** (rating, jumlah perjalanan, ulasan terbaru, jumlah pembatalan)
- Profil hanya bisa dilihat oleh orang yang **pernah satu perjalanan**; email & lokasi tidak ditampilkan

### 🔐 Keamanan
- Middleware `role` → penumpang tidak bisa membuka halaman driver, dan sebaliknya
- Harga **selalu dihitung ulang di server** (harga kiriman browser diabaikan)
- Perubahan status memakai *conditional update* sehingga tidak bisa lompat status
- Rating hanya untuk perjalanan **milik sendiri** yang **sudah selesai**, dan hanya **sekali** (`UPDATE … WHERE rating IS NULL`)
- Proteksi CSRF, password di-*hash*, *rate limit* login

---

## 🛠️ Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | Laravel 13 (PHP 8.3) |
| Tampilan | Blade + CSS biasa (mobile-first) |
| Database | SQLite (default), bisa diganti MySQL |
| Peta | Leaflet.js + OpenStreetMap |
| Real-time | Polling tiap 3 detik (rencana: Laravel Reverb) |
| Tes | PHPUnit (Feature test) |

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

> 💡 **Tips tes di satu laptop:** buka penumpang di jendela biasa dan driver di jendela **Incognito** (atau browser lain), supaya bisa login dua akun sekaligus. Di halaman driver, nyalakan **Online** dan **Mode simulasi**, lalu klik-klik peta untuk "menyetir" motor.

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

---

## 🔄 Alur Sistem

```mermaid
sequenceDiagram
    actor P as Penumpang
    participant S as Server Laravel
    actor D as Driver

    D->>S: Online + kirim lokasi GPS (tiap 5 dtk)
    P->>S: Pilih jemput & tujuan → minta estimasi
    S-->>P: Jarak & harga (Haversine × 1,3)
    P->>S: Pesan (status: searching)
    loop tiap 3 detik
        D->>S: Ambil pesanan terdekat
    end
    D->>S: Terima pesanan (status: accepted)
    loop tiap 3 detik
        P->>S: Cek status + posisi driver
    end
    D->>S: Penumpang dijemput (status: picked_up)
    D->>S: Selesai (status: completed)
```

### Status pesanan

```mermaid
stateDiagram-v2
    [*] --> searching: penumpang memesan
    searching --> accepted: driver menerima
    searching --> cancelled: penumpang batal
    accepted --> cancelled: penumpang batal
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

    users {
        bigint id PK
        string name
        string email
        string password
        string role "passenger | driver"
        string phone
        string vehicle_plate "khusus driver"
        boolean is_online
        decimal lat
        decimal lng
        timestamp location_updated_at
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
        int price
        tinyint rating "1-5, nullable"
        string review "nullable, maks. 500"
        string status
        timestamp accepted_at
        timestamp picked_up_at
        timestamp completed_at
        timestamp rated_at
    }
```

---

## 📁 Struktur Folder Penting

```
app/
├── Http/Controllers/
│   ├── AuthController.php        # daftar, login, logout
│   ├── PassengerController.php   # estimasi, pesan, polling, batal
│   ├── DriverController.php      # online, lokasi, pesanan terdekat, terima, status
│   └── HistoryController.php     # riwayat + total
├── Http/Middleware/EnsureRole.php  # middleware "role"
├── Models/{User,Ride}.php
└── Services/FareCalculator.php     # Haversine & tarif
public/
├── css/app.css
└── js/{common,passenger,driver}.js
resources/views/
├── layouts/app.blade.php
├── auth/{login,register}.blade.php
├── passenger/dashboard.blade.php
├── driver/dashboard.blade.php
└── history/index.blade.php
tests/Feature/OjekinTest.php
```

---

## 🗺️ Rencana Pengembangan

- [ ] **Laravel Reverb** (WebSocket) menggantikan polling, agar update lebih instan & hemat server
- [ ] **OjekinFood** — pesan makanan dari restoran terdekat
- [ ] **OjekinSend** — kirim paket/barang
- [ ] **Pembayaran** — dompet digital / payment gateway (mis. Midtrans), selain tunai
- [x] Rute jalan sebenarnya (OSRM) menggantikan jarak garis lurus
- [x] Rating & ulasan driver
- [ ] Notifikasi push & PWA (bisa di-*install* di HP)
- [ ] Panel admin (verifikasi driver, laporan)

---

## 📄 Lisensi

MIT — bebas dipakai untuk belajar.

# Ojekin Mobile (Flutter)

Aplikasi Android Ojekin untuk **penumpang dan driver** (satu aplikasi, tampilan menyesuaikan peran).
Memakai API Laravel di folder induk (`/api/v1`), jadi data sama dengan versi web:
pesan di aplikasi, terima di web (atau sebaliknya) juga bisa.

## Fitur
- Login / daftar (penumpang atau driver), token tersimpan di HP
- Lupa password: minta tautan lewat email, password baru dibuat di halaman web
- **Penumpang:** peta OSM, titik jemput dari GPS / ketuk peta / cari alamat, tukar titik,
  estimasi harga & waktu lewat jalan, pesan, pantau driver + **waktu tiba langsung**, batal, rating & ulasan
- **Driver:** online/offline, kirim GPS otomatis (atau **mode simulasi**: ketuk peta), pesanan terdekat,
  terima, "sudah dijemput", "selesaikan", rute + waktu tiba
- Riwayat + total, profil saya (ubah data, ganti password), lihat profil driver/penumpang, telepon langsung

## Struktur
```
lib/
  main.dart                  aplikasi & pemilih layar per peran
  config.dart                alamat server bawaan, interval polling
  theme.dart                 warna & gaya Ojekin
  api/api_client.dart        HTTP + token + pesan error
  models/models.dart         User, Ride, Quote, Profile, ...
  state/session.dart         status login (Provider)
  services/                  GPS, cari alamat (Nominatim), rute + ETA
  screens/auth/              login, daftar, lupa password, pengaturan server
  screens/passenger/         beranda penumpang, form rating
  screens/driver/            beranda driver
  screens/account/           riwayat, profil saya
  widgets/                   komponen bersama (peta, ETA, profil, ...)
```

## Menjalankan

### 1. Siapkan server Laravel (di folder induk)
```bash
php artisan migrate                       # membuat tabel api_tokens
php artisan serve --host=0.0.0.0 --port=8000
```
`--host=0.0.0.0` supaya HP bisa mengakses laptop. Cari IP laptop dengan `ipconfig`
(Windows, lihat **IPv4 Address**, mis. `192.168.1.10`). Jika Windows Firewall bertanya, pilih **Allow**.

### 2. Siapkan proyek Flutter (sekali saja)
```bash
cd mobile
flutter create . --org com.ojekin --project-name ojekin_mobile --platforms android
flutter pub get
dart run flutter_launcher_icons
```
`flutter create .` hanya menambahkan file Android yang belum ada; kode di `lib/`
dan `AndroidManifest.xml` (izin internet & lokasi) **tidak ditimpa**.

### 3. Jalankan
```bash
flutter devices        # pastikan HP / emulator terdeteksi
flutter run
```
Di layar login, ketuk ⚙️ lalu isi alamat server:

| Perangkat | Alamat server |
|---|---|
| Emulator Android | `http://10.0.2.2:8000` (bawaan) |
| HP asli, Wi-Fi sama dengan laptop | `http://192.168.x.x:8000` |
| Tunnel / hosting | `https://...` |

Atau langsung saat menjalankan: `flutter run --dart-define=API_URL=http://192.168.1.10:8000`

Akun demo: `penumpang@demo.test` / `driver@demo.test`, password `password`.

### Tes dengan satu HP
Penumpang di aplikasi HP, driver di browser laptop (`http://localhost:8000`, login driver,
nyalakan **Online** + **Mode simulasi**, klik peta dekat titik jemput). Atau sebaliknya.

## Membuat APK
```bash
flutter build apk --release
```
Hasil: `build/app/outputs/flutter-apk/app-release.apk` — bisa dikirim & diinstal di HP Android lain.
Alamat server & tombol akun demo ditentukan saat membuat APK:
`flutter build apk --release --dart-define=API_URL=https://alamat-kamu --dart-define=DEMO=true`
(tanpa `DEMO=true`, tombol akun demo tidak tampil di APK rilis).

APK rilis ini memakai kunci debug (cukup untuk tugas/demo, bukan untuk Play Store).

## Tes
```bash
flutter test      # tes model & perhitungan jarak
flutter analyze   # cek kode
```

## Masalah umum
| Gejala | Solusi |
|---|---|
| "Tidak bisa terhubung ke server" | HP & laptop di Wi-Fi sama? Server dijalankan dengan `--host=0.0.0.0`? Alamat di ⚙️ benar? Firewall mengizinkan port 8000? |
| Peta abu-abu | HP butuh internet untuk ubin peta OpenStreetMap |
| GPS tidak jalan | Izinkan lokasi untuk Ojekin, nyalakan GPS. Untuk tes driver tanpa bergerak, pakai **Mode simulasi** |
| Harga "perkiraan", bukan "lewat jalan" | Server belum bisa menghubungi OSRM, jalankan `php artisan ojekin:cek-rute` |

import 'package:flutter/foundation.dart';

/// Pengaturan aplikasi.
///
/// Alamat server Laravel bisa diubah dari layar login (ikon ⚙️) dan disimpan
/// di HP. Bawaan:
/// - `--dart-define=API_URL=https://...` saat build/run, atau
/// - `http://10.0.2.2:8000` (alamat laptop dilihat dari emulator Android).
class AppConfig {
  /// Tombol akun demo di layar login. APK rilis: hanya kalau dibuat dengan `--dart-define=DEMO=true`.
  static const bool showDemo = bool.fromEnvironment('DEMO', defaultValue: !kReleaseMode);

  static const String defaultServer = String.fromEnvironment(
    'API_URL',
    defaultValue: 'http://10.0.2.2:8000',
  );

  /// Interval polling (sama dengan web).
  static const Duration pollInterval = Duration(seconds: 3);

  /// Driver mengirim lokasi paling sering tiap 5 detik.
  static const Duration locationInterval = Duration(seconds: 5);

  /// Posisi dikirim ulang walau driver diam, supaya server tahu ia masih online.
  static const Duration locationHeartbeat = Duration(seconds: 60);

  /// Header wajib untuk server peta OpenStreetMap / Nominatim.
  static const String userAgent = 'OjekinMobile/1.0 (proyek kuliah)';
}

import 'package:geolocator/geolocator.dart';
import 'package:latlong2/latlong.dart';

/// GPS HP. Melempar pesan berbahasa Indonesia kalau izin ditolak / GPS mati.
class LocationService {
  /// Titik awal peta & driver kalau belum ada GPS: Monas, Jakarta.
  static const defaultCenter = LatLng(-6.1754, 106.8272);

  /// Lokasi bawaan emulator Android (kantor Google, California).
  static const _emulatorDefault = LatLng(37.4219983, -122.084);
  static const _emulatorRadiusMeters = 10000;

  /// Emulator tanpa lokasi buatan selalu melapor dari California: itu bukan GPS asli.
  static bool isEmulatorDefault(LatLng p) =>
      const Distance().as(LengthUnit.Meter, p, _emulatorDefault) < _emulatorRadiusMeters;

  /// Posisi awal driver: posisi terakhir yang tersimpan, atau Jakarta kalau belum ada.
  static LatLng startPosition(double? lat, double? lng) {
    if (lat == null || lng == null) return defaultCenter;
    final saved = LatLng(lat, lng);
    return isEmulatorDefault(saved) ? defaultCenter : saved;
  }

  static Future<void> _ensurePermission() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw 'GPS (lokasi) di HP sedang mati. Nyalakan dulu, ya.';
    }
    var perm = await Geolocator.checkPermission();
    if (perm == LocationPermission.denied) perm = await Geolocator.requestPermission();
    if (perm == LocationPermission.denied) throw 'Izin lokasi ditolak.';
    if (perm == LocationPermission.deniedForever) {
      throw 'Izin lokasi ditolak permanen. Buka Pengaturan > Aplikasi > Ojekin > Izin untuk mengaktifkannya.';
    }
  }

  static Future<LatLng> current() async {
    await _ensurePermission();
    final p = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 15)),
    );
    final here = LatLng(p.latitude, p.longitude);
    if (isEmulatorDefault(here)) throw 'GPS belum memberi lokasi yang benar.';
    return here;
  }

  /// Aliran posisi (untuk driver), hanya saat bergerak ≥ 10 m.
  static Future<Stream<LatLng>> stream() async {
    await _ensurePermission();
    return Geolocator.getPositionStream(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, distanceFilter: 10),
    ).map((p) => LatLng(p.latitude, p.longitude)).where((p) => !isEmulatorDefault(p));
  }
}

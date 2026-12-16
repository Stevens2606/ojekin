import 'package:geolocator/geolocator.dart';
import 'package:latlong2/latlong.dart';

/// GPS HP. Melempar pesan berbahasa Indonesia kalau izin ditolak / GPS mati.
class LocationService {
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
    return LatLng(p.latitude, p.longitude);
  }

  /// Aliran posisi (untuk driver), hanya saat bergerak ≥ 10 m.
  static Future<Stream<LatLng>> stream() async {
    await _ensurePermission();
    return Geolocator.getPositionStream(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, distanceFilter: 10),
    ).map((p) => LatLng(p.latitude, p.longitude));
  }
}

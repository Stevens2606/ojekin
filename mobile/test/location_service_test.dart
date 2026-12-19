import 'package:flutter_test/flutter_test.dart';
import 'package:latlong2/latlong.dart';
import 'package:ojekin_mobile/services/location_service.dart';

void main() {
  const california = LatLng(37.4219983, -122.084);

  test('lokasi bawaan emulator dikenali, Jakarta tidak', () {
    expect(LocationService.isEmulatorDefault(california), isTrue);
    expect(LocationService.isEmulatorDefault(const LatLng(-6.2, 106.82)), isFalse);
  });

  test('tanpa posisi tersimpan, driver mulai dari Jakarta', () {
    expect(LocationService.startPosition(null, null), LocationService.defaultCenter);
  });

  test('posisi California yang tersimpan dari emulator diganti Jakarta', () {
    expect(LocationService.startPosition(california.latitude, california.longitude), LocationService.defaultCenter);
  });

  test('posisi terakhir yang wajar tetap dipakai', () {
    expect(LocationService.startPosition(2.384, 99.148), const LatLng(2.384, 99.148));
  });
}

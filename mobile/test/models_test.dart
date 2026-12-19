import 'package:flutter_test/flutter_test.dart';
import 'package:latlong2/latlong.dart';
import 'package:ojekin_mobile/models/models.dart';
import 'package:ojekin_mobile/services/route_service.dart';

/// Contoh JSON persis seperti yang dikirim API Laravel (Ride::toClientArray).
final rideJson = {
  'id': 7,
  'status': 'accepted',
  'status_label': 'Driver menuju lokasi jemput',
  'pickup': {'lat': -6.1754, 'lng': 106.8272, 'address': 'Monas'},
  'dest': {'lat': -6.2088, 'lng': 106.8456, 'address': 'Bundaran HI'},
  'distance_km': 5.6,
  'price': 14000,
  'price_label': 'Rp 14.000',
  'passenger': {'id': 1, 'name': 'Budi Penumpang', 'phone': '0812'},
  'driver': {
    'id': 2,
    'name': 'Andi Driver',
    'phone': '0813',
    'vehicle_plate': 'B 1234 OJK',
    'lat': -6.18,
    'lng': 106.83,
    'rating': {'avg': 4.5, 'count': 2},
  },
  'rating': null,
  'review': null,
  'can_rate': false,
  'created_label': '16 Des 2026, 14:00',
};

void main() {
  test('izin simulasi mengikuti server; server lama dianggap mengizinkan', () {
    final json = {'id': 1, 'name': 'Andi', 'email': 'a@tes.id', 'role': 'driver'};
    expect(AppUser.fromJson({...json, 'simulation': false}).simulation, isFalse);
    expect(AppUser.fromJson({...json, 'simulation': true}).simulation, isTrue);
    expect(AppUser.fromJson(json).simulation, isTrue);
  });

  test('Ride.fromJson membaca data dari API', () {
    final r = Ride.fromJson(rideJson);
    expect(r.id, 7);
    expect(r.isActive, isTrue);
    expect(r.pickup.label, 'Monas');
    expect(r.driver!.position, const LatLng(-6.18, 106.83));
    expect(r.driver!.rating.label, '4,5');
    expect(r.passenger!.name, 'Budi Penumpang');
  });

  test('Quote membaca garis rute [lat, lng]', () {
    final q = Quote.fromJson({
      'distance_km': 8.2,
      'price': 20500,
      'price_label': 'Rp 20.500',
      'duration_min': 19,
      'route': [
        [-6.1754, 106.8272],
        [-6.2088, 106.8456],
      ],
      'source': 'road',
    });
    expect(q.byRoad, isTrue);
    expect(q.route!.first, const LatLng(-6.1754, 106.8272));
  });

  test('PublicProfile membaca rincian bintang', () {
    final p = PublicProfile.fromJson({
      'id': 2,
      'name': 'Andi',
      'initials': 'A',
      'role': 'driver',
      'completed_trips': 3,
      'rating': {'avg': 4.3, 'count': 3},
      'rating_breakdown': {'5': 1, '4': 2, '3': 0, '2': 0, '1': 0},
      'reviews': [
        {'rating': 5, 'review': 'Mantap', 'by': 'Budi', 'date': '16 Des 2026'}
      ],
    });
    expect(p.breakdown[4], 2);
    expect(p.reviews.single.by, 'Budi');
  });

  test('distKm Monas -> Bundaran HI sekitar 4,2 km', () {
    final d = distKm(const LatLng(-6.1754, 106.8272), const LatLng(-6.2088, 106.8456));
    expect(d, closeTo(4.2, 0.4));
  });
}

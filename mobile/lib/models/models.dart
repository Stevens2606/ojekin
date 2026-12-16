import 'package:latlong2/latlong.dart';

double? _d(dynamic v) => v == null ? null : (v as num).toDouble();
int _i(dynamic v) => v == null ? 0 : (v as num).toInt();

/// Rata-rata rating driver.
class RatingSummary {
  RatingSummary({this.avg, this.count = 0});
  final double? avg;
  final int count;

  factory RatingSummary.fromJson(Map<String, dynamic>? j) =>
      j == null ? RatingSummary() : RatingSummary(avg: _d(j['avg']), count: _i(j['count']));

  String get label => count == 0 || avg == null ? 'Baru' : avg!.toStringAsFixed(1).replaceAll('.', ',');
}

class AppUser {
  AppUser({
    required this.id,
    required this.name,
    required this.initials,
    required this.email,
    required this.role,
    this.phone,
    this.vehiclePlate,
    this.isOnline = false,
    this.lat,
    this.lng,
    this.rating,
  });

  final int id;
  final String name;
  final String initials;
  final String email;
  final String role;
  final String? phone;
  final String? vehiclePlate;
  final bool isOnline;
  final double? lat;
  final double? lng;
  final RatingSummary? rating;

  bool get isDriver => role == 'driver';
  String get firstName => name.split(' ').first;

  factory AppUser.fromJson(Map<String, dynamic> j) => AppUser(
        id: _i(j['id']),
        name: j['name'] ?? '',
        initials: j['initials'] ?? '?',
        email: j['email'] ?? '',
        role: j['role'] ?? 'passenger',
        phone: j['phone'],
        vehiclePlate: j['vehicle_plate'],
        isOnline: j['is_online'] == true,
        lat: _d(j['lat']),
        lng: _d(j['lng']),
        rating: j['rating'] is Map ? RatingSummary.fromJson(Map<String, dynamic>.from(j['rating'])) : null,
      );
}

/// Titik di peta + alamatnya.
class Place {
  Place(this.point, [this.address]);
  final LatLng point;
  final String? address;

  String get label => address ?? '${point.latitude.toStringAsFixed(5)}, ${point.longitude.toStringAsFixed(5)}';

  factory Place.fromJson(Map<String, dynamic> j) =>
      Place(LatLng(_d(j['lat'])!, _d(j['lng'])!), j['address']);
}

class RideDriver {
  RideDriver({required this.id, required this.name, this.phone, this.plate, this.position, required this.rating});
  final int id;
  final String name;
  final String? phone;
  final String? plate;
  final LatLng? position;
  final RatingSummary rating;

  factory RideDriver.fromJson(Map<String, dynamic> j) => RideDriver(
        id: _i(j['id']),
        name: j['name'] ?? '',
        phone: j['phone'],
        plate: j['vehicle_plate'],
        position: j['lat'] != null && j['lng'] != null ? LatLng(_d(j['lat'])!, _d(j['lng'])!) : null,
        rating: RatingSummary.fromJson(j['rating'] is Map ? Map<String, dynamic>.from(j['rating']) : null),
      );
}

class RidePassenger {
  RidePassenger({required this.id, required this.name, this.phone});
  final int id;
  final String name;
  final String? phone;

  factory RidePassenger.fromJson(Map<String, dynamic> j) =>
      RidePassenger(id: _i(j['id']), name: j['name'] ?? 'Penumpang', phone: j['phone']);
}

class Ride {
  Ride({
    required this.id,
    required this.status,
    required this.statusLabel,
    required this.pickup,
    required this.dest,
    required this.distanceKm,
    required this.price,
    required this.priceLabel,
    this.driver,
    this.passenger,
    this.rating,
    this.review,
    this.canRate = false,
    this.createdLabel,
    this.distanceToPickupKm,
  });

  final int id;
  final String status;
  final String statusLabel;
  final Place pickup;
  final Place dest;
  final double distanceKm;
  final int price;
  final String priceLabel;
  final RideDriver? driver;
  final RidePassenger? passenger;
  final int? rating;
  final String? review;
  final bool canRate;
  final String? createdLabel;
  final double? distanceToPickupKm;

  bool get isActive => status == 'searching' || status == 'accepted' || status == 'picked_up';
  bool get isFinished => status == 'completed' || status == 'cancelled';

  factory Ride.fromJson(Map<String, dynamic> j) => Ride(
        id: _i(j['id']),
        status: j['status'] ?? '',
        statusLabel: j['status_label'] ?? '',
        pickup: Place.fromJson(Map<String, dynamic>.from(j['pickup'])),
        dest: Place.fromJson(Map<String, dynamic>.from(j['dest'])),
        distanceKm: _d(j['distance_km']) ?? 0,
        price: _i(j['price']),
        priceLabel: j['price_label'] ?? '',
        driver: j['driver'] is Map ? RideDriver.fromJson(Map<String, dynamic>.from(j['driver'])) : null,
        passenger: j['passenger'] is Map ? RidePassenger.fromJson(Map<String, dynamic>.from(j['passenger'])) : null,
        rating: j['rating'] == null ? null : _i(j['rating']),
        review: j['review'],
        canRate: j['can_rate'] == true,
        createdLabel: j['created_label'],
        distanceToPickupKm: _d(j['distance_to_pickup_km']),
      );
}

/// Estimasi harga dari server.
class Quote {
  Quote({required this.distanceKm, required this.price, required this.priceLabel, required this.durationMin, this.route, required this.byRoad});
  final double distanceKm;
  final int price;
  final String priceLabel;
  final int durationMin;
  final List<LatLng>? route;
  final bool byRoad;

  factory Quote.fromJson(Map<String, dynamic> j) => Quote(
        distanceKm: _d(j['distance_km']) ?? 0,
        price: _i(j['price']),
        priceLabel: j['price_label'] ?? '',
        durationMin: _i(j['duration_min']),
        route: j['route'] is List ? parseCoords(j['route']) : null,
        byRoad: j['source'] == 'road',
      );
}

List<LatLng> parseCoords(List raw) =>
    raw.map((p) => LatLng((p[0] as num).toDouble(), (p[1] as num).toDouble())).toList();

/// Rute jalan dari /rute.
class RouteInfo {
  RouteInfo({required this.coords, required this.distanceKm, required this.durationMin});
  final List<LatLng> coords;
  final double distanceKm;
  final int durationMin;

  factory RouteInfo.fromJson(Map<String, dynamic> j) => RouteInfo(
        coords: parseCoords(j['coords']),
        distanceKm: _d(j['distance_km']) ?? 0,
        durationMin: _i(j['duration_min']),
      );
}

class Review {
  Review({required this.rating, this.review, required this.by, this.date});
  final int rating;
  final String? review;
  final String by;
  final String? date;

  factory Review.fromJson(Map<String, dynamic> j) =>
      Review(rating: _i(j['rating']), review: j['review'], by: j['by'] ?? '', date: j['date']);
}

/// Profil publik (yang bisa dilihat pengguna lain).
class PublicProfile {
  PublicProfile({
    required this.id,
    required this.name,
    required this.initials,
    required this.role,
    this.memberSince,
    this.completedTrips = 0,
    this.vehiclePlate,
    this.rating,
    this.breakdown = const {},
    this.reviews = const [],
    this.cancelledTrips = 0,
    this.ratingsGiven = 0,
  });

  final int id;
  final String name;
  final String initials;
  final String role;
  final String? memberSince;
  final int completedTrips;
  final String? vehiclePlate;
  final RatingSummary? rating;
  final Map<int, int> breakdown;
  final List<Review> reviews;
  final int cancelledTrips;
  final int ratingsGiven;

  bool get isDriver => role == 'driver';

  factory PublicProfile.fromJson(Map<String, dynamic> j) {
    final bd = <int, int>{};
    if (j['rating_breakdown'] is Map) {
      (j['rating_breakdown'] as Map).forEach((k, v) => bd[int.parse(k.toString())] = _i(v));
    }
    return PublicProfile(
      id: _i(j['id']),
      name: j['name'] ?? '',
      initials: j['initials'] ?? '?',
      role: j['role'] ?? 'passenger',
      memberSince: j['member_since'],
      completedTrips: _i(j['completed_trips']),
      vehiclePlate: j['vehicle_plate'],
      rating: j['rating'] is Map ? RatingSummary.fromJson(Map<String, dynamic>.from(j['rating'])) : null,
      breakdown: bd,
      reviews: j['reviews'] is List
          ? (j['reviews'] as List).map((r) => Review.fromJson(Map<String, dynamic>.from(r))).toList()
          : const [],
      cancelledTrips: _i(j['cancelled_trips']),
      ratingsGiven: _i(j['ratings_given']),
    );
  }
}

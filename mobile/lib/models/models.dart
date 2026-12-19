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
    this.status = 'active',
    this.statusLabel = 'Aktif',
    this.phone,
    this.vehiclePlate,
    this.isOnline = false,
    this.lat,
    this.lng,
    this.rating,
    this.simulation = true,
  });

  final int id;
  final String name;
  final String initials;
  final String email;
  final String role;
  final String status;
  final String statusLabel;
  final String? phone;
  final String? vehiclePlate;
  final bool isOnline;
  final double? lat;
  final double? lng;
  final RatingSummary? rating;

  /// Server mengizinkan akun ini memakai mode simulasi.
  final bool simulation;

  bool get isDriver => role == 'driver';
  bool get isActive => status == 'active';
  bool get isPending => status == 'pending';
  String get firstName => name.split(' ').first;

  factory AppUser.fromJson(Map<String, dynamic> j) => AppUser(
        id: _i(j['id']),
        name: j['name'] ?? '',
        initials: j['initials'] ?? '?',
        email: j['email'] ?? '',
        role: j['role'] ?? 'passenger',
        status: j['status'] ?? 'active',
        statusLabel: j['status_label'] ?? 'Aktif',
        phone: j['phone'],
        vehiclePlate: j['vehicle_plate'],
        isOnline: j['is_online'] == true,
        lat: _d(j['lat']),
        lng: _d(j['lng']),
        simulation: j['simulation'] != false,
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
    this.cancelledBy,
    this.cancelReason,
    this.cancelFee = 0,
    this.extraFee = 0,
    this.arrived = false,
    this.waitSecondsLeft,
    this.cancelPolicy,
    this.paymentMethod = 'cash',
    this.driverEarning = 0,
    this.driverEarningLabel = '',
    this.offerEndsAt,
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
  final String? cancelledBy;
  final String? cancelReason;
  final int cancelFee;
  final int extraFee;
  final bool arrived;
  final int? waitSecondsLeft;
  final CancelPolicy? cancelPolicy;
  final String paymentMethod;
  final int driverEarning;
  final String driverEarningLabel;

  /// Batas waktu tawaran khusus untuk driver ini; null kalau pesanan terbuka untuk semua.
  final DateTime? offerEndsAt;

  bool get paidByWallet => paymentMethod == 'wallet';

  bool get canCancel => status == 'searching' || status == 'accepted';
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
        cancelledBy: j['cancelled_by'],
        cancelReason: j['cancel_reason'],
        cancelFee: _i(j['cancel_fee']),
        extraFee: _i(j['extra_fee']),
        arrived: j['arrived'] == true,
        waitSecondsLeft: j['wait_seconds_left'] == null ? null : _i(j['wait_seconds_left']),
        cancelPolicy: j['cancel_policy'] is Map ? CancelPolicy.fromJson(Map<String, dynamic>.from(j['cancel_policy'])) : null,
        paymentMethod: j['payment_method'] ?? 'cash',
        driverEarning: _i(j['driver_earning']),
        driverEarningLabel: j['driver_earning_label'] ?? '',
        offerEndsAt: j['offer_seconds_left'] == null ? null : DateTime.now().add(Duration(seconds: _i(j['offer_seconds_left']))),
      );
}

/// Aturan pembatalan saat ini (gratis / berbayar) dari server.
class CancelPolicy {
  CancelPolicy({required this.allowed, required this.free, required this.fee, required this.reason, this.freeUntil});
  final bool allowed;
  final bool free;
  final int fee;
  final String reason;
  final DateTime? freeUntil;

  factory CancelPolicy.fromJson(Map<String, dynamic> j) => CancelPolicy(
        allowed: j['allowed'] == true,
        free: j['free'] == true,
        fee: _i(j['fee']),
        reason: j['reason'] ?? '',
        freeUntil: j['free_until'] == null ? null : DateTime.tryParse(j['free_until'].toString())?.toLocal(),
      );
}

/// Alasan pembatalan penumpang (sama dengan CancellationPolicy::PASSENGER_REASONS di server).
const cancelReasons = <String, String>{
  'driver_late': 'Driver terlalu lama',
  'wrong_pickup': 'Salah titik jemput',
  'change_plan': 'Berubah rencana',
  'driver_asked': 'Driver minta dibatalkan',
  'other': 'Lainnya',
};

/// Estimasi harga dari server.
class Quote {
  Quote({required this.distanceKm, required this.price, required this.priceLabel, required this.durationMin, this.route, required this.byRoad, this.pendingFee = 0, this.balance = 0, this.balanceLabel = 'Rp 0', this.walletEnough = false});
  final double distanceKm;
  final int price;
  final String priceLabel;
  final int durationMin;
  final List<LatLng>? route;
  final bool byRoad;
  final int pendingFee;
  final int balance;
  final String balanceLabel;
  final bool walletEnough;

  factory Quote.fromJson(Map<String, dynamic> j) => Quote(
        distanceKm: _d(j['distance_km']) ?? 0,
        price: _i(j['price']),
        priceLabel: j['price_label'] ?? '',
        durationMin: _i(j['duration_min']),
        route: j['route'] is List ? parseCoords(j['route']) : null,
        byRoad: j['source'] == 'road',
        pendingFee: _i(j['pending_fee']),
        balance: _i(j['balance']),
        balanceLabel: j['balance_label'] ?? 'Rp 0',
        walletEnough: j['wallet_enough'] == true,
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


/// Satu baris riwayat saldo OjekinPay.
class WalletTx {
  WalletTx({required this.type, required this.typeLabel, required this.amount, required this.amountLabel, required this.balanceAfter, required this.description, required this.createdLabel});
  final String type;
  final String typeLabel;
  final int amount;
  final String amountLabel;
  final int balanceAfter;
  final String description;
  final String createdLabel;

  factory WalletTx.fromJson(Map<String, dynamic> j) => WalletTx(
        type: j['type'] ?? '',
        typeLabel: j['type_label'] ?? '',
        amount: _i(j['amount']),
        amountLabel: j['amount_label'] ?? '',
        balanceAfter: _i(j['balance_after']),
        description: j['description'] ?? '',
        createdLabel: j['created_label'] ?? '',
      );
}

/// Permintaan isi saldo (Midtrans / demo).
class TopupInfo {
  TopupInfo({required this.id, required this.amountLabel, required this.status, required this.statusLabel, this.redirectUrl, this.createdLabel = ''});
  final int id;
  final String amountLabel;
  final String status;
  final String statusLabel;
  final String? redirectUrl;
  final String createdLabel;

  bool get isPaid => status == 'paid';
  bool get isPending => status == 'pending';

  factory TopupInfo.fromJson(Map<String, dynamic> j) => TopupInfo(
        id: _i(j['id']),
        amountLabel: j['amount_label'] ?? '',
        status: j['status'] ?? 'pending',
        statusLabel: j['status_label'] ?? '',
        redirectUrl: j['redirect_url'],
        createdLabel: j['created_label'] ?? '',
      );
}

/// Ringkasan saldo dari GET /saldo.
class WalletSummary {
  WalletSummary({
    required this.balance,
    required this.balanceLabel,
    required this.transactions,
    required this.pending,
    required this.midtrans,
    required this.midtransProduction,
    required this.demo,
    required this.topupMin,
    required this.topupMax,
    required this.quickAmounts,
    this.driver,
  });
  final int balance;
  final String balanceLabel;
  final List<WalletTx> transactions;
  final List<TopupInfo> pending;
  final bool midtrans;
  final bool midtransProduction;
  final bool demo;
  final int topupMin;
  final int topupMax;
  final List<int> quickAmounts;
  final Map<String, dynamic>? driver;

  factory WalletSummary.fromJson(Map<String, dynamic> j) => WalletSummary(
        balance: _i(j['balance']),
        balanceLabel: j['balance_label'] ?? 'Rp 0',
        transactions: (j['transactions'] as List? ?? []).map((e) => WalletTx.fromJson(Map<String, dynamic>.from(e))).toList(),
        pending: (j['pending_topups'] as List? ?? []).map((e) => TopupInfo.fromJson(Map<String, dynamic>.from(e))).toList(),
        midtrans: j['midtrans'] == true,
        midtransProduction: j['midtrans_production'] == true,
        demo: j['demo'] == true,
        topupMin: j['topup_min'] == null ? 10000 : _i(j['topup_min']),
        topupMax: j['topup_max'] == null ? 1000000 : _i(j['topup_max']),
        quickAmounts: (j['quick_amounts'] as List? ?? [20000, 50000, 100000, 200000]).map((e) => _i(e)).toList(),
        driver: j['driver'] is Map ? Map<String, dynamic>.from(j['driver']) : null,
      );
}

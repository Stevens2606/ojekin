import 'dart:math' as math;

import 'package:latlong2/latlong.dart';

import '../api/api_client.dart';
import '../models/models.dart';

/// Rute jalan dari server (/rute) + cache di memori.
class RouteService {
  RouteService(this.api);
  final ApiClient api;
  final Map<String, RouteInfo?> _cache = {};

  static String _key(LatLng a, LatLng b) =>
      [a.latitude, a.longitude, b.latitude, b.longitude].map((v) => v.toStringAsFixed(5)).join(',');

  Future<RouteInfo?> route(LatLng a, LatLng b) async {
    final k = _key(a, b);
    if (_cache.containsKey(k)) return _cache[k];
    try {
      final res = await api.get('/rute', query: {
        'from_lat': a.latitude,
        'from_lng': a.longitude,
        'to_lat': b.latitude,
        'to_lng': b.longitude,
      });
      final r = res['route'] is Map ? RouteInfo.fromJson(Map<String, dynamic>.from(res['route'])) : null;
      _cache[k] = r;
      return r;
    } catch (_) {
      return null;
    }
  }
}

const _distance = Distance();
double distKm(LatLng a, LatLng b) => _distance.as(LengthUnit.Meter, a, b) / 1000;

/// Waktu tiba yang sedang berjalan.
class Eta {
  Eta({required this.km, required this.minutes, required this.arrived, required this.estimate});
  final double km;
  final int minutes;
  final bool arrived;
  final bool estimate;

  DateTime get arriveAt => DateTime.now().add(Duration(minutes: minutes));
}

/// Sisa perjalanan dari posisi motor ke target (jemput / tujuan).
///
/// Rute diambil ulang hanya bila target berubah, motor keluar jalur (>200 m),
/// atau sudah lewat 60 detik. Di antara itu, sisa jarak dihitung dari titik
/// rute terdekat dengan motor — sama seperti versi web.
class LiveLeg {
  LiveLeg(this.routes);
  final RouteService routes;

  List<LatLng> _coords = [];
  double _kmPerMin = 25 / 60;
  bool _estimate = true;
  String? _targetKey;
  DateTime _fetchedAt = DateTime.fromMillisecondsSinceEpoch(0);
  Future<void>? _fetching;

  /// Sisa garis rute yang perlu digambar (motor -> target).
  List<LatLng> remaining = [];

  void clear() {
    _coords = [];
    remaining = [];
    _targetKey = null;
  }

  Future<void> _refetch(LatLng from, LatLng to) async {
    final r = await routes.route(from, to);
    if (r != null && r.coords.length > 1) {
      _coords = r.coords;
      _kmPerMin = math.max(0.15, r.distanceKm / math.max(1, r.durationMin));
      _estimate = false;
    } else {
      _coords = [from, to];
      _kmPerMin = 25 / 60;
      _estimate = true;
    }
    _fetchedAt = DateTime.now();
  }

  ({double km, double offRoute, List<LatLng> rest}) _remainingFrom(LatLng from) {
    var best = 0;
    var bestD = double.infinity;
    for (var i = 0; i < _coords.length; i++) {
      final d = distKm(from, _coords[i]);
      if (d < bestD) {
        bestD = d;
        best = i;
      }
    }
    if (best < _coords.length - 1 && distKm(from, _coords[best + 1]) < distKm(_coords[best], _coords[best + 1])) {
      best++;
    }
    var km = distKm(from, _coords[best]);
    for (var i = best; i < _coords.length - 1; i++) {
      km += distKm(_coords[i], _coords[i + 1]);
    }
    if (_estimate) km *= 1.3;
    return (km: km, offRoute: bestD, rest: _coords.sublist(best));
  }

  Future<Eta?> update(LatLng from, LatLng to) async {
    final tk = '${to.latitude.toStringAsFixed(5)},${to.longitude.toStringAsFixed(5)}';
    var need = _coords.isEmpty || tk != _targetKey || DateTime.now().difference(_fetchedAt).inSeconds > 60;
    if (!need && _remainingFrom(from).offRoute > 0.2) need = true;

    if (need) {
      if (_fetching == null) {
        _targetKey = tk;
        _fetching = _refetch(from, to).whenComplete(() => _fetching = null);
      }
      await _fetching;
    }
    if (_coords.isEmpty) return null;

    final r = _remainingFrom(from);
    remaining = [from, ...r.rest];
    final arrived = distKm(from, to) < 0.06;
    return Eta(
      km: arrived ? 0 : r.km,
      minutes: arrived ? 0 : math.max(1, (r.km / _kmPerMin).round()),
      arrived: arrived,
      estimate: _estimate,
    );
  }
}

import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:latlong2/latlong.dart';

import '../config.dart';
import '../models/models.dart';

/// Cari alamat & nama tempat dari koordinat (OpenStreetMap Nominatim).
/// Kebijakan Nominatim: maks. 1 permintaan/detik dan wajib User-Agent.
class GeocodeService {
  static const _base = 'https://nominatim.openstreetmap.org';
  static final _headers = {'User-Agent': AppConfig.userAgent, 'Accept-Language': 'id'};

  static Future<String?> reverse(LatLng p) async {
    try {
      final uri = Uri.parse('$_base/reverse').replace(queryParameters: {
        'format': 'jsonv2',
        'lat': '${p.latitude}',
        'lon': '${p.longitude}',
        'zoom': '18',
        'addressdetails': '0',
      });
      final res = await http.get(uri, headers: _headers).timeout(const Duration(seconds: 8));
      if (res.statusCode != 200) return null;
      final name = (jsonDecode(res.body) as Map)['display_name'] as String?;
      return name == null ? null : _short(name);
    } catch (_) {
      return null;
    }
  }

  /// Saran alamat saat mengetik (dibatasi di sekitar posisi peta bila ada).
  static Future<List<Place>> search(String q, {LatLng? near}) async {
    if (q.trim().length < 3) return [];
    try {
      final params = {
        'format': 'jsonv2',
        'q': q.trim(),
        'limit': '6',
        'countrycodes': 'id',
        'addressdetails': '0',
      };
      if (near != null) {
        // Prioritaskan sekitar ±50 km dari posisi sekarang (tidak membatasi)
        params['viewbox'] =
            '${near.longitude - .5},${near.latitude + .5},${near.longitude + .5},${near.latitude - .5}';
      }
      final res = await http
          .get(Uri.parse('$_base/search').replace(queryParameters: params), headers: _headers)
          .timeout(const Duration(seconds: 8));
      if (res.statusCode != 200) return [];
      return (jsonDecode(res.body) as List)
          .map((e) => Place(
                LatLng(double.parse(e['lat']), double.parse(e['lon'])),
                _short(e['display_name'] as String),
              ))
          .toList();
    } catch (_) {
      return [];
    }
  }

  /// "Monas, Jalan ..., Gambir, Jakarta Pusat, DKI Jakarta, 10110, Indonesia" -> 4 bagian pertama.
  static String _short(String full) {
    final parts = full.split(',').map((s) => s.trim()).where((s) => s.isNotEmpty && s != 'Indonesia').toList();
    return parts.take(4).join(', ');
  }
}

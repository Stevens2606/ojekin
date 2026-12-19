import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

/// Kesalahan dari server (pesan sudah dalam Bahasa Indonesia).
class ApiException implements Exception {
  ApiException(this.message, {this.status, this.errors = const {}});

  final String message;
  final int? status;

  /// Error per kolom form (validasi Laravel 422), mis. {'email': 'Email atau password salah.'}
  final Map<String, String> errors;

  bool get unauthorized => status == 401;

  String? field(String name) => errors[name];

  @override
  String toString() => message;
}

/// Klien HTTP untuk API Laravel Ojekin (/api/v1).
class ApiClient {
  ApiClient({required String baseUrl, this.token, this.onUnauthorized, http.Client? httpClient})
      : baseUrl = _normalize(baseUrl),
        _http = httpClient ?? http.Client();

  String baseUrl;
  String? token;

  /// Dipanggil saat token ditolak server (mis. sudah logout di perangkat lain).
  void Function()? onUnauthorized;

  final http.Client _http;

  static String _normalize(String url) {
    var u = url.trim();
    if (u.endsWith('/')) u = u.substring(0, u.length - 1);
    if (!u.startsWith('http://') && !u.startsWith('https://')) u = 'http://$u';
    return u;
  }

  set server(String url) => baseUrl = _normalize(url);

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final q = query?.map((k, v) => MapEntry(k, v.toString()));
    return Uri.parse('$baseUrl/api/v1$path').replace(queryParameters: q);
  }

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) =>
      _send(() => _http.get(_uri(path, query), headers: _headers));

  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) =>
      _send(() => _http.post(_uri(path), headers: _headers, body: jsonEncode(body ?? {})));

  Future<Map<String, dynamic>> put(String path, [Map<String, dynamic>? body]) =>
      _send(() => _http.put(_uri(path), headers: _headers, body: jsonEncode(body ?? {})));

  Future<Map<String, dynamic>> _send(Future<http.Response> Function() request) async {
    http.Response res;
    try {
      res = await request().timeout(const Duration(seconds: 15));
    } on TimeoutException {
      throw ApiException('Server tidak menjawab. Cek koneksi atau alamat server.');
    } on SocketException {
      throw ApiException('Tidak bisa terhubung ke server ($baseUrl). Pastikan laptop & HP di jaringan yang sama dan server menyala.');
    } on HandshakeException {
      throw ApiException('Sertifikat HTTPS server bermasalah.');
    } on http.ClientException catch (e) {
      // package:http membungkus error jaringan (connection refused, dll.) di sini
      throw ApiException('Tidak bisa terhubung ke server ($baseUrl). Pastikan laptop & HP di jaringan yang sama dan server menyala.\n(${e.message})');
    }

    Map<String, dynamic> data = {};
    if (res.body.isNotEmpty) {
      try {
        final decoded = jsonDecode(res.body);
        if (decoded is Map<String, dynamic>) data = decoded;
      } on FormatException {
        // Bukan JSON (mis. halaman error HTML)
        if (res.statusCode >= 400) {
          throw ApiException('Server error (${res.statusCode}). Cek log Laravel.', status: res.statusCode);
        }
      }
    }

    if (res.statusCode >= 200 && res.statusCode < 300) return data;

    if (res.statusCode == 401) {
      onUnauthorized?.call();
      throw ApiException('Sesi berakhir, silakan masuk lagi.', status: 401);
    }

    if (res.statusCode == 429) {
      throw ApiException('Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.', status: 429);
    }

    final errors = <String, String>{};
    final raw = data['errors'];
    if (raw is Map) {
      raw.forEach((k, v) {
        if (v is List && v.isNotEmpty) errors[k.toString()] = v.first.toString();
      });
    }
    final message = errors.values.isNotEmpty
        ? errors.values.first
        : (data['message']?.toString() ?? 'Terjadi kesalahan (${res.statusCode}).');
    throw ApiException(message, status: res.statusCode, errors: errors);
  }
}

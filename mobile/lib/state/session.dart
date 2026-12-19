import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';
import '../config.dart';
import '../models/models.dart';

/// Status login + alamat server, disimpan di HP.
class Session extends ChangeNotifier {
  Session({http.Client? httpClient}) : _httpClient = httpClient;

  static const _kToken = 'token';
  static const _kServer = 'server';

  final http.Client? _httpClient;
  late final ApiClient api;
  AppUser? user;
  bool ready = false;

  /// Pesan error kalau token tersimpan tapi server belum bisa dihubungi.
  String? connectionError;

  /// Pemberitahuan untuk layar login, mis. sesi berakhir.
  String? loginNotice;

  bool get loggedIn => user != null && api.token != null;

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    api = ApiClient(
      baseUrl: prefs.getString(_kServer) ?? AppConfig.defaultServer,
      token: prefs.getString(_kToken),
      onUnauthorized: _forceLogout,
      httpClient: _httpClient,
    );
    await _restore();
    ready = true;
    notifyListeners();
  }

  /// Masuk lagi dengan token yang tersimpan. Token hanya dihapus kalau server menolaknya;
  /// kalau server tidak terjangkau, token tetap disimpan dan bisa dicoba lagi.
  Future<void> _restore() async {
    connectionError = null;
    if (api.token == null) return;
    try {
      final raw = (await api.get('/me'))['user'];
      if (raw is! Map) throw ApiException('Alamat ini bukan server Ojekin. Cek alamat server.');
      user = AppUser.fromJson(Map<String, dynamic>.from(raw));
    } on ApiException catch (e) {
      if (e.unauthorized) {
        await _clearToken();
      } else {
        connectionError = e.message;
      }
    } catch (e) {
      debugPrint('Jawaban /me tidak terbaca: $e');
      connectionError = 'Jawaban server tidak dikenali. Cek alamat server atau perbarui aplikasi.';
    }
  }

  /// Coba sambungkan lagi dari layar "tidak terhubung".
  Future<void> retry() async {
    await _restore();
    notifyListeners();
  }

  String get server => api.baseUrl;

  Future<void> setServer(String url) async {
    api.server = url;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kServer, api.baseUrl);
    notifyListeners();
  }

  Future<void> login(String email, String password) async {
    final res = await api.post('/login', {
      'email': email.trim(),
      'password': password,
      'device_name': 'Aplikasi Ojekin (${defaultTargetPlatform.name})',
    });
    await _saveLogin(res);
  }

  Future<void> register(Map<String, dynamic> data) async {
    final res = await api.post('/daftar', {
      ...data,
      'device_name': 'Aplikasi Ojekin (${defaultTargetPlatform.name})',
    });
    await _saveLogin(res);
  }

  /// Minta tautan ganti password ke email; mengembalikan pesan dari server.
  Future<String> requestPasswordReset(String email) async {
    final res = await api.post('/lupa-password', {'email': email.trim()});
    return res['message']?.toString() ?? 'Permintaan terkirim. Cek emailmu.';
  }

  Future<void> refreshMe() async {
    final res = await api.get('/me');
    user = AppUser.fromJson(Map<String, dynamic>.from(res['user']));
    notifyListeners();
  }

  void updateUser(AppUser u) {
    user = u;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await api.post('/logout');
    } catch (_) {
      // Tetap keluar walau server tidak terjangkau
    }
    await _clearToken();
    user = null;
    connectionError = null;
    notifyListeners();
  }

  Future<void> _saveLogin(Map<String, dynamic> res) async {
    api.token = res['token'] as String;
    loginNotice = null;
    user = AppUser.fromJson(Map<String, dynamic>.from(res['user']));
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kToken, api.token!);
    notifyListeners();
  }

  Future<void> _clearToken() async {
    api.token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_kToken);
  }

  void _forceLogout() {
    if (user == null) return;
    _clearToken();
    user = null;
    loginNotice = 'Sesi berakhir, silakan masuk lagi.';
    notifyListeners();
  }
}

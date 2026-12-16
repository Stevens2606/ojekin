import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';
import '../config.dart';
import '../models/models.dart';

/// Status login + alamat server, disimpan di HP.
class Session extends ChangeNotifier {
  static const _kToken = 'token';
  static const _kServer = 'server';

  late final ApiClient api;
  AppUser? user;
  bool ready = false;

  bool get loggedIn => user != null && api.token != null;

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    api = ApiClient(
      baseUrl: prefs.getString(_kServer) ?? AppConfig.defaultServer,
      token: prefs.getString(_kToken),
      onUnauthorized: _forceLogout,
    );
    if (api.token != null) {
      try {
        final res = await api.get('/me');
        user = AppUser.fromJson(Map<String, dynamic>.from(res['user']));
      } on ApiException catch (e) {
        // Token ditolak -> keluar. Kalau hanya gagal koneksi, tetap simpan token & coba lagi nanti.
        if (e.unauthorized) await _clearToken();
      }
    }
    ready = true;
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
    notifyListeners();
  }

  Future<void> _saveLogin(Map<String, dynamic> res) async {
    api.token = res['token'] as String;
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
    notifyListeners();
  }
}

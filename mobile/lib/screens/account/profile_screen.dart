import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../models/models.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/profile_sheet.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  late final Session session = context.read<Session>();
  PublicProfile? profile;
  String? error;

  late final _name = TextEditingController(text: session.user!.name);
  late final _phone = TextEditingController(text: session.user!.phone ?? '');
  late final _plate = TextEditingController(text: session.user!.vehiclePlate ?? '');
  Map<String, String> _errors = {};
  bool _saving = false;

  final _current = TextEditingController();
  final _newPw = TextEditingController();
  final _confirm = TextEditingController();
  Map<String, String> _pwErrors = {};
  bool _savingPw = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final c in [_name, _phone, _plate, _current, _newPw, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final res = await session.api.get('/profil');
      if (!mounted) return;
      setState(() => profile = PublicProfile.fromJson(Map<String, dynamic>.from(res['profile'])));
      session.updateUser(AppUser.fromJson(Map<String, dynamic>.from(res['user'])));
    } catch (e) {
      if (mounted) setState(() => error = errorText(e));
    }
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _errors = {};
    });
    try {
      final res = await session.api.put('/profil', {
        'name': _name.text,
        'phone': _phone.text,
        if (session.user!.isDriver) 'vehicle_plate': _plate.text,
      });
      session.updateUser(AppUser.fromJson(Map<String, dynamic>.from(res['user'])));
      if (mounted) toast(context, 'Profil berhasil disimpan.');
      _load();
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _errors = e.errors);
        if (e.errors.isEmpty) toast(context, e.message, error: true);
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _savePassword() async {
    setState(() {
      _savingPw = true;
      _pwErrors = {};
    });
    try {
      await session.api.put('/profil/password', {
        'current_password': _current.text,
        'password': _newPw.text,
        'password_confirmation': _confirm.text,
      });
      _current.clear();
      _newPw.clear();
      _confirm.clear();
      if (mounted) toast(context, 'Password berhasil diganti. Perangkat lain sudah dikeluarkan.');
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _pwErrors = e.errors);
        if (e.errors.isEmpty) toast(context, e.message, error: true);
      }
    } finally {
      if (mounted) setState(() => _savingPw = false);
    }
  }

  Future<void> _logout() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Keluar dari Ojekin?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Keluar')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    Navigator.of(context).popUntil((r) => r.isFirst);
    await session.logout();
  }

  Widget _section(String title, List<Widget> children) => Container(
        margin: const EdgeInsets.only(top: 14),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          const SizedBox(height: 12),
          ...children,
        ]),
      );

  Widget _input(TextEditingController c, String label, String? err,
          {bool obscure = false, TextInputType? type, TextCapitalization caps = TextCapitalization.none}) =>
      Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: TextField(
          controller: c,
          obscureText: obscure,
          keyboardType: type,
          textCapitalization: caps,
          decoration: InputDecoration(labelText: label, errorText: err, errorMaxLines: 2),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user;
    if (user == null) return const SizedBox.shrink();
    final p = profile;

    return Scaffold(
      appBar: AppBar(title: const Text('Profil saya')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        if (p != null) ...[
          ProfileHeader(profile: p, subtitle: '${user.email}\nBergabung sejak ${p.memberSince ?? '-'}'),
          const SizedBox(height: 12),
          ProfileStats(profile: p),
          if (p.isDriver && (p.rating?.count ?? 0) > 0) _section('Ulasan penumpang', [ReviewSection(profile: p)]),
        ] else if (error != null)
          Text(error!, style: const TextStyle(color: OjColors.red))
        else
          const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator())),
        _section('Ubah data diri', [
          _input(_name, 'Nama lengkap', _errors['name'], caps: TextCapitalization.words),
          _input(_phone, 'No. HP', _errors['phone'], type: TextInputType.phone),
          if (user.isDriver) _input(_plate, 'Plat nomor', _errors['vehicle_plate'], caps: TextCapitalization.characters),
          FilledButton(
            onPressed: _saving ? null : _save,
            child: _saving
                ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                : const Text('Simpan perubahan'),
          ),
        ]),
        _section('Ganti password', [
          _input(_current, 'Password lama', _pwErrors['current_password'], obscure: true),
          _input(_newPw, 'Password baru (min. 8 karakter)', _pwErrors['password'], obscure: true),
          _input(_confirm, 'Ulangi password baru', null, obscure: true),
          OutlinedButton(
            onPressed: _savingPw ? null : _savePassword,
            child: _savingPw ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.5)) : const Text('Ganti password'),
          ),
        ]),
        const SizedBox(height: 20),
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(foregroundColor: OjColors.red, side: const BorderSide(color: OjColors.red)),
          onPressed: _logout,
          icon: const Icon(Icons.logout),
          label: const Text('Keluar'),
        ),
        const SizedBox(height: 12),
        Text('Server: ${session.server}', textAlign: TextAlign.center, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
      ]),
    );
  }
}

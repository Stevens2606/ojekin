import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../state/session.dart';
import '../../theme.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _plate = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  String _role = 'passenger';
  bool _busy = false;
  Map<String, String> _errors = {};
  String? _message;

  @override
  void dispose() {
    for (final c in [_name, _email, _phone, _plate, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _errors = {};
      _message = null;
    });
    try {
      await context.read<Session>().register({
        'name': _name.text,
        'email': _email.text.trim(),
        'phone': _phone.text,
        'role': _role,
        if (_role == 'driver') 'vehicle_plate': _plate.text,
        'password': _password.text,
        'password_confirmation': _confirm.text,
      });
      if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _errors = e.errors;
          _message = e.errors.isEmpty ? e.message : null;
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _field(String key, TextEditingController c, String label, IconData icon,
          {TextInputType? type, bool obscure = false, TextCapitalization caps = TextCapitalization.none}) =>
      Padding(
        padding: const EdgeInsets.only(bottom: 14),
        child: TextField(
          controller: c,
          keyboardType: type,
          obscureText: obscure,
          textCapitalization: caps,
          decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon), errorText: _errors[key], errorMaxLines: 2),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Daftar akun')),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        const Text('Daftar sebagai', style: TextStyle(fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        SegmentedButton<String>(
          segments: const [
            ButtonSegment(value: 'passenger', label: Text('Penumpang'), icon: Text('🧍')),
            ButtonSegment(value: 'driver', label: Text('Driver'), icon: Text('🏍️')),
          ],
          selected: {_role},
          onSelectionChanged: (s) => setState(() => _role = s.first),
        ),
        const SizedBox(height: 18),
        if (_message != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Text(_message!, style: const TextStyle(color: OjColors.red)),
          ),
        _field('name', _name, 'Nama lengkap', Icons.person_outline, caps: TextCapitalization.words),
        _field('email', _email, 'Email', Icons.mail_outline, type: TextInputType.emailAddress),
        _field('phone', _phone, 'No. HP', Icons.phone_outlined, type: TextInputType.phone),
        if (_role == 'driver')
          _field('vehicle_plate', _plate, 'Plat nomor motor', Icons.two_wheeler, caps: TextCapitalization.characters),
        _field('password', _password, 'Password (min. 8 karakter)', Icons.lock_outline, obscure: true),
        _field('password_confirmation', _confirm, 'Ulangi password', Icons.lock_outline, obscure: true),
        const SizedBox(height: 6),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: _busy
              ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
              : const Text('Daftar'),
        ),
      ]),
    );
  }
}

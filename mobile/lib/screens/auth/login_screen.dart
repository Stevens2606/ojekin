import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../config.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import 'forgot_password_screen.dart';
import 'register_screen.dart';
import 'server_dialog.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _hide = true;
  bool _busy = false;
  late String? _error = context.read<Session>().loginNotice;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_email.text.trim().isEmpty || _password.text.isEmpty) {
      setState(() => _error = 'Isi email dan password dulu.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<Session>().login(_email.text, _password.text);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _demo(String email) {
    _email.text = email;
    _password.text = 'password';
    setState(() => _error = null);
  }

  @override
  Widget build(BuildContext context) {
    final server = context.watch<Session>().server;
    return Scaffold(
      backgroundColor: Colors.white,
      body: SingleChildScrollView(
        child: Column(children: [
          // Header hijau
          Container(
            width: double.infinity,
            padding: EdgeInsets.fromLTRB(22, MediaQuery.paddingOf(context).top + 18, 12, 46),
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                colors: [OjColors.greenLight, OjColors.green, Color(0xFF065A30)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.vertical(bottom: Radius.circular(28)),
            ),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                const Avatar('O', size: 36, inverted: true),
                const SizedBox(width: 8),
                const Text('Ojekin', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 21)),
                const Spacer(),
                IconButton(
                  tooltip: 'Alamat server',
                  onPressed: () => showServerDialog(context),
                  icon: const Icon(Icons.settings_outlined, color: Colors.white),
                ),
              ]),
              const SizedBox(height: 22),
              const Text('Ojek cepat,\nharga jelas di depan.',
                  style: TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w800, height: 1.2)),
              const SizedBox(height: 8),
              Text('Pesan dalam hitungan detik dan pantau driver di peta.',
                  style: TextStyle(color: Colors.white.withValues(alpha: .85))),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const Text('Selamat datang 👋', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              const Text('Masuk untuk memesan ojek atau mulai narik.', style: TextStyle(color: OjColors.muted)),
              const SizedBox(height: 18),
              if (_error != null)
                Container(
                  margin: const EdgeInsets.only(bottom: 14),
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                      color: const Color(0xFFFDECEC),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: const Color(0xFFF6CACA))),
                  child: Text(_error!, style: const TextStyle(color: Color(0xFF9B1C1C))),
                ),
              TextField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                autocorrect: false,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.email],
                decoration: const InputDecoration(labelText: 'Email', prefixIcon: Icon(Icons.mail_outline)),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: _password,
                obscureText: _hide,
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => _submit(),
                autofillHints: const [AutofillHints.password],
                decoration: InputDecoration(
                  labelText: 'Password',
                  prefixIcon: const Icon(Icons.lock_outline),
                  suffixIcon: IconButton(
                    tooltip: _hide ? 'Tampilkan password' : 'Sembunyikan password',
                    icon: Icon(_hide ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                    onPressed: () => setState(() => _hide = !_hide),
                  ),
                ),
              ),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: () => Navigator.push(context,
                      MaterialPageRoute(builder: (_) => ForgotPasswordScreen(email: _email.text.trim()))),
                  child: const Text('Lupa password?'),
                ),
              ),
              const SizedBox(height: 8),
              FilledButton(
                onPressed: _busy ? null : _submit,
                child: _busy
                    ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                    : const Text('Masuk'),
              ),
              const SizedBox(height: 10),
              TextButton(
                onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RegisterScreen())),
                child: const Text('Belum punya akun? Daftar sekarang'),
              ),
              if (AppConfig.showDemo) ...[
              const Divider(height: 28),
              const Text('Coba pakai akun demo', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              Row(children: [
                Expanded(child: _DemoChip(emoji: '🧍', title: 'Penumpang', onTap: () => _demo('penumpang@demo.test'))),
                const SizedBox(width: 8),
                Expanded(child: _DemoChip(emoji: '🏍️', title: 'Driver', onTap: () => _demo('driver@demo.test'))),
              ]),
              ],
              const SizedBox(height: 16),
              Text('Server: $server',
                  textAlign: TextAlign.center, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
            ]),
          ),
        ]),
      ),
    );
  }
}

class _DemoChip extends StatelessWidget {
  const _DemoChip({required this.emoji, required this.title, required this.onTap});
  final String emoji;
  final String title;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(border: Border.all(color: OjColors.line, width: 1.5), borderRadius: BorderRadius.circular(12)),
          child: Row(children: [
            CircleAvatar(radius: 17, backgroundColor: OjColors.greenSoft, child: Text(emoji)),
            const SizedBox(width: 8),
            Flexible(child: Text(title, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700))),
          ]),
        ),
      );
}

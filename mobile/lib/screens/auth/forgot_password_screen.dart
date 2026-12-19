import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../state/session.dart';
import '../../theme.dart';

/// Minta tautan ganti password. Password barunya dibuat di halaman web dari email.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key, this.email = ''});

  final String email;

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  late final _email = TextEditingController(text: widget.email);
  bool _busy = false;
  String? _error;
  String? _sent;

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_email.text.trim().isEmpty) {
      setState(() => _error = 'Isi email dulu.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final message = await context.read<Session>().requestPasswordReset(_email.text);
      if (mounted) setState(() => _sent = message);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Lupa password')),
      body: ListView(padding: const EdgeInsets.all(20), children: _sent == null ? _form() : _done(_sent!)),
    );
  }

  List<Widget> _form() => [
        const Text('Tulis email akunmu. Kami kirim tautan untuk membuat password baru.',
            style: TextStyle(color: OjColors.muted)),
        const SizedBox(height: 18),
        TextField(
          controller: _email,
          keyboardType: TextInputType.emailAddress,
          autocorrect: false,
          textInputAction: TextInputAction.done,
          onSubmitted: (_) => _busy ? null : _submit(),
          autofillHints: const [AutofillHints.email],
          decoration: InputDecoration(
              labelText: 'Email', prefixIcon: const Icon(Icons.mail_outline), errorText: _error, errorMaxLines: 5),
        ),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: _busy
              ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
              : const Text('Kirim tautan'),
        ),
      ];

  List<Widget> _done(String message) => [
        const Icon(Icons.mark_email_read_outlined, size: 56, color: OjColors.green),
        const SizedBox(height: 14),
        Text(message, textAlign: TextAlign.center),
        const SizedBox(height: 10),
        const Text('Buka tautan di email itu, buat password baru, lalu masuk lagi di aplikasi ini.',
            textAlign: TextAlign.center, style: TextStyle(color: OjColors.muted)),
        const SizedBox(height: 22),
        FilledButton(onPressed: () => Navigator.pop(context), child: const Text('Kembali ke halaman masuk')),
      ];
}

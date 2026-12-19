import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../state/session.dart';
import '../../theme.dart';
import 'server_dialog.dart';

/// Tampil kalau pengguna masih login tapi server tidak bisa dihubungi saat aplikasi dibuka.
class OfflineScreen extends StatefulWidget {
  const OfflineScreen({super.key});

  @override
  State<OfflineScreen> createState() => _OfflineScreenState();
}

class _OfflineScreenState extends State<OfflineScreen> {
  bool _busy = false;

  Future<void> _run(Future<void> Function() action) async {
    setState(() => _busy = true);
    try {
      await action();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const Icon(Icons.cloud_off_outlined, size: 56, color: OjColors.muted),
              const SizedBox(height: 16),
              const Text('Belum terhubung ke server',
                  textAlign: TextAlign.center, style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
              const SizedBox(height: 8),
              Text(session.connectionError ?? '', textAlign: TextAlign.center, style: const TextStyle(color: OjColors.muted)),
              const SizedBox(height: 20),
              FilledButton(
                onPressed: _busy ? null : () => _run(session.retry),
                child: Text(_busy ? 'Menghubungkan…' : 'Coba lagi'),
              ),
              TextButton(onPressed: _busy ? null : () => showServerDialog(context), child: const Text('Ubah alamat server')),
              TextButton(onPressed: _busy ? null : () => _run(session.logout), child: const Text('Keluar dari akun')),
            ]),
          ),
        ),
      ),
    );
  }
}

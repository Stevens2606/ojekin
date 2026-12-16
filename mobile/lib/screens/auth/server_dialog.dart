import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

/// Ubah alamat server Laravel (mis. IP laptop di Wi-Fi yang sama).
Future<void> showServerDialog(BuildContext context) async {
  final session = context.read<Session>();
  final ctrl = TextEditingController(text: session.server);
  final saved = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: const Text('Alamat server'),
      content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
        TextField(
          controller: ctrl,
          keyboardType: TextInputType.url,
          autocorrect: false,
          decoration: const InputDecoration(hintText: 'http://192.168.1.10:8000'),
        ),
        const SizedBox(height: 12),
        const Text(
          '• Emulator Android: http://10.0.2.2:8000\n'
          '• HP asli (Wi-Fi sama): http://IP-laptop:8000\n'
          '  jalankan: php artisan serve --host=0.0.0.0\n'
          '• Tunnel / hosting: https://...',
          style: TextStyle(fontSize: 12.5, color: OjColors.muted, height: 1.5),
        ),
      ]),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
        FilledButton(
          style: FilledButton.styleFrom(minimumSize: const Size(90, 44)),
          onPressed: () => Navigator.pop(ctx, true),
          child: const Text('Simpan'),
        ),
      ],
    ),
  );
  if (saved == true && ctrl.text.trim().isNotEmpty) {
    await session.setServer(ctrl.text);
    if (context.mounted) toast(context, 'Server: ${session.server}');
  }
}

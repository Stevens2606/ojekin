import 'package:flutter/material.dart';

import '../../api/api_client.dart';
import '../../models/models.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

/// Beri bintang + ulasan setelah perjalanan selesai (atau tampilkan nilai yang sudah diberi).
class RatingForm extends StatefulWidget {
  const RatingForm({super.key, required this.api, required this.ride, required this.onRated});
  final ApiClient api;
  final Ride ride;
  final void Function(Ride updated) onRated;

  @override
  State<RatingForm> createState() => _RatingFormState();
}

class _RatingFormState extends State<RatingForm> {
  int value = 0;
  final _review = TextEditingController();
  bool _busy = false;

  static const _labels = ['', 'Buruk sekali', 'Kurang', 'Cukup', 'Bagus', 'Luar biasa!'];

  @override
  void dispose() {
    _review.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    setState(() => _busy = true);
    try {
      final res = await widget.api.post('/penumpang/pesanan/${widget.ride.id}/nilai', {
        'rating': value,
        'review': _review.text.trim().isEmpty ? null : _review.text.trim(),
      });
      if (!mounted) return;
      widget.onRated(Ride.fromJson(Map<String, dynamic>.from(res['ride'])));
      toast(context, 'Terima kasih atas penilaianmu! ⭐');
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final r = widget.ride;
    final box = BoxDecoration(color: OjColors.bg, borderRadius: BorderRadius.circular(14), border: Border.all(color: OjColors.line));

    if (r.rating != null) {
      return Container(
        padding: const EdgeInsets.all(14),
        decoration: box,
        child: Column(children: [
          const Text('Penilaianmu', style: TextStyle(color: OjColors.muted)),
          const SizedBox(height: 4),
          Stars(r.rating!, size: 28),
          if (r.review != null) ...[
            const SizedBox(height: 6),
            Text('“${r.review}”', textAlign: TextAlign.center, style: const TextStyle(fontStyle: FontStyle.italic)),
          ],
        ]),
      );
    }
    if (!r.canRate) return const SizedBox.shrink();

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: box,
      child: Column(children: [
        Text('Bagaimana perjalananmu bersama ${r.driver?.name.split(' ').first ?? 'driver'}?',
            textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w700)),
        const SizedBox(height: 6),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: List.generate(5, (i) {
            final n = i + 1;
            return IconButton(
              tooltip: '$n bintang',
              iconSize: 38,
              padding: EdgeInsets.zero,
              constraints: const BoxConstraints(minWidth: 46, minHeight: 46),
              onPressed: () => setState(() => value = n),
              icon: Icon(Icons.star_rounded, color: n <= value ? OjColors.amber : const Color(0xFFD6DBD8)),
            );
          }),
        ),
        Text(value == 0 ? 'Ketuk bintang untuk memberi nilai' : _labels[value],
            style: const TextStyle(color: OjColors.muted, fontSize: 12.5)),
        const SizedBox(height: 10),
        TextField(
          controller: _review,
          maxLength: 500,
          minLines: 1,
          maxLines: 3,
          decoration: const InputDecoration(hintText: 'Tulis ulasan (opsional)', counterText: ''),
        ),
        const SizedBox(height: 10),
        FilledButton(
          onPressed: value == 0 || _busy ? null : _send,
          child: _busy
              ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
              : const Text('Kirim penilaian'),
        ),
      ]),
    );
  }
}

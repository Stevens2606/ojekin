import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/api_client.dart';
import '../theme.dart';

final _rupiah = NumberFormat.currency(locale: 'id_ID', symbol: 'Rp ', decimalDigits: 0);
String rupiah(num n) => _rupiah.format(n);

String km(double v) => v < 1 ? '${(v * 1000).round()} m' : '${v.toStringAsFixed(v < 10 ? 1 : 0).replaceAll('.', ',')} km';

/// Pesan singkat di bawah layar.
void toast(BuildContext context, String message, {bool error = false}) {
  final m = ScaffoldMessenger.maybeOf(context);
  if (m == null) return;
  m.hideCurrentSnackBar();
  m.showSnackBar(SnackBar(
    content: Text(message),
    backgroundColor: error ? OjColors.red : OjColors.ink,
    duration: Duration(seconds: error ? 4 : 2),
  ));
}

String errorText(Object e) => e is ApiException ? e.message : 'Terjadi kesalahan: $e';

Future<void> callPhone(BuildContext context, String? phone) async {
  if (phone == null || phone.isEmpty) return;
  final ok = await launchUrl(Uri(scheme: 'tel', path: phone.replaceAll(' ', '')));
  if (!ok && context.mounted) toast(context, 'Tidak bisa membuka aplikasi telepon.', error: true);
}

/// Lingkaran inisial nama.
class Avatar extends StatelessWidget {
  const Avatar(this.initials, {super.key, this.size = 44, this.inverted = false});
  final String initials;
  final double size;
  final bool inverted;

  @override
  Widget build(BuildContext context) => Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: inverted ? Colors.white : OjColors.greenSoft, shape: BoxShape.circle),
        child: Text(initials,
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: size * 0.36, color: OjColors.greenDark)),
      );
}

class Plate extends StatelessWidget {
  const Plate(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
        decoration: BoxDecoration(color: OjColors.ink, borderRadius: BorderRadius.circular(5)),
        child: Text(text,
            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12, letterSpacing: 1, fontFamily: 'monospace')),
      );
}

class RatingBadge extends StatelessWidget {
  const RatingBadge({super.key, required this.avg, required this.count});
  final double? avg;
  final int count;

  @override
  Widget build(BuildContext context) {
    final isNew = count == 0 || avg == null;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(
          color: isNew ? OjColors.greenSoft : const Color(0xFFFFF6E0), borderRadius: BorderRadius.circular(99)),
      child: Text(isNew ? 'Driver baru' : '★ ${avg!.toStringAsFixed(1).replaceAll('.', ',')}',
          style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: isNew ? OjColors.greenDark : const Color(0xFF8A5A00))),
    );
  }
}

class Stars extends StatelessWidget {
  const Stars(this.value, {super.key, this.size = 16});
  final int value;
  final double size;

  @override
  Widget build(BuildContext context) => Row(
        mainAxisSize: MainAxisSize.min,
        children: List.generate(
            5, (i) => Icon(Icons.star_rounded, size: size, color: i < value ? OjColors.amber : const Color(0xFFD6DBD8))),
      );
}

/// Label status pesanan berwarna.
class StatusPill extends StatelessWidget {
  const StatusPill(this.status, this.label, {super.key});
  final String status;
  final String label;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (status) {
      'searching' => (const Color(0xFFFFF4DB), const Color(0xFF8A5B00)),
      'accepted' => (const Color(0xFFE6EEFF), const Color(0xFF1F4FB3)),
      'picked_up' => (OjColors.greenSoft, OjColors.greenDark),
      'completed' => (OjColors.greenSoft, OjColors.greenDark),
      _ => (const Color(0xFFFDECEC), const Color(0xFF9B1C1C)),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(99)),
      child: Text(label, style: TextStyle(color: fg, fontWeight: FontWeight.w700, fontSize: 12)),
    );
  }
}

/// Penanda tahapan: Cari driver → Dijemput → Diantar → Selesai.
class RideSteps extends StatelessWidget {
  const RideSteps(this.status, {super.key});
  final String status;

  static const _steps = [('searching', 'Cari driver'), ('accepted', 'Dijemput'), ('picked_up', 'Diantar'), ('completed', 'Selesai')];

  @override
  Widget build(BuildContext context) {
    final at = _steps.indexWhere((s) => s.$1 == status);
    if (at < 0) return const SizedBox.shrink();
    return Row(
      children: List.generate(_steps.length * 2 - 1, (i) {
        if (i.isOdd) {
          final done = (i ~/ 2) < at;
          return Expanded(
              child: Container(height: 2, margin: const EdgeInsets.only(bottom: 18), color: done ? OjColors.green : OjColors.line));
        }
        final idx = i ~/ 2;
        final done = idx < at || (idx == at && status == 'completed');
        final now = idx == at;
        return Column(mainAxisSize: MainAxisSize.min, children: [
          Container(
            width: 14,
            height: 14,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: done ? OjColors.green : Colors.white,
              border: Border.all(color: done || now ? OjColors.green : const Color(0xFFCFD6D2), width: 2),
              boxShadow: now && !done ? [BoxShadow(color: OjColors.green.withValues(alpha: .25), spreadRadius: 4)] : null,
            ),
          ),
          const SizedBox(height: 4),
          Text(_steps[idx].$2,
              style: TextStyle(fontSize: 11, fontWeight: now ? FontWeight.w700 : FontWeight.w400, color: now ? OjColors.ink : OjColors.muted)),
        ]);
      }),
    );
  }
}

/// Dua baris alamat jemput & tujuan.
class RouteLines extends StatelessWidget {
  const RouteLines({super.key, required this.pickup, required this.dest});
  final String pickup;
  final String dest;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: OjColors.bg, borderRadius: BorderRadius.circular(12)),
        child: Column(children: [
          _line(OjColors.green, pickup),
          const SizedBox(height: 8),
          _line(OjColors.red, dest),
        ]),
      );

  Widget _line(Color c, String t) => Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Container(width: 10, height: 10, decoration: BoxDecoration(color: c, shape: BoxShape.circle))),
        const SizedBox(width: 10),
        Expanded(child: Text(t, maxLines: 2, overflow: TextOverflow.ellipsis)),
      ]);
}

/// Kotak jarak + harga.
class PriceBox extends StatelessWidget {
  const PriceBox({super.key, required this.distanceKm, required this.priceLabel, this.caption = 'Bayar tunai'});
  final double distanceKm;
  final String priceLabel;
  final String caption;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(color: OjColors.bg, borderRadius: BorderRadius.circular(12)),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Jarak', style: TextStyle(color: OjColors.muted, fontSize: 12)),
              Text(km(distanceKm), style: const TextStyle(fontWeight: FontWeight.w700)),
            ]),
          ),
          Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Text(caption, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
            Text(priceLabel, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 20, color: OjColors.greenDark)),
          ]),
        ]),
      );
}

/// Panel bawah putih dengan pegangan.
class SheetCard extends StatelessWidget {
  const SheetCard({super.key, required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
          boxShadow: [BoxShadow(color: Color(0x33000000), blurRadius: 24, offset: Offset(0, -4))],
        ),
        child: SafeArea(
          top: false,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Container(
                width: 40,
                height: 4,
                margin: const EdgeInsets.only(top: 8, bottom: 4),
                decoration: BoxDecoration(color: OjColors.line, borderRadius: BorderRadius.circular(9))),
            Flexible(child: SingleChildScrollView(padding: const EdgeInsets.fromLTRB(16, 6, 16, 16), child: child)),
          ]),
        ),
      );
}

/// Label kecil metode bayar: OjekinPay / Tunai.
class PayTag extends StatelessWidget {
  const PayTag(this.wallet, {super.key});
  final bool wallet;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        decoration: BoxDecoration(
          color: wallet ? const Color(0xFFE8F0FF) : const Color(0xFFFFF4DB),
          borderRadius: BorderRadius.circular(999),
        ),
        child: Text(wallet ? '👛 OjekinPay' : '💵 Tunai',
            style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: wallet ? const Color(0xFF2F5FBF) : const Color(0xFF8A5B00))),
      );
}

/// Server belum punya posisi terbaru driver, jadi pesanan belum bisa ditampilkan.
class LocationStaleNotice extends StatelessWidget {
  const LocationStaleNotice({super.key, required this.simulation});

  final bool simulation;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 16),
        child: Text(
            'Posisimu belum diketahui atau sudah lama. Nyalakan GPS${simulation ? ', atau pakai Mode simulasi di peta kerja' : ''}.',
            textAlign: TextAlign.center, style: const TextStyle(color: OjColors.muted)),
      );
}

/// Hitung mundur tawaran pesanan yang khusus untuk driver ini.
class OfferCountdown extends StatefulWidget {
  const OfferCountdown(this.endsAt, {super.key});
  final DateTime endsAt;

  @override
  State<OfferCountdown> createState() => _OfferCountdownState();
}

class _OfferCountdownState extends State<OfferCountdown> {
  Timer? _tick;

  @override
  void initState() {
    super.initState();
    _tick = Timer.periodic(const Duration(seconds: 1), (_) => setState(() {}));
  }

  @override
  void dispose() {
    _tick?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final left = (widget.endsAt.difference(DateTime.now()).inMilliseconds / 1000).ceil();
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Text(
        left > 0 ? '⚡ Ditawarkan untukmu dulu · $left detik' : 'Waktu tawaran habis',
        style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13, color: Color(0xFF8A5A00)),
      ),
    );
  }
}

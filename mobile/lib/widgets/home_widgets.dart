import 'package:flutter/material.dart';

import '../theme.dart';
import 'common.dart';

/// Sapaan sesuai jam.
String greeting() {
  final h = DateTime.now().hour;
  if (h < 11) return 'Selamat pagi';
  if (h < 15) return 'Selamat siang';
  if (h < 19) return 'Selamat sore';
  return 'Selamat malam';
}

/// Kotak hijau besar di atas Beranda.
class HomeHero extends StatelessWidget {
  const HomeHero({super.key, required this.child, this.dark = false});
  final Widget child;
  final bool dark;

  @override
  Widget build(BuildContext context) => AnimatedContainer(
        duration: const Duration(milliseconds: 300),
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(22),
          gradient: LinearGradient(
            colors: dark
                ? const [Color(0xFF55605A), Color(0xFF3A433E), Color(0xFF242A27)]
                : const [OjColors.greenLight, OjColors.green, Color(0xFF065A30)],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
          boxShadow: [
            BoxShadow(
                color: (dark ? Colors.black : OjColors.greenDark).withValues(alpha: .22),
                blurRadius: 24,
                offset: const Offset(0, 8)),
          ],
        ),
        child: DefaultTextStyle.merge(style: const TextStyle(color: Colors.white), child: child),
      );
}

/// Kartu putih bagian Beranda.
class HomeSection extends StatelessWidget {
  const HomeSection({super.key, required this.title, required this.child, this.action, this.onAction});
  final String title;
  final Widget child;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(18)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
            if (action != null)
              TextButton(
                onPressed: onAction,
                style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(10, 30)),
                child: Text('$action ›', style: const TextStyle(fontWeight: FontWeight.w700)),
              ),
          ]),
          const SizedBox(height: 8),
          child,
        ]),
      );
}

/// Kotak angka kecil (mis. "Pendapatan Rp 55.000").
class MiniStat extends StatelessWidget {
  const MiniStat({super.key, required this.label, required this.value, this.accent = false});
  final String label;
  final String value;
  final bool accent;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
            color: accent ? OjColors.greenSoft : OjColors.bg, borderRadius: BorderRadius.circular(14)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
          const SizedBox(height: 2),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(value,
                style: TextStyle(
                    fontWeight: FontWeight.w800, fontSize: 18, color: accent ? OjColors.greenDark : OjColors.ink)),
          ),
        ]),
      );
}

/// Kartu "Pesanan #12 sedang berjalan".
class ActiveRideCard extends StatelessWidget {
  const ActiveRideCard({super.key, required this.title, required this.status, required this.subtitle, required this.cta, required this.onTap});
  final String title;
  final String status;
  final String subtitle;
  final String cta;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Material(
        color: const Color(0xFFEAF1FF),
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: onTap,
          child: Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16), border: Border.all(color: const Color(0xFFC9DAFB), width: 1.5)),
            child: Row(children: [
              const _Pulse(),
              const SizedBox(width: 14),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(title, style: const TextStyle(color: Color(0xFF17357A), fontSize: 12.5)),
                  Text(status, style: const TextStyle(color: Color(0xFF17357A), fontWeight: FontWeight.w800)),
                  Text(subtitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: Color(0xFF17357A), fontSize: 12.5)),
                ]),
              ),
              Text('$cta ›', style: const TextStyle(color: Color(0xFF17357A), fontWeight: FontWeight.w800)),
            ]),
          ),
        ),
      );
}

class _Pulse extends StatefulWidget {
  const _Pulse();

  @override
  State<_Pulse> createState() => _PulseState();
}

class _PulseState extends State<_Pulse> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1600))..repeat();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _c,
        builder: (_, __) => Container(
          width: 14,
          height: 14,
          decoration: BoxDecoration(
            color: OjColors.blue,
            shape: BoxShape.circle,
            boxShadow: [
              BoxShadow(color: OjColors.blue.withValues(alpha: .45 * (1 - _c.value)), spreadRadius: 10 * _c.value),
            ],
          ),
        ),
      );
}

/// Ikon layanan (Ride, Send, Food, ...).
class ServiceTile extends StatelessWidget {
  const ServiceTile({super.key, required this.emoji, required this.title, required this.subtitle, required this.bg, this.onTap, this.soon = false});
  final String emoji;
  final String title;
  final String subtitle;
  final Color bg;
  final VoidCallback? onTap;
  final bool soon;

  @override
  Widget build(BuildContext context) => Opacity(
        opacity: soon ? .55 : 1,
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: soon ? null : onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Stack(clipBehavior: Clip.none, alignment: Alignment.topCenter, children: [
              Column(children: [
                Container(
                  width: 52,
                  height: 52,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(16)),
                  child: Text(emoji, style: const TextStyle(fontSize: 26)),
                ),
                const SizedBox(height: 6),
                Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                Text(subtitle,
                    textAlign: TextAlign.center,
                    maxLines: 2,
                    style: const TextStyle(color: OjColors.muted, fontSize: 10.5, height: 1.2)),
              ]),
              if (soon)
                Positioned(
                  top: -6,
                  right: 0,
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                    decoration: BoxDecoration(color: OjColors.ink, borderRadius: BorderRadius.circular(99)),
                    child: const Text('Segera', style: TextStyle(color: Colors.white, fontSize: 9.5, fontWeight: FontWeight.w800)),
                  ),
                ),
            ]),
          ),
        ),
      );
}

/// Kartu saldo OjekinPay di Beranda.
class WalletHomeCard extends StatelessWidget {
  const WalletHomeCard({super.key, required this.balance, required this.onTap, this.driver = false});
  final int balance;
  final VoidCallback onTap;
  final bool driver;

  @override
  Widget build(BuildContext context) {
    final minus = balance < 0;
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          child: Row(children: [
            Container(
              width: 40,
              height: 40,
              alignment: Alignment.center,
              decoration: BoxDecoration(color: OjColors.greenSoft, borderRadius: BorderRadius.circular(12)),
              child: const Text('👛', style: TextStyle(fontSize: 20)),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(minus ? 'Saldo minus: komisi tunai belum disetor' : 'Saldo OjekinPay',
                    style: const TextStyle(color: OjColors.muted, fontSize: 12.5)),
                Text(rupiah(balance),
                    style: TextStyle(fontWeight: FontWeight.w800, fontSize: 18, color: minus ? const Color(0xFF9B1C1C) : OjColors.ink)),
              ]),
            ),
            Text(minus ? 'Lunasi ›' : (driver ? 'Lihat ›' : 'Isi saldo ›'),
                style: const TextStyle(color: OjColors.green, fontWeight: FontWeight.w700)),
          ]),
        ),
      ),
    );
  }
}

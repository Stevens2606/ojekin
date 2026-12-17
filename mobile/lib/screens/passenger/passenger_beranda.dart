import 'package:flutter/material.dart';
import 'package:latlong2/latlong.dart';
import 'package:provider/provider.dart';

import '../../models/models.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/home_widgets.dart';
import '../account/history_screen.dart';
import '../account/wallet_screen.dart';
import '../account/profile_screen.dart';
import 'passenger_home.dart';
import 'rating_form.dart';

/// Beranda penumpang: layar pertama setelah login.
class PassengerBeranda extends StatefulWidget {
  const PassengerBeranda({super.key});

  @override
  State<PassengerBeranda> createState() => _PassengerBerandaState();
}

class _PassengerBerandaState extends State<PassengerBeranda> {
  late final Session session = context.read<Session>();
  bool loading = true;
  String? error;

  Ride? activeRide;
  Ride? toRate;
  List<Place> recent = [];
  int monthTrips = 0;
  int monthSpent = 0;
  int balance = 0;
  int minPrice = 10000;
  int perKm = 2500;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final res = await session.api.get('/penumpang/beranda');
      if (!mounted) return;
      setState(() {
        activeRide = res['active_ride'] is Map ? Ride.fromJson(Map<String, dynamic>.from(res['active_ride'])) : null;
        toRate = res['to_rate'] is Map ? Ride.fromJson(Map<String, dynamic>.from(res['to_rate'])) : null;
        recent = (res['recent_destinations'] as List? ?? [])
            .map((e) => Place(LatLng((e['lat'] as num).toDouble(), (e['lng'] as num).toDouble()), e['address']))
            .toList();
        monthTrips = (res['month']?['trips'] as num? ?? 0).toInt();
        monthSpent = (res['month']?['spent'] as num? ?? 0).toInt();
        balance = (res['balance'] as num? ?? 0).toInt();
        minPrice = (res['fare']?['min_price'] as num? ?? 10000).toInt();
        perKm = (res['fare']?['price_per_km'] as num? ?? 2500).toInt();
        error = null;
        loading = false;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          error = errorText(e);
          loading = false;
        });
      }
    }
  }

  /// Buka peta pemesanan, lalu muat ulang Beranda saat kembali.
  Future<void> _openBooking({Place? dest, bool focusDest = false}) async {
    await Navigator.push(
        context, MaterialPageRoute(builder: (_) => PassengerHome(prefillDest: dest, focusDest: focusDest)));
    if (mounted) _load();
  }

  Future<void> _open(Widget page) async {
    await Navigator.push(context, MaterialPageRoute(builder: (_) => page));
    if (mounted) _load();
  }

  void _rate(Ride r) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(16, 16, 16, 16 + MediaQuery.viewInsetsOf(ctx).bottom),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          RouteLines(pickup: r.pickup.label, dest: r.dest.label),
          const SizedBox(height: 12),
          RatingForm(
            api: session.api,
            ride: r,
            onRated: (_) {
              Navigator.pop(ctx);
              _load();
            },
          ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user!;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Ojekin'),
        actions: [
          IconButton(tooltip: 'Saldo', icon: const Icon(Icons.account_balance_wallet_outlined), onPressed: () => _open(const WalletScreen())),
          IconButton(tooltip: 'Riwayat', icon: const Icon(Icons.history), onPressed: () => _open(const HistoryScreen())),
          Padding(
            padding: const EdgeInsets.only(right: 10),
            child: InkWell(
              customBorder: const CircleBorder(),
              onTap: () => _open(const ProfileScreen()),
              child: Avatar(user.initials, size: 34, inverted: true),
            ),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 16, 16, 32), children: [
          // Sapaan + "Mau ke mana?"
          HomeHero(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${greeting()}, ${user.firstName} 👋', style: TextStyle(color: Colors.white.withValues(alpha: .9))),
              const SizedBox(height: 2),
              const Text('Mau ke mana hari ini?', style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, color: Colors.white)),
              const SizedBox(height: 14),
              Material(
                color: Colors.white,
                borderRadius: BorderRadius.circular(14),
                elevation: 3,
                child: InkWell(
                  borderRadius: BorderRadius.circular(14),
                  onTap: () => _openBooking(focusDest: true),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
                    child: Row(children: [
                      Container(width: 12, height: 12, decoration: BoxDecoration(color: OjColors.red, borderRadius: BorderRadius.circular(3))),
                      const SizedBox(width: 12),
                      const Expanded(child: Text('Cari tujuan…', style: TextStyle(color: OjColors.muted, fontSize: 16))),
                      const Text('Pesan ›', style: TextStyle(color: OjColors.greenDark, fontWeight: FontWeight.w800)),
                    ]),
                  ),
                ),
              ),
            ]),
          ),
          const SizedBox(height: 14),

          if (error != null) ...[
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(color: const Color(0xFFFDECEC), borderRadius: BorderRadius.circular(12)),
              child: Text(error!, style: const TextStyle(color: Color(0xFF9B1C1C))),
            ),
            const SizedBox(height: 14),
          ],

          WalletHomeCard(balance: balance, onTap: () => _open(const WalletScreen())),
          const SizedBox(height: 14),

          // Pesanan berjalan
          if (activeRide != null) ...[
            ActiveRideCard(
              title: 'Pesanan #${activeRide!.id} sedang berjalan',
              status: activeRide!.statusLabel,
              subtitle: activeRide!.driver != null
                  ? '${activeRide!.driver!.name} · ${activeRide!.driver!.plate ?? ''}'
                  : 'Menunggu driver menerima pesananmu',
              cta: 'Lihat peta',
              onTap: () => _openBooking(),
            ),
            const SizedBox(height: 14),
          ],

          // Layanan
          HomeSection(
            title: 'Layanan',
            child: Row(children: [
              Expanded(child: ServiceTile(emoji: '🏍️', title: 'Ride', subtitle: 'Ojek antar-jemput', bg: OjColors.greenSoft, onTap: () => _openBooking())),
              const Expanded(child: ServiceTile(emoji: '📦', title: 'Send', subtitle: 'Kirim paket', bg: Color(0xFFFFF1E0), soon: true)),
              const Expanded(child: ServiceTile(emoji: '🍔', title: 'Food', subtitle: 'Pesan makanan', bg: Color(0xFFFFE8EA), soon: true)),
              Expanded(child: ServiceTile(emoji: '🧾', title: 'Riwayat', subtitle: 'Perjalananmu', bg: const Color(0xFFEEF1FF), onTap: () => _open(const HistoryScreen()))),
            ]),
          ),
          const SizedBox(height: 14),

          // Pengingat rating
          if (toRate != null) ...[
            Material(
              color: const Color(0xFFFFF6E0),
              borderRadius: BorderRadius.circular(16),
              child: InkWell(
                borderRadius: BorderRadius.circular(16),
                onTap: () => _rate(toRate!),
                child: Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(borderRadius: BorderRadius.circular(16), border: Border.all(color: const Color(0xFFF3D38B))),
                  child: Row(children: [
                    const Text('⭐', style: TextStyle(fontSize: 24)),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text('Bagaimana perjalananmu bersama ${toRate!.driver?.name.split(' ').first ?? 'driver'}?',
                            style: const TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF5C3B00))),
                        Text(toRate!.dest.label,
                            maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xFF5C3B00), fontSize: 12.5)),
                      ]),
                    ),
                    const Text('Beri rating ›', style: TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF5C3B00))),
                  ]),
                ),
              ),
            ),
            const SizedBox(height: 14),
          ],

          // Tujuan terakhir
          HomeSection(
            title: 'Tujuan terakhir',
            action: recent.isNotEmpty ? 'Riwayat' : null,
            onAction: () => _open(const HistoryScreen()),
            child: loading
                ? const Padding(padding: EdgeInsets.all(12), child: Center(child: CircularProgressIndicator()))
                : recent.isEmpty
                    ? const Text('Belum ada perjalanan. Tujuan yang pernah kamu pesan akan muncul di sini supaya bisa dipesan lagi sekali ketuk.',
                        style: TextStyle(color: OjColors.muted))
                    : Column(
                        children: [
                          for (var i = 0; i < recent.length; i++)
                            InkWell(
                              onTap: activeRide == null ? () => _openBooking(dest: recent[i]) : () => _openBooking(),
                              child: Container(
                                padding: const EdgeInsets.symmetric(vertical: 10),
                                decoration: BoxDecoration(
                                    border: i == 0 ? null : const Border(top: BorderSide(color: OjColors.line))),
                                child: Row(children: [
                                  const CircleAvatar(radius: 18, backgroundColor: OjColors.bg, child: Text('🕘')),
                                  const SizedBox(width: 12),
                                  Expanded(child: Text(recent[i].label)),
                                  const Text('Pesan lagi ›', style: TextStyle(color: OjColors.greenDark, fontWeight: FontWeight.w700, fontSize: 13)),
                                ]),
                              ),
                            ),
                        ],
                      ),
          ),
          const SizedBox(height: 14),

          // Bulan ini
          HomeSection(
            title: 'Bulan ini',
            child: Row(children: [
              Expanded(child: MiniStat(label: 'Perjalanan', value: '$monthTrips')),
              const SizedBox(width: 10),
              Expanded(child: MiniStat(label: 'Pengeluaran', value: rupiah(monthSpent))),
            ]),
          ),
          const SizedBox(height: 14),

          // Info tarif
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(18),
              gradient: const LinearGradient(colors: [Color(0xFFFFF4DB), Color(0xFFFFE3B3)]),
            ),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('Tarif jelas sebelum berangkat', style: TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF5C3B00))),
                  Text('Mulai ${rupiah(minPrice)} · ${rupiah(perKm)}/km · dihitung dari rute jalan',
                      style: const TextStyle(color: Color(0xFF5C3B00), fontSize: 12.5)),
                ]),
              ),
              const Text('🛵', style: TextStyle(fontSize: 36)),
            ]),
          ),
        ]),
      ),
    );
  }
}

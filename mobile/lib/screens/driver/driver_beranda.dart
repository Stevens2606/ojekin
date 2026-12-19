import 'dart:async';

import 'package:flutter/material.dart';
import 'package:latlong2/latlong.dart';
import 'package:provider/provider.dart';

import '../../config.dart';
import '../../models/models.dart';
import '../../services/location_service.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/home_widgets.dart';
import '../account/history_screen.dart';
import '../account/wallet_screen.dart';
import '../account/profile_screen.dart';
import 'driver_home.dart';

/// Beranda driver: status online, pendapatan, pesanan masuk.
class DriverBeranda extends StatefulWidget {
  const DriverBeranda({super.key});

  @override
  State<DriverBeranda> createState() => _DriverBerandaState();
}

class _RecentTrip {
  _RecentTrip(this.passenger, this.dest, this.price, this.rating, this.when);
  final String passenger;
  final String dest;
  final int price;
  final int? rating;
  final String when;
}

class _DriverBerandaState extends State<DriverBeranda> {
  late final Session session = context.read<Session>();
  bool loading = true;
  bool toggling = false;
  bool onMap = false;
  String? error;

  RatingSummary rating = RatingSummary();
  Ride? activeRide;
  int todayTrips = 0, todayEarnings = 0, weekTrips = 0, weekEarnings = 0, balance = 0;
  double todayKm = 0;
  List<_RecentTrip> recent = [];
  List<Ride> incoming = [];
  bool locationStale = false;
  int? acceptingId;

  Timer? _poll;
  StreamSubscription<LatLng>? _gps;
  LatLng? _lastPos;
  DateTime _lastSent = DateTime.fromMillisecondsSinceEpoch(0);

  bool get online => session.user?.isOnline ?? false;

  @override
  void initState() {
    super.initState();
    _load();
    _poll = Timer.periodic(const Duration(seconds: 4), (_) {
      _pollFeed();
      _heartbeat();
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    _gps?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final res = await session.api.get('/driver/beranda');
      if (!mounted) return;
      session.updateUser(AppUser.fromJson(Map<String, dynamic>.from(res['user'])));
      setState(() {
        rating = RatingSummary.fromJson(res['rating'] is Map ? Map<String, dynamic>.from(res['rating']) : null);
        activeRide = res['active_ride'] is Map ? Ride.fromJson(Map<String, dynamic>.from(res['active_ride'])) : null;
        todayTrips = (res['today']['trips'] as num).toInt();
        todayEarnings = (res['today']['earnings'] as num).toInt();
        todayKm = (res['today']['km'] as num).toDouble();
        weekTrips = (res['week']['trips'] as num).toInt();
        weekEarnings = (res['week']['earnings'] as num).toInt();
        balance = (res['balance'] as num? ?? 0).toInt();
        recent = (res['recent'] as List)
            .map((e) => _RecentTrip(e['passenger'] ?? 'Penumpang', e['dest_address'] ?? '-', (e['price'] as num).toInt(),
                e['rating'] == null ? null : (e['rating'] as num).toInt(), e['completed_label'] ?? ''))
            .toList();
        error = null;
        loading = false;
      });
      if (online) {
        _startGps();
        _pollFeed();
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          error = errorText(e);
          loading = false;
        });
      }
    }
  }

  // ---------------------------------------------------------------- online & GPS

  Future<void> _toggle(bool value) async {
    setState(() => toggling = true);
    try {
      await session.api.post('/driver/status', {'online': value});
      await session.refreshMe();
      if (!mounted) return;
      if (online) {
        _startGps();
        _pollFeed();
        toast(context, 'Kamu online. Semangat narik! 🏍️');
      } else {
        _stopGps();
        setState(() => incoming = []);
      }
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => toggling = false);
    }
  }

  /// Selama online di Beranda, kirim posisi paling sering tiap 10 detik.
  Future<void> _startGps() async {
    if (_gps != null) return;
    try {
      final stream = await LocationService.stream();
      if (!mounted || onMap || !online || _gps != null) return; // keadaan bisa berubah selama menunggu izin
      _gps = stream.listen((p) {
        _lastPos = p;
        if (DateTime.now().difference(_lastSent).inSeconds >= 10) _sendPosition(p);
      });
    } catch (_) {
      // Tanpa GPS tetap pakai lokasi terakhir; untuk tes pakai Mode simulasi di peta kerja.
    }
  }

  void _sendPosition(LatLng p) {
    _lastSent = DateTime.now();
    session.api.post('/driver/lokasi', {'lat': p.latitude, 'lng': p.longitude}).catchError((_) => <String, dynamic>{});
  }

  void _heartbeat() {
    final p = _lastPos;
    if (!online || onMap || p == null) return;
    if (DateTime.now().difference(_lastSent) >= AppConfig.locationHeartbeat) _sendPosition(p);
  }

  void _stopGps() {
    _lastPos = null;
    _gps?.cancel();
    _gps = null;
  }

  // ---------------------------------------------------------------- pesanan

  Future<void> _pollFeed() async {
    if (!online || activeRide != null || onMap || !mounted) return;
    try {
      final res = await session.api.get('/driver/pesanan');
      if (!mounted || onMap) return;
      if (res['active'] is Map) {
        setState(() => activeRide = Ride.fromJson(Map<String, dynamic>.from(res['active'])));
        return;
      }
      setState(() {
        incoming = (res['nearby'] as List? ?? []).map((e) => Ride.fromJson(Map<String, dynamic>.from(e))).toList();
        locationStale = res['location_stale'] == true;
      });
    } catch (_) {
      // coba lagi
    }
  }

  Future<void> _accept(Ride r) async {
    setState(() => acceptingId = r.id);
    try {
      await session.api.post('/driver/pesanan/${r.id}/terima');
      if (!mounted) return;
      toast(context, 'Pesanan diterima! Segera ke titik jemput 🏍️');
      await _openMap();
    } catch (e) {
      if (mounted) {
        toast(context, errorText(e), error: true);
        _pollFeed();
      }
    } finally {
      if (mounted) setState(() => acceptingId = null);
    }
  }

  /// Buka peta kerja; GPS Beranda dimatikan selama di peta (peta punya GPS sendiri).
  Future<void> _openMap() async {
    _stopGps();
    onMap = true;
    await Navigator.push(context, MaterialPageRoute(builder: (_) => const DriverHome()));
    onMap = false;
    if (!mounted) return;
    setState(() => incoming = []);
    try {
      await session.refreshMe();
    } catch (_) {}
    _load();
  }

  Future<void> _open(Widget page) async {
    await Navigator.push(context, MaterialPageRoute(builder: (_) => page));
    if (mounted) _load();
  }

  // ---------------------------------------------------------------- tampilan

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user!;
    final isOnline = user.isOnline;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Ojekin Driver'),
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
          HomeHero(
            dark: !isOnline,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${greeting()}, ${user.firstName} 👋', style: TextStyle(color: Colors.white.withValues(alpha: .9))),
              const SizedBox(height: 4),
              Row(children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(isOnline ? 'Kamu sedang online' : 'Kamu sedang offline',
                        style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: Colors.white)),
                    Text(isOnline ? 'Pesanan terdekat akan muncul di bawah.' : 'Nyalakan untuk mulai menerima pesanan.',
                        style: TextStyle(color: Colors.white.withValues(alpha: .88), fontSize: 13)),
                  ]),
                ),
                Transform.scale(
                  scale: 1.2,
                  child: Switch(
                    value: isOnline,
                    activeTrackColor: Colors.white.withValues(alpha: .35),
                    onChanged: toggling || !user.isActive ? null : _toggle,
                  ),
                ),
              ]),
              const SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 6, children: [
                if (user.vehiclePlate != null) Plate(user.vehiclePlate!),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                  decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(99)),
                  child: Text(rating.count == 0 ? 'Belum ada rating' : '★ ${rating.label} · ${rating.count} penilaian',
                      style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12)),
                ),
              ]),
            ]),
          ),
          const SizedBox(height: 14),

          WalletHomeCard(balance: balance, driver: true, onTap: () => _open(const WalletScreen())),
          const SizedBox(height: 14),

          if (user.isPending) ...[
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                  color: const Color(0xFFFFF6E0), borderRadius: BorderRadius.circular(14), border: Border.all(color: const Color(0xFFF3D38B))),
              child: const Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('🛂 Akunmu sedang diverifikasi admin.', style: TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF5C3B00))),
                Text('Kamu bisa online dan menerima pesanan setelah disetujui. Tarik ke bawah untuk memuat ulang.',
                    style: TextStyle(color: Color(0xFF5C3B00), fontSize: 13)),
              ]),
            ),
            const SizedBox(height: 14),
          ],

          if (error != null) ...[
            Text(error!, style: const TextStyle(color: OjColors.red)),
            const SizedBox(height: 14),
          ],

          if (activeRide != null) ...[
            ActiveRideCard(
              title: 'Pesanan #${activeRide!.id} sedang berjalan',
              status: activeRide!.statusLabel,
              subtitle: '${activeRide!.passenger?.name ?? ''} · '
                  '${activeRide!.status == 'accepted' ? activeRide!.pickup.label : activeRide!.dest.label}',
              cta: 'Buka peta',
              onTap: _openMap,
            ),
            const SizedBox(height: 14),
          ],

          HomeSection(
            title: 'Hari ini',
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              MiniStat(label: 'Pendapatan bersih', value: rupiah(todayEarnings), accent: true),
              const SizedBox(height: 10),
              Row(children: [
                Expanded(child: MiniStat(label: 'Perjalanan', value: '$todayTrips')),
                const SizedBox(width: 10),
                Expanded(child: MiniStat(label: 'Jarak', value: km(todayKm))),
              ]),
              const SizedBox(height: 10),
              Text('Minggu ini: ${rupiah(weekEarnings)} dari $weekTrips perjalanan',
                  style: const TextStyle(color: OjColors.muted, fontSize: 13)),
            ]),
          ),
          const SizedBox(height: 14),

          if (activeRide == null) ...[
            HomeSection(
              title: 'Pesanan masuk',
              action: 'Peta kerja',
              onAction: _openMap,
              child: !isOnline
                  ? const Text('Nyalakan status online untuk melihat pesanan masuk.', style: TextStyle(color: OjColors.muted))
                  : incoming.isEmpty && locationStale
                      ? LocationStaleNotice(simulation: user.simulation)
                      : incoming.isEmpty
                      ? const Row(children: [
                          SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.5)),
                          SizedBox(width: 10),
                          Expanded(child: Text('Menunggu pesanan dalam radius 10 km…', style: TextStyle(color: OjColors.muted))),
                        ])
                      : Column(children: [for (final r in incoming) _incomingCard(r)]),
            ),
            const SizedBox(height: 14),
          ],

          HomeSection(
            title: 'Perjalanan terakhir',
            action: 'Riwayat',
            onAction: () => _open(const HistoryScreen()),
            child: loading
                ? const Padding(padding: EdgeInsets.all(12), child: Center(child: CircularProgressIndicator()))
                : recent.isEmpty
                    ? const Text('Belum ada perjalanan selesai.', style: TextStyle(color: OjColors.muted))
                    : Column(children: [
                        for (var i = 0; i < recent.length; i++)
                          Container(
                            padding: const EdgeInsets.symmetric(vertical: 10),
                            decoration: BoxDecoration(border: i == 0 ? null : const Border(top: BorderSide(color: OjColors.line))),
                            child: Row(children: [
                              const CircleAvatar(radius: 18, backgroundColor: OjColors.bg, child: Text('✅')),
                              const SizedBox(width: 12),
                              Expanded(
                                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                  Text.rich(TextSpan(children: [
                                    TextSpan(text: recent[i].passenger, style: const TextStyle(fontWeight: FontWeight.w700)),
                                    TextSpan(text: ' · ${recent[i].dest}'),
                                  ]), maxLines: 2, overflow: TextOverflow.ellipsis),
                                  Text('${recent[i].when}${recent[i].rating != null ? ' · ${'★' * recent[i].rating!}' : ''}',
                                      style: const TextStyle(color: OjColors.muted, fontSize: 12)),
                                ]),
                              ),
                              Text('+${rupiah(recent[i].price)}',
                                  style: const TextStyle(color: OjColors.greenDark, fontWeight: FontWeight.w800)),
                            ]),
                          ),
                      ]),
          ),
          const SizedBox(height: 14),
          OutlinedButton.icon(
            onPressed: _openMap,
            icon: const Icon(Icons.map_outlined),
            label: Text(user.simulation ? 'Buka peta kerja (GPS & mode simulasi)' : 'Buka peta kerja (GPS)'),
          ),
        ]),
      ),
    );
  }

  Widget _incomingCard(Ride r) => Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(border: Border.all(color: OjColors.line, width: 1.5), borderRadius: BorderRadius.circular(14)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (r.offerEndsAt != null) OfferCountdown(r.offerEndsAt!),
          Row(children: [
            Expanded(child: Text(r.passenger?.name ?? 'Penumpang', style: const TextStyle(fontWeight: FontWeight.w700))),
            Text(r.priceLabel, style: const TextStyle(fontWeight: FontWeight.w800, color: OjColors.greenDark, fontSize: 16)),
          ]),
          const SizedBox(height: 8),
          RouteLines(pickup: r.pickup.label, dest: r.dest.label),
          const SizedBox(height: 8),
          Row(children: [
            Expanded(
              child: Text(
                '${r.distanceToPickupKm != null ? '📍 ${km(r.distanceToPickupKm!)} darimu · ' : ''}${km(r.distanceKm)} perjalanan',
                style: const TextStyle(color: OjColors.muted, fontSize: 12.5),
              ),
            ),
            FilledButton(
              style: FilledButton.styleFrom(minimumSize: const Size(96, 40)),
              onPressed: acceptingId != null ? null : () => _accept(r),
              child: acceptingId == r.id
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                  : const Text('Terima'),
            ),
          ]),
        ]),
      );
}

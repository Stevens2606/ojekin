import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../config.dart';
import '../../models/models.dart';
import '../../services/location_service.dart';
import '../../services/route_service.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/map_widgets.dart';
import '../../widgets/profile_sheet.dart';
import '../account/history_screen.dart';
import '../account/profile_screen.dart';
import '../chat/chat_screen.dart';

class DriverHome extends StatefulWidget {
  const DriverHome({super.key});

  @override
  State<DriverHome> createState() => _DriverHomeState();
}

class _DriverHomeState extends State<DriverHome> {
  late final Session session = context.read<Session>();
  late final ApiClient api = session.api;
  late final RouteService routes = RouteService(api);
  late final LiveLeg leg = LiveLeg(routes);
  final MapController map = MapController();
  bool _mapReady = false;

  late bool online = session.user!.isOnline;
  bool simulate = false;

  /// Server mengizinkan akun ini memakai mode simulasi.
  bool get canSimulate => session.user?.simulation ?? false;
  bool toggling = false;
  late LatLng pos = LocationService.startPosition(session.user!.lat, session.user!.lng);

  /// true kalau [pos] berasal dari GPS / mode simulasi. Hanya itu yang dikirim ke server.
  bool live = false;

  Ride? activeRide;
  List<Ride> nearby = [];
  bool locationStale = false;
  List<LatLng> mainRoute = [];
  Eta? eta;
  int? acceptingId;
  bool advancing = false;

  // Chat dengan penumpang
  late final ChatWatcher chat = ChatWatcher(api, onChange: (n, from) {
    if (!mounted) return;
    setState(() => chatUnread = n);
    if (from != null) toast(context, '💬 Pesan baru dari $from');
  });
  int chatUnread = 0;
  static const _quickReplies = [
    'Saya sudah di titik jemput',
    'Saya sedang menuju lokasimu',
    'Mohon tunggu sebentar, jalan macet',
    'Saya pakai jaket hijau Ojekin',
  ];

  Timer? _poll;
  Timer? _waitTick;
  DateTime? _waitDeadline;
  bool arriving = false;
  StreamSubscription<LatLng>? _gpsSub;
  DateTime _lastSent = DateTime.fromMillisecondsSinceEpoch(0);

  @override
  void initState() {
    super.initState();
    _poll = Timer.periodic(AppConfig.pollInterval, (_) {
      _loadFeed();
      _heartbeat();
    });
    _loadFeed(fit: true);
    if (online) _startGps();
  }

  @override
  void dispose() {
    _poll?.cancel();
    _waitTick?.cancel();
    _gpsSub?.cancel();
    chat.stop();
    super.dispose();
  }

  // ---------------------------------------------------------------- lokasi

  Future<void> _startGps() async {
    if (simulate || _gpsSub != null) return;
    try {
      final stream = await LocationService.stream();
      _gpsSub = stream.listen((p) => simulate ? null : _moveTo(p), onError: (e) {
        if (mounted) toast(context, 'GPS: $e', error: true);
      });
      final first = await LocationService.current();
      if (!simulate) _moveTo(first, force: true);
    } catch (e) {
      if (mounted && !simulate) toast(context, canSimulate ? '$e Nyalakan "Mode simulasi" untuk tes tanpa GPS.' : '$e', error: true);
    }
  }

  void _stopGps() {
    _gpsSub?.cancel();
    _gpsSub = null;
  }

  /// Pindahkan posisi motor & kirim ke server (maks. tiap 5 detik, kecuali dipaksa).
  Future<void> _moveTo(LatLng p, {bool force = false}) async {
    if (!mounted) return;
    setState(() {
      pos = p;
      live = true;
    });
    _updateEta();
    final now = DateTime.now();
    if (!force && now.difference(_lastSent) < AppConfig.locationInterval) return;
    _lastSent = now;
    try {
      await api.post('/driver/lokasi', {'lat': p.latitude, 'lng': p.longitude});
    } catch (_) {
      // dicoba lagi pada pergerakan berikutnya
    }
  }

  void _heartbeat() {
    if (!live || !(online || activeRide != null)) return;
    if (DateTime.now().difference(_lastSent) >= AppConfig.locationHeartbeat) _moveTo(pos, force: true);
  }

  /// Pastikan server tahu posisi terbaru sebelum aksi yang dicek jaraknya.
  Future<void> _syncPosition() async {
    if (live) await _moveTo(pos, force: true);
  }

  Future<void> _toggleOnline(bool value) async {
    setState(() => toggling = true);
    try {
      final res = await api.post('/driver/status', {'online': value});
      if (!mounted) return;
      setState(() => online = res['is_online'] == true);
      if (online) {
        _startGps();
        toast(context, 'Kamu online. Pesanan terdekat akan muncul di sini.');
      } else {
        _stopGps();
        setState(() {
          nearby = [];
          live = simulate; // posisi lama jangan dikirim saat online lagi
        });
      }
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => toggling = false);
    }
  }

  void _setSimulate(bool v) {
    setState(() {
      simulate = v;
      live = false; // setelah simulasi dimatikan, tunggu GPS asli lagi
    });
    if (v) {
      _stopGps();
      _moveTo(pos, force: true);
      toast(context, 'Mode simulasi: ketuk peta untuk menggeser posisimu.');
    } else if (online) {
      _startGps();
    }
  }

  // ---------------------------------------------------------------- pesanan

  Future<void> _loadFeed({bool fit = false}) async {
    try {
      final res = await api.get('/driver/pesanan');
      if (!mounted) return;
      final act = res['active'] is Map ? Ride.fromJson(Map<String, dynamic>.from(res['active'])) : null;
      final list = (res['nearby'] as List? ?? []).map((e) => Ride.fromJson(Map<String, dynamic>.from(e))).toList();
      _setActive(act, fit: fit);
      setState(() {
        nearby = list;
        locationStale = res['location_stale'] == true;
      });
    } catch (_) {
      // koneksi putus sebentar
    }
  }

  void _setActive(Ride? r, {bool fit = false, bool silent = false}) {
    final prev = activeRide;
    if (prev != null && r == null && !silent) {
      toast(context, 'Pesanan #${prev.id} sudah tidak aktif.');
    }
    setState(() => activeRide = r);
    _syncWait(r);
    if (r == null) {
      chat.stop();
      chatUnread = 0;
      leg.clear();
      setState(() {
        mainRoute = [];
        eta = null;
      });
      return;
    }
    chat.watch(r.id, r.passenger?.name);
    if (prev?.id != r.id) {
      routes.route(r.pickup.point, r.dest.point).then((info) {
        if (mounted && activeRide?.id == r.id) setState(() => mainRoute = info?.coords ?? [r.pickup.point, r.dest.point]);
      });
    }
    _updateEta();
    if (fit || prev?.id != r.id || prev?.status != r.status) _fit();
  }

  Future<void> _updateEta() async {
    final r = activeRide;
    final p = pos;
    if (r == null) return;
    final toPickup = r.status == 'accepted';
    final e = await leg.update(p, toPickup ? r.pickup.point : r.dest.point);
    if (mounted && activeRide?.id == r.id && activeRide?.status == r.status) setState(() => eta = e);
  }

  Future<void> _accept(Ride r) async {
    setState(() => acceptingId = r.id);
    try {
      await _syncPosition();
      final res = await api.post('/driver/pesanan/${r.id}/terima');
      if (!mounted) return;
      _setActive(Ride.fromJson(Map<String, dynamic>.from(res['active'])), fit: true);
      setState(() => nearby = []);
      toast(context, 'Pesanan diterima! Segera ke titik jemput 🏍️');
    } catch (e) {
      if (mounted) {
        toast(context, errorText(e), error: true);
        _loadFeed();
      }
    } finally {
      if (mounted) setState(() => acceptingId = null);
    }
  }

  Future<void> _advance() async {
    final r = activeRide;
    if (r == null) return;
    final action = r.status == 'accepted' ? 'jemput' : 'selesai';
    setState(() => advancing = true);
    try {
      await _syncPosition();
      final res = await api.post('/driver/pesanan/${r.id}/$action');
      if (!mounted) return;
      final updated = Ride.fromJson(Map<String, dynamic>.from(res['active']));
      if (updated.status == 'completed') {
        toast(context, updated.paidByWallet
            ? 'Perjalanan selesai. ${updated.driverEarningLabel} masuk ke saldo OjekinPay-mu 🎉'
            : 'Perjalanan selesai. Terima tunai ${updated.priceLabel} dari penumpang 🎉');
        _setActive(null, silent: true);
        _loadFeed();
      } else {
        leg.clear();
        _setActive(updated);
        toast(context, 'Penumpang dijemput. Antar ke tujuan, ya!');
      }
    } catch (e) {
      if (mounted) {
        toast(context, errorText(e), error: true);
        _loadFeed();
      }
    } finally {
      if (mounted) setState(() => advancing = false);
    }
  }

  // ---------------------------------------------------------------- sampai & tunggu penumpang

  void _syncWait(Ride? r) {
    if (r == null || r.status != 'accepted' || !r.arrived) {
      _waitTick?.cancel();
      _waitTick = null;
      _waitDeadline = null;
      return;
    }
    _waitDeadline = DateTime.now().add(Duration(seconds: r.waitSecondsLeft ?? 0));
    _waitTick ??= Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  int get _waitLeft => _waitDeadline == null ? 0 : _waitDeadline!.difference(DateTime.now()).inSeconds.clamp(0, 3600);

  Future<void> _arrive() async {
    final r = activeRide;
    if (r == null) return;
    setState(() => arriving = true);
    try {
      await _syncPosition();
      final res = await api.post('/driver/pesanan/${r.id}/tiba');
      if (!mounted) return;
      _setActive(Ride.fromJson(Map<String, dynamic>.from(res['active'])));
      toast(context, 'Penumpang diberi tahu kamu sudah tiba 📍');
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => arriving = false);
    }
  }

  Future<void> _noShow() async {
    final r = activeRide;
    if (r == null) return;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Penumpang tidak datang?'),
        content: const Text('Pesanan akan dibatalkan dan penumpang dikenai biaya pembatalan.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Tunggu lagi')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Ya, batalkan', style: TextStyle(color: OjColors.red)),
          ),
        ],
      ),
    );
    if (ok != true) return;
    setState(() => arriving = true);
    try {
      final res = await api.post('/driver/pesanan/${r.id}/batal');
      if (!mounted) return;
      toast(context, (res['message'] as String?) ?? 'Pesanan dibatalkan.');
      _setActive(null, silent: true);
      _loadFeed();
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => arriving = false);
    }
  }

  Widget _waitSection(Ride r) {
    if (!r.arrived) {
      return OutlinedButton.icon(
        style: OutlinedButton.styleFrom(
          foregroundColor: OjColors.greenDark,
          side: const BorderSide(color: OjColors.green, width: 1.5),
        ),
        onPressed: arriving ? null : _arrive,
        icon: const Icon(Icons.place_outlined),
        label: const Text('Saya sudah sampai di titik jemput'),
      );
    }
    final left = _waitLeft;
    final mm = (left ~/ 60).toString().padLeft(2, '0');
    final ss = (left % 60).toString().padLeft(2, '0');
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: const Color(0xFFFFF6E0),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: const Color(0xFFF3D38B)),
        ),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Menunggu penumpang', style: TextStyle(fontWeight: FontWeight.w800, color: Color(0xFF5C3B00))),
              Text(left > 0 ? 'Penumpang sudah diberi tahu kamu tiba.' : 'Waktu tunggu habis. Kamu boleh membatalkan tanpa sanksi.',
                  style: const TextStyle(fontSize: 12.5, color: Color(0xFF5C3B00))),
            ]),
          ),
          Text('$mm:$ss',
              style: TextStyle(
                fontSize: 24,
                fontWeight: FontWeight.w800,
                fontFeatures: const [FontFeature.tabularFigures()],
                color: left > 0 ? const Color(0xFF5C3B00) : OjColors.red,
              )),
        ]),
      ),
      const SizedBox(height: 8),
      OutlinedButton(
        style: OutlinedButton.styleFrom(foregroundColor: OjColors.red, side: const BorderSide(color: OjColors.red)),
        onPressed: left > 0 || arriving ? null : _noShow,
        child: const Text('Batalkan: penumpang tidak datang'),
      ),
    ]);
  }

  // ---------------------------------------------------------------- peta

  void _fit() {
    if (!_mapReady) return;
    final r = activeRide;
    final pts = <LatLng>[
      pos,
      if (r != null) ...[r.pickup.point, r.dest.point, ...mainRoute, ...leg.remaining],
      if (r == null) ...nearby.take(5).map((n) => n.pickup.point),
    ];
    if (pts.isEmpty) return;
    if (pts.length == 1) {
      map.move(pts.first, 16);
      return;
    }
    map.fitCamera(CameraFit.bounds(
      bounds: LatLngBounds.fromPoints(pts),
      padding: const EdgeInsets.fromLTRB(50, 60, 70, 40),
      maxZoom: 17,
    ));
  }

  void _zoomTo(LatLng? p) {
    if (p != null && _mapReady) map.move(p, 17);
  }

  // ---------------------------------------------------------------- tampilan

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user!;
    final r = activeRide;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Ojekin Driver'),
        actions: [
          IconButton(
            tooltip: 'Riwayat',
            icon: const Icon(Icons.history),
            onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const HistoryScreen())),
          ),
          Padding(
            padding: const EdgeInsets.only(right: 10),
            child: InkWell(
              customBorder: const CircleBorder(),
              onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ProfileScreen())),
              child: Avatar(user.initials, size: 34, inverted: true),
            ),
          ),
        ],
      ),
      body: Column(children: [
        Expanded(
          child: Stack(children: [
            FlutterMap(
              mapController: map,
              options: MapOptions(
                initialCenter: pos,
                initialZoom: 15,
                interactionOptions: const InteractionOptions(flags: InteractiveFlag.all & ~InteractiveFlag.rotate),
                onMapReady: () {
                  _mapReady = true;
                  _fit();
                },
                onTap: (_, p) {
                  if (simulate) _moveTo(p, force: true);
                },
              ),
              children: [
                ...baseLayers(),
                PolylineLayer(polylines: [
                  if (mainRoute.length > 1 && r?.status != 'picked_up') routeLine(mainRoute, dashed: mainRoute.length == 2),
                  if (leg.remaining.length > 1)
                    routeLine(leg.remaining, color: r?.status == 'accepted' ? OjColors.blue : OjColors.green),
                ]),
                MarkerLayer(markers: [
                  if (r != null) pinMarker(r.pickup.point, pickup: true),
                  if (r != null) pinMarker(r.dest.point, pickup: false),
                  if (r == null)
                    for (final n in nearby)
                      Marker(
                        point: n.pickup.point,
                        width: 30,
                        height: 30,
                        child: GestureDetector(
                          onTap: () => _zoomTo(n.pickup.point),
                          child: const Icon(Icons.person_pin_circle, color: OjColors.amber, size: 30),
                        ),
                      ),
                  bikeMarker(pos, me: true),
                ]),
                attribution(),
              ],
            ),
            if (simulate)
              Positioned(
                top: 10,
                left: 60,
                right: 60,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                  decoration: BoxDecoration(color: OjColors.amber, borderRadius: BorderRadius.circular(99)),
                  child: const Text('Mode simulasi: ketuk peta untuk menggeser posisimu',
                      textAlign: TextAlign.center, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
                ),
              ),
            Positioned(
              right: 12,
              top: simulate ? 50 : 12,
              child: Column(children: [
                MapButton(tooltip: 'Ke posisi saya', onTap: () => _zoomTo(pos), child: const Icon(Icons.my_location, color: OjColors.blue)),
                if (r != null) ...[
                  MapButton(tooltip: 'Zoom ke jemput', onTap: () => _zoomTo(r.pickup.point), child: dot(OjColors.green)),
                  MapButton(tooltip: 'Zoom ke tujuan', onTap: () => _zoomTo(r.dest.point), child: dot(OjColors.red, square: true)),
                  MapButton(tooltip: 'Lihat seluruh rute', onTap: _fit, child: const Icon(Icons.fit_screen, color: OjColors.greenDark)),
                ],
              ]),
            ),
          ]),
        ),
        ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * .55),
          child: SheetCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              _statusHeader(user),
              const Divider(height: 20),
              if (r != null) _activePanel(r) else _nearbyPanel(),
            ]),
          ),
        ),
      ]),
    );
  }

  Future<void> _openChat(int rideId, String name) async {
    chat.paused = true;
    await Navigator.push(context, MaterialPageRoute(
      builder: (_) => ChatScreen(api: api, rideId: rideId, otherName: name, quickReplies: _quickReplies),
    ));
    chat.paused = false;
    chat.markRead();
  }

  Widget _statusHeader(AppUser user) => Column(children: [
        Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Wrap(spacing: 6, runSpacing: 4, crossAxisAlignment: WrapCrossAlignment.center, children: [
                Text(user.name, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
                if (user.vehiclePlate != null) Plate(user.vehiclePlate!),
                RatingBadge(avg: user.rating?.avg, count: user.rating?.count ?? 0),
              ]),
              const SizedBox(height: 2),
              Text(online ? 'Online — siap menerima pesanan' : 'Offline',
                  style: TextStyle(color: online ? OjColors.green : OjColors.muted, fontWeight: FontWeight.w600)),
            ]),
          ),
          Switch(
            value: online,
            activeTrackColor: OjColors.green,
            onChanged: toggling ? null : _toggleOnline,
          ),
        ]),
        if (user.simulation)
          CheckboxListTile(
          value: simulate,
          onChanged: (v) => _setSimulate(v ?? false),
          contentPadding: EdgeInsets.zero,
          dense: true,
          controlAffinity: ListTileControlAffinity.leading,
          title: const Text('Mode simulasi (geser posisi dengan mengetuk peta, untuk tes tanpa jalan sungguhan)'),
        ),
      ]);

  Widget _nearbyPanel() {
    if (!online) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 16),
        child: Text('Nyalakan saklar Online untuk mulai menerima pesanan.',
            textAlign: TextAlign.center, style: TextStyle(color: OjColors.muted)),
      );
    }
    if (nearby.isEmpty && locationStale) return LocationStaleNotice(simulation: canSimulate);
    if (nearby.isEmpty) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 16),
        child: Column(children: [
          SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5)),
          SizedBox(height: 10),
          Text('Menunggu pesanan dalam radius 10 km…', style: TextStyle(color: OjColors.muted)),
        ]),
      );
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text('Pesanan terdekat (${nearby.length})', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
      const SizedBox(height: 8),
      for (final n in nearby)
        Padding(
          padding: const EdgeInsets.only(bottom: 10),
          child: Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (n.offerEndsAt != null) OfferCountdown(n.offerEndsAt!),
                Row(children: [
                  Flexible(child: Text(n.passenger?.name ?? 'Penumpang', style: const TextStyle(fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis)),
                  const SizedBox(width: 6),
                  PayTag(n.paidByWallet),
                  const Spacer(),
                  Text(n.priceLabel, style: const TextStyle(fontWeight: FontWeight.w800, color: OjColors.greenDark, fontSize: 16)),
                ]),
                const SizedBox(height: 6),
                RouteLines(pickup: n.pickup.label, dest: n.dest.label),
                const SizedBox(height: 6),
                Text(
                  '${n.distanceToPickupKm != null ? '${km(n.distanceToPickupKm!)} ke titik jemput · ' : ''}${km(n.distanceKm)} perjalanan',
                  style: const TextStyle(color: OjColors.muted, fontSize: 12.5),
                ),
                const SizedBox(height: 8),
                FilledButton(
                  style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(44)),
                  onPressed: acceptingId != null ? null : () => _accept(n),
                  child: acceptingId == n.id
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                      : const Text('Terima'),
                ),
              ]),
            ),
          ),
        ),
    ]);
  }

  Widget _activePanel(Ride r) {
    final p = r.passenger;
    final toPickup = r.status == 'accepted';
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Text('Pesanan #${r.id}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const Spacer(),
        StatusPill(r.status, r.statusLabel),
      ]),
      const SizedBox(height: 10),
      if (!(toPickup && r.arrived)) EtaBox(eta: eta, toPickup: toPickup, forDriver: true),
      const SizedBox(height: 10),
      if (p != null)
        Card(
          child: InkWell(
            borderRadius: BorderRadius.circular(16),
            onTap: () => showProfileSheet(context, api, p.id),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Row(children: [
                const CircleAvatar(radius: 22, backgroundColor: OjColors.greenSoft, child: Text('🧍', style: TextStyle(fontSize: 20))),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(p.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                    const Text('Profil ›', style: TextStyle(color: OjColors.green, fontWeight: FontWeight.w700, fontSize: 12.5)),
                  ]),
                ),
                if (p.phone != null)
                  IconButton.filledTonal(
                    tooltip: 'Telepon penumpang',
                    onPressed: () => callPhone(context, p.phone),
                    icon: const Icon(Icons.call),
                  ),
              ]),
            ),
          ),
        ),
      if (p != null) ...[
        const SizedBox(height: 8),
        ChatButton(name: p.name, unread: chatUnread, onTap: () => _openChat(r.id, p.name)),
      ],
      const SizedBox(height: 10),
      RouteLines(pickup: r.pickup.label, dest: r.dest.label),
      const SizedBox(height: 10),
      PriceBox(distanceKm: r.distanceKm, priceLabel: r.priceLabel, caption: r.paidByWallet ? 'Dibayar OjekinPay' : 'Terima tunai'),
      const SizedBox(height: 8),
      Text(
          toPickup
              ? (r.arrived ? '💡 Tekan "Penumpang sudah dijemput" setelah penumpang naik.' : '💡 Menuju titik jemput (penanda hijau). Tekan "sudah sampai" begitu tiba.')
              : (r.paidByWallet
                  ? '💡 Antar ke tujuan (penanda merah). Sudah dibayar lewat OjekinPay, jangan tagih tunai.'
                  : '💡 Antar ke tujuan (penanda merah). Tagih tunai ${r.priceLabel} saat tiba.'),
          style: const TextStyle(color: OjColors.muted, fontSize: 12.5)),
      const SizedBox(height: 10),
      if (toPickup) ...[_waitSection(r), const SizedBox(height: 8)],
      FilledButton.icon(
        onPressed: advancing ? null : _advance,
        icon: Icon(toPickup ? Icons.check_circle_outline : Icons.flag_outlined),
        label: Text(toPickup ? 'Penumpang sudah dijemput' : 'Selesaikan perjalanan'),
      ),
    ]);
  }
}

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../config.dart';
import '../../models/models.dart';
import '../../services/geocode_service.dart';
import '../../services/location_service.dart';
import '../../services/route_service.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/map_widgets.dart';
import '../../widgets/profile_sheet.dart';
import '../account/history_screen.dart';
import '../account/profile_screen.dart';
import 'rating_form.dart';

enum PointType { pickup, dest }

class PassengerHome extends StatefulWidget {
  const PassengerHome({super.key});

  @override
  State<PassengerHome> createState() => _PassengerHomeState();
}

class _PassengerHomeState extends State<PassengerHome> {
  late final ApiClient api = context.read<Session>().api;
  late final RouteService routes = RouteService(api);
  late final LiveLeg leg = LiveLeg(routes);
  final MapController map = MapController();
  bool _mapReady = false;

  // Tahap 1: pilih titik
  Place? pickup;
  Place? dest;
  PointType active = PointType.pickup;
  final _pickupCtrl = TextEditingController();
  final _destCtrl = TextEditingController();
  final _pickupFocus = FocusNode();
  final _destFocus = FocusNode();
  List<Place> suggestions = [];
  Timer? _searchDebounce;
  Quote? quote;
  bool quoting = false;
  int _quoteSeq = 0;
  List<LatLng> mainRoute = [];
  bool ordering = false;

  // Tahap 2: pesanan berjalan
  Ride? ride;
  Timer? _poll;
  Eta? eta;
  bool _arrivedNotified = false;

  static const _fallbackCenter = LatLng(-6.1754, 106.8272); // Monas

  @override
  void initState() {
    super.initState();
    _pickupFocus.addListener(() {
      if (_pickupFocus.hasFocus) setState(() => active = PointType.pickup);
    });
    _destFocus.addListener(() {
      if (_destFocus.hasFocus) setState(() => active = PointType.dest);
    });
    _loadCurrent();
  }

  @override
  void dispose() {
    _poll?.cancel();
    _searchDebounce?.cancel();
    _pickupCtrl.dispose();
    _destCtrl.dispose();
    _pickupFocus.dispose();
    _destFocus.dispose();
    super.dispose();
  }

  // ---------------------------------------------------------------- data

  Future<void> _loadCurrent() async {
    try {
      final res = await api.get('/penumpang/pesanan-aktif');
      if (!mounted) return;
      if (res['ride'] is Map) {
        _showRide(Ride.fromJson(Map<String, dynamic>.from(res['ride'])), fit: true);
        return;
      }
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    }
    _useGps(silent: true);
  }

  Future<void> _useGps({bool silent = false}) async {
    try {
      final p = await LocationService.current();
      if (!mounted || ride != null) return;
      await _setPoint(PointType.pickup, p);
    } catch (e) {
      if (!silent && mounted) toast(context, e.toString(), error: true);
    }
  }

  Future<void> _setPoint(PointType type, LatLng p, {String? address}) async {
    if (ride != null) return;
    final place = Place(p, address);
    setState(() {
      if (type == PointType.pickup) {
        pickup = place;
        _pickupCtrl.text = address ?? 'Mencari alamat…';
      } else {
        dest = place;
        _destCtrl.text = address ?? 'Mencari alamat…';
      }
      suggestions = [];
      // Setelah jemput terisi, lanjut ke tujuan
      if (type == PointType.pickup && dest == null) active = PointType.dest;
    });
    FocusScope.of(context).unfocus();
    _fit();
    _requestQuote();

    if (address == null) {
      final addr = await GeocodeService.reverse(p);
      if (!mounted) return;
      final current = type == PointType.pickup ? pickup : dest;
      if (current?.point == p) {
        setState(() {
          final filled = Place(p, addr);
          if (type == PointType.pickup) {
            pickup = filled;
            _pickupCtrl.text = filled.label;
          } else {
            dest = filled;
            _destCtrl.text = filled.label;
          }
        });
      }
    }
  }

  void _onSearch(String q) {
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 600), () async {
      final near = pickup?.point ?? (_mapReady ? map.camera.center : null);
      final res = await GeocodeService.search(q, near: near);
      if (mounted) setState(() => suggestions = res);
    });
  }

  Future<void> _requestQuote() async {
    if (pickup == null || dest == null) {
      setState(() {
        quote = null;
        mainRoute = [];
      });
      return;
    }
    final seq = ++_quoteSeq;
    setState(() {
      quoting = true;
      mainRoute = [pickup!.point, dest!.point];
    });
    try {
      final res = await api.post('/penumpang/estimasi', _coords());
      if (!mounted || seq != _quoteSeq) return;
      final q = Quote.fromJson(res);
      setState(() {
        quote = q;
        if (q.route != null) mainRoute = q.route!;
      });
      _fit();
    } catch (e) {
      if (mounted && seq == _quoteSeq) {
        setState(() => quote = null);
        toast(context, errorText(e), error: true);
      }
    } finally {
      if (mounted && seq == _quoteSeq) setState(() => quoting = false);
    }
  }

  Map<String, dynamic> _coords() => {
        'pickup_lat': pickup!.point.latitude,
        'pickup_lng': pickup!.point.longitude,
        'dest_lat': dest!.point.latitude,
        'dest_lng': dest!.point.longitude,
        'pickup_address': pickup!.address,
        'dest_address': dest!.address,
      };

  void _swap() {
    if (ride != null) return;
    setState(() {
      final a = pickup;
      pickup = dest;
      dest = a;
      _pickupCtrl.text = pickup?.label ?? '';
      _destCtrl.text = dest?.label ?? '';
    });
    _requestQuote();
  }

  Future<void> _order() async {
    if (pickup == null || dest == null || quote == null) return;
    setState(() => ordering = true);
    try {
      final res = await api.post('/penumpang/pesan', _coords());
      if (!mounted) return;
      _showRide(Ride.fromJson(Map<String, dynamic>.from(res['ride'])));
      toast(context, 'Pesanan dibuat, mencari driver terdekat…');
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    } finally {
      if (mounted) setState(() => ordering = false);
    }
  }

  Future<void> _cancel() async {
    final r = ride;
    if (r == null) return;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Batalkan pesanan?'),
        content: const Text('Driver yang sudah menerima pesanan akan diberi tahu.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Tidak')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Ya, batalkan', style: TextStyle(color: OjColors.red)),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final res = await api.post('/penumpang/pesanan/${r.id}/batal');
      if (!mounted) return;
      _showRide(Ride.fromJson(Map<String, dynamic>.from(res['ride'])));
      toast(context, 'Pesanan dibatalkan.');
    } catch (e) {
      if (mounted) toast(context, errorText(e), error: true);
    }
  }

  // ---------------------------------------------------------------- pesanan berjalan

  void _showRide(Ride r, {bool fit = false}) {
    final prev = ride;
    setState(() {
      ride = r;
      pickup = r.pickup;
      dest = r.dest;
      suggestions = [];
    });

    // Rute utama jemput -> tujuan (sekali per pesanan)
    if (prev?.id != r.id) {
      routes.route(r.pickup.point, r.dest.point).then((info) {
        if (mounted && ride?.id == r.id) {
          setState(() => mainRoute = info?.coords ?? [r.pickup.point, r.dest.point]);
        }
      });
      _arrivedNotified = false;
    }

    if (prev != null && prev.id == r.id && prev.status != r.status) _notifyStatus(r);
    _updateEta(r);

    if (r.isActive) {
      _poll ??= Timer.periodic(AppConfig.pollInterval, (_) => _pollRide());
    } else {
      _poll?.cancel();
      _poll = null;
    }
    if (fit || prev?.status != r.status) _fit();
  }

  void _notifyStatus(Ride r) {
    final msg = switch (r.status) {
      'accepted' => 'Driver ditemukan! 🏍️ ${r.driver?.name ?? ''} sedang menuju lokasimu.',
      'picked_up' => 'Selamat jalan! Kamu sedang diantar ke tujuan.',
      'completed' => 'Sudah sampai. Terima kasih sudah naik Ojekin! 🎉',
      'cancelled' => 'Pesanan dibatalkan.',
      _ => null,
    };
    if (msg != null) toast(context, msg);
  }

  Future<void> _pollRide() async {
    final r = ride;
    if (r == null) return;
    try {
      final res = await api.get('/penumpang/pesanan-aktif', query: {'last_id': r.id});
      if (!mounted || ride?.id != r.id) return;
      if (res['ride'] is Map) _showRide(Ride.fromJson(Map<String, dynamic>.from(res['ride'])));
    } catch (_) {
      // Koneksi putus sebentar: coba lagi di polling berikutnya
    }
  }

  Future<void> _updateEta(Ride r) async {
    final d = r.driver?.position;
    final toPickup = r.status == 'accepted';
    if (d == null || !(toPickup || r.status == 'picked_up')) {
      leg.clear();
      if (eta != null) setState(() => eta = null);
      return;
    }
    final e = await leg.update(d, toPickup ? r.pickup.point : r.dest.point);
    if (!mounted || ride?.id != r.id || ride?.status != r.status) return;
    setState(() => eta = e);
    if (toPickup && e != null && e.arrived && !_arrivedNotified) {
      _arrivedNotified = true;
      toast(context, 'Driver sudah sampai di titik jemput! 📍');
    }
  }

  void _resetOrder() {
    _poll?.cancel();
    _poll = null;
    leg.clear();
    setState(() {
      ride = null;
      eta = null;
      dest = null;
      quote = null;
      mainRoute = [];
      _destCtrl.clear();
      active = PointType.dest;
    });
    if (pickup != null) _pickupCtrl.text = pickup!.label;
  }

  // ---------------------------------------------------------------- peta

  List<LatLng> get _allPoints => [
        if (pickup != null) pickup!.point,
        if (dest != null) dest!.point,
        if (ride?.driver?.position != null && (ride!.status == 'accepted' || ride!.status == 'picked_up'))
          ride!.driver!.position!,
        ...mainRoute,
        ...leg.remaining,
      ];

  void _fit() {
    if (!_mapReady) return;
    final pts = _allPoints;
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
    if (p == null || !_mapReady) return;
    map.move(p, 17);
  }

  // ---------------------------------------------------------------- tampilan

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user!;
    final r = ride;
    final driverPos = r?.driver?.position;
    final showDriver = driverPos != null && (r!.status == 'accepted' || r.status == 'picked_up');
    final hideMainRoute = r?.status == 'picked_up'; // diganti sisa rute dari motor

    return Scaffold(
      appBar: AppBar(
        title: const Text('Ojekin'),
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
                initialCenter: _fallbackCenter,
                initialZoom: 15,
                interactionOptions: const InteractionOptions(flags: InteractiveFlag.all & ~InteractiveFlag.rotate),
                onMapReady: () {
                  _mapReady = true;
                  _fit();
                },
                onTap: (_, p) {
                  if (ride == null) _setPoint(active, p);
                },
              ),
              children: [
                ...baseLayers(),
                PolylineLayer(polylines: [
                  if (mainRoute.length > 1 && !hideMainRoute)
                    routeLine(mainRoute, dashed: mainRoute.length == 2),
                  if (leg.remaining.length > 1)
                    routeLine(leg.remaining, color: r?.status == 'accepted' ? OjColors.blue : OjColors.green),
                ]),
                MarkerLayer(markers: [
                  if (pickup != null) pinMarker(pickup!.point, pickup: true),
                  if (dest != null) pinMarker(dest!.point, pickup: false),
                  if (showDriver) bikeMarker(driverPos!),
                ]),
                attribution(),
              ],
            ),
            Positioned(
              right: 12,
              top: 12,
              child: Column(children: [
                if (ride == null)
                  MapButton(
                    tooltip: 'Pakai lokasi saya',
                    onTap: () => _useGps(),
                    child: const Icon(Icons.my_location, color: OjColors.blue),
                  ),
                if (pickup != null) MapButton(tooltip: 'Zoom ke jemput', onTap: () => _zoomTo(pickup?.point), child: dot(OjColors.green)),
                if (dest != null) MapButton(tooltip: 'Zoom ke tujuan', onTap: () => _zoomTo(dest?.point), child: dot(OjColors.red, square: true)),
                if (showDriver) MapButton(tooltip: 'Zoom ke driver', onTap: () => _zoomTo(driverPos), child: const Text('🏍️')),
                if (pickup != null && dest != null)
                  MapButton(tooltip: 'Lihat seluruh rute', onTap: _fit, child: const Icon(Icons.fit_screen, color: OjColors.greenDark)),
              ]),
            ),
          ]),
        ),
        ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * .55),
          child: SheetCard(child: r == null ? _orderPanel(user) : _ridePanel(r)),
        ),
      ]),
    );
  }

  Widget _orderPanel(AppUser user) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text('Mau ke mana, ${user.firstName}?', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
      const SizedBox(height: 12),
      Stack(children: [
        Column(children: [
          _pointField(PointType.pickup, _pickupCtrl, _pickupFocus, 'Titik jemput', 'Ketik alamat, ketuk peta, atau GPS'),
          const SizedBox(height: 8),
          _pointField(PointType.dest, _destCtrl, _destFocus, 'Tujuan', 'Mau diantar ke mana?'),
        ]),
        Positioned(
          right: 6,
          top: 0,
          bottom: 0,
          child: Center(
            child: IconButton.outlined(
              tooltip: 'Tukar jemput & tujuan',
              style: IconButton.styleFrom(backgroundColor: Colors.white, side: const BorderSide(color: OjColors.line, width: 1.5)),
              onPressed: pickup != null || dest != null ? _swap : null,
              icon: const Icon(Icons.swap_vert),
            ),
          ),
        ),
      ]),
      if (suggestions.isNotEmpty)
        Container(
          margin: const EdgeInsets.only(top: 6),
          decoration: BoxDecoration(border: Border.all(color: OjColors.line), borderRadius: BorderRadius.circular(12)),
          child: Column(
            children: suggestions
                .map((s) => ListTile(
                      dense: true,
                      leading: const Icon(Icons.place_outlined, color: OjColors.muted),
                      title: Text(s.label, maxLines: 2, overflow: TextOverflow.ellipsis),
                      onTap: () => _setPoint(active, s.point, address: s.address),
                    ))
                .toList(),
          ),
        ),
      const SizedBox(height: 8),
      Text(
        active == PointType.pickup ? '💡 Ketuk peta untuk menaruh titik jemput.' : '💡 Ketuk peta untuk menaruh titik tujuan.',
        style: const TextStyle(color: OjColors.muted, fontSize: 12.5),
      ),
      const SizedBox(height: 12),
      if (quoting && quote == null)
        const Padding(padding: EdgeInsets.all(8), child: Center(child: CircularProgressIndicator())),
      if (quote != null) _quoteCard(quote!),
      const SizedBox(height: 12),
      FilledButton(
        onPressed: quote == null || quoting || ordering ? null : _order,
        child: ordering
            ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
            : Text(quote == null ? 'Pesan Ojek' : 'Pesan Ojek · ${quote!.priceLabel}'),
      ),
    ]);
  }

  Widget _pointField(PointType type, TextEditingController c, FocusNode f, String label, String hint) {
    final isActive = active == type;
    return TextField(
      controller: c,
      focusNode: f,
      onChanged: _onSearch,
      onTap: () => setState(() => active = type),
      decoration: InputDecoration(
        labelText: label,
        hintText: hint,
        filled: true,
        fillColor: isActive ? OjColors.greenSoft : Colors.white,
        prefixIcon: Padding(
          padding: const EdgeInsets.all(14),
          child: dot(type == PointType.pickup ? OjColors.green : OjColors.red, square: type == PointType.dest),
        ),
        contentPadding: const EdgeInsets.fromLTRB(12, 14, 56, 14),
      ),
    );
  }

  Widget _quoteCard(Quote q) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: const Color(0xFFF4FBF7),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: OjColors.green, width: 1.5),
        ),
        child: Row(children: [
          Container(
            width: 44,
            height: 44,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12)),
            child: const Text('🏍️', style: TextStyle(fontSize: 22)),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Ojekin Ride', style: TextStyle(fontWeight: FontWeight.w700)),
              Text('${km(q.distanceKm)} ${q.byRoad ? 'lewat jalan' : 'perkiraan'} · ± ${q.durationMin} menit',
                  style: const TextStyle(color: OjColors.muted, fontSize: 12.5)),
            ]),
          ),
          Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Text(q.priceLabel, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18, color: OjColors.greenDark)),
            const Text('Bayar tunai', style: TextStyle(color: OjColors.muted, fontSize: 11)),
          ]),
        ]),
      );

  Widget _ridePanel(Ride r) {
    final d = r.driver;
    final canCancel = r.status == 'searching' || r.status == 'accepted';
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Text('Pesanan #${r.id}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const Spacer(),
        StatusPill(r.status, r.statusLabel),
      ]),
      const SizedBox(height: 14),
      if (r.status != 'cancelled') ...[RideSteps(r.status), const SizedBox(height: 12)],
      if (r.status == 'searching')
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(color: const Color(0xFFFFFAF0), borderRadius: BorderRadius.circular(12)),
          child: const Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.5, color: Color(0xFF8A5B00))),
            SizedBox(width: 10),
            Text('Mencari driver terdekat…', style: TextStyle(color: Color(0xFF8A5B00), fontWeight: FontWeight.w600)),
          ]),
        ),
      if ((r.status == 'accepted' || r.status == 'picked_up') && d?.position != null)
        EtaBox(eta: eta, toPickup: r.status == 'accepted'),
      if (d != null) ...[
        const SizedBox(height: 10),
        _driverCard(d),
      ],
      const SizedBox(height: 10),
      RouteLines(pickup: r.pickup.label, dest: r.dest.label),
      const SizedBox(height: 10),
      PriceBox(distanceKm: r.distanceKm, priceLabel: r.priceLabel),
      if (r.status == 'completed' && d != null) ...[
        const SizedBox(height: 12),
        RatingForm(
          api: api,
          ride: r,
          onRated: (updated) => _showRide(updated),
        ),
      ],
      const SizedBox(height: 12),
      if (canCancel)
        OutlinedButton(
          style: OutlinedButton.styleFrom(foregroundColor: OjColors.red, side: const BorderSide(color: OjColors.red)),
          onPressed: _cancel,
          child: const Text('Batalkan pesanan'),
        ),
      if (r.isFinished) FilledButton(onPressed: _resetOrder, child: const Text('Pesan lagi')),
    ]);
  }

  Widget _driverCard(RideDriver d) => Card(
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: () => showProfileSheet(context, api, d.id),
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Row(children: [
              const CircleAvatar(radius: 22, backgroundColor: OjColors.greenSoft, child: Text('🏍️', style: TextStyle(fontSize: 20))),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Flexible(child: Text(d.name, style: const TextStyle(fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis)),
                    const SizedBox(width: 6),
                    RatingBadge(avg: d.rating.avg, count: d.rating.count),
                  ]),
                  const SizedBox(height: 4),
                  Row(children: [
                    if (d.plate != null) Plate(d.plate!),
                    const SizedBox(width: 8),
                    const Text('Profil ›', style: TextStyle(color: OjColors.green, fontWeight: FontWeight.w700, fontSize: 12.5)),
                  ]),
                ]),
              ),
              if (d.phone != null)
                IconButton.filledTonal(
                  tooltip: 'Telepon driver',
                  onPressed: () => callPhone(context, d.phone),
                  icon: const Icon(Icons.call),
                ),
            ]),
          ),
        ),
      );
}

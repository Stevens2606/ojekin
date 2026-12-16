import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../models/models.dart';
import '../../state/session.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/profile_sheet.dart';

class HistoryScreen extends StatefulWidget {
  const HistoryScreen({super.key});

  @override
  State<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends State<HistoryScreen> {
  final List<Ride> rides = [];
  Map<String, dynamic>? summary;
  int? nextPage = 1;
  bool loading = false;
  String? error;
  final _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    _load();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 300) _load();
    });
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load({bool refresh = false}) async {
    if (loading || (!refresh && nextPage == null)) return;
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final page = refresh ? 1 : nextPage!;
      final res = await context.read<Session>().api.get('/riwayat', query: {'page': page});
      if (!mounted) return;
      setState(() {
        if (refresh) rides.clear();
        summary = Map<String, dynamic>.from(res['summary']);
        rides.addAll((res['rides'] as List).map((e) => Ride.fromJson(Map<String, dynamic>.from(e))));
        nextPage = res['next_page'] as int?;
      });
    } catch (e) {
      if (mounted) setState(() => error = errorText(e));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final isDriver = session.user!.isDriver;
    final s = summary;

    return Scaffold(
      appBar: AppBar(title: const Text('Riwayat perjalanan')),
      body: RefreshIndicator(
        onRefresh: () => _load(refresh: true),
        child: ListView(controller: _scroll, padding: const EdgeInsets.all(16), children: [
          if (s != null)
            Row(children: [
              _stat('Perjalanan selesai', '${s['total_trips']}'),
              const SizedBox(width: 8),
              _stat(isDriver ? 'Total pendapatan' : 'Total pengeluaran', rupiah(s['total_money'] as num)),
              if (isDriver) ...[
                const SizedBox(width: 8),
                _stat('Rating', RatingSummary.fromJson(s['rating'] is Map ? Map<String, dynamic>.from(s['rating']) : null).count == 0
                    ? '–'
                    : '★ ${RatingSummary.fromJson(Map<String, dynamic>.from(s['rating'])).label}'),
              ],
            ]),
          const SizedBox(height: 16),
          if (error != null) Text(error!, style: const TextStyle(color: OjColors.red)),
          if (!loading && rides.isEmpty && error == null)
            const Padding(
              padding: EdgeInsets.all(32),
              child: Text('Belum ada perjalanan.', textAlign: TextAlign.center, style: TextStyle(color: OjColors.muted)),
            ),
          for (final r in rides) _rideCard(r, isDriver),
          if (loading) const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator())),
        ]),
      ),
    );
  }

  Widget _stat(String label, String value) => Expanded(
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(14)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
            const SizedBox(height: 4),
            FittedBox(child: Text(value, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17))),
          ]),
        ),
      );

  Widget _rideCard(Ride r, bool isDriver) {
    final otherName = isDriver ? r.passenger?.name : r.driver?.name;
    final otherId = isDriver ? r.passenger?.id : r.driver?.id;
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Text(r.createdLabel ?? '#${r.id}', style: const TextStyle(color: OjColors.muted, fontSize: 12.5)),
              const Spacer(),
              StatusPill(r.status, r.statusLabel),
            ]),
            const SizedBox(height: 8),
            RouteLines(pickup: r.pickup.label, dest: r.dest.label),
            const SizedBox(height: 8),
            Row(children: [
              Text(isDriver ? 'Penumpang: ' : 'Driver: ', style: const TextStyle(color: OjColors.muted)),
              if (otherName != null && otherId != null)
                InkWell(
                  onTap: () => showProfileSheet(context, context.read<Session>().api, otherId),
                  child: Text(otherName,
                      style: const TextStyle(fontWeight: FontWeight.w700, color: OjColors.greenDark, decoration: TextDecoration.underline)),
                )
              else
                const Text('-'),
              const Spacer(),
              Text('${km(r.distanceKm)} · ', style: const TextStyle(color: OjColors.muted)),
              Text(r.priceLabel, style: const TextStyle(fontWeight: FontWeight.w800)),
            ]),
            if (r.rating != null) ...[
              const Divider(height: 18),
              Row(children: [Stars(r.rating!), if (r.review != null) const SizedBox(width: 8)]),
              if (r.review != null) Text('“${r.review}”', style: const TextStyle(fontStyle: FontStyle.italic)),
            ],
          ]),
        ),
      ),
    );
  }
}

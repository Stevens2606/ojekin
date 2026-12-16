import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../services/route_service.dart';
import '../theme.dart';

/// Lapisan ubin peta OpenStreetMap (wajib menyertakan atribusi).
List<Widget> baseLayers() => [
      TileLayer(
        urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        userAgentPackageName: 'com.ojekin.ojekin_mobile',
        maxZoom: 19,
      ),
    ];

Widget attribution() => const RichAttributionWidget(
      alignment: AttributionAlignment.bottomLeft,
      attributions: [TextSourceAttribution('OpenStreetMap contributors')],
    );

Marker pinMarker(LatLng p, {required bool pickup}) => Marker(
      point: p,
      width: 34,
      height: 44,
      alignment: Alignment.topCenter,
      child: Icon(Icons.location_on, size: 44, color: pickup ? OjColors.green : OjColors.red,
          shadows: const [Shadow(color: Color(0x55000000), blurRadius: 6)]),
    );

Marker bikeMarker(LatLng p, {bool me = false}) => Marker(
      point: p,
      width: 40,
      height: 40,
      child: Container(
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: Colors.white,
          shape: BoxShape.circle,
          border: Border.all(color: me ? OjColors.blue : OjColors.green, width: 2.5),
          boxShadow: const [BoxShadow(color: Color(0x44000000), blurRadius: 6)],
        ),
        child: const Text('🏍️', style: TextStyle(fontSize: 18)),
      ),
    );

/// Garis rute jalan (bertepi putih) atau garis lurus putus-putus.
Polyline routeLine(List<LatLng> pts, {Color color = OjColors.green, bool dashed = false}) => Polyline(
      points: pts,
      strokeWidth: dashed ? 4 : 5,
      color: color,
      borderColor: dashed ? Colors.transparent : Colors.white,
      borderStrokeWidth: dashed ? 0 : 3,
      pattern: dashed ? StrokePattern.dashed(segments: const [10, 8]) : const StrokePattern.solid(),
    );

/// Tombol bulat kecil di atas peta.
class MapButton extends StatelessWidget {
  const MapButton({super.key, required this.child, required this.onTap, this.tooltip});
  final Widget child;
  final VoidCallback onTap;
  final String? tooltip;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Material(
          color: Colors.white,
          shape: const CircleBorder(),
          elevation: 3,
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: onTap,
            child: Tooltip(
              message: tooltip ?? '',
              child: SizedBox(width: 44, height: 44, child: Center(child: child)),
            ),
          ),
        ),
      );
}

Widget dot(Color c, {bool square = false}) => Container(
      width: 14,
      height: 14,
      decoration: BoxDecoration(
        color: c,
        borderRadius: BorderRadius.circular(square ? 3 : 7),
        border: Border.all(color: Colors.white, width: 2),
        boxShadow: const [BoxShadow(color: Color(0x22000000), blurRadius: 2)],
      ),
    );

/// Kotak "Driver tiba ± 5 menit lagi".
class EtaBox extends StatelessWidget {
  const EtaBox({super.key, required this.eta, required this.toPickup, this.forDriver = false});
  final Eta? eta;
  final bool toPickup;
  final bool forDriver;

  @override
  Widget build(BuildContext context) {
    final blue = toPickup;
    final bg = blue ? const Color(0xFFEAF1FF) : const Color(0xFFE8F6EE);
    final fg = blue ? const Color(0xFF17357A) : OjColors.greenDark;
    final e = eta;

    String title;
    String sub;
    Widget badge;
    if (e == null) {
      title = 'Menghitung waktu tiba…';
      sub = '';
      badge = const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5));
    } else if (e.arrived) {
      title = toPickup
          ? (forDriver ? 'Kamu sudah di titik jemput' : 'Driver sudah sampai di titik jemput')
          : (forDriver ? 'Kamu sudah sampai di tujuan' : 'Sudah sampai di tujuan');
      sub = toPickup
          ? (forDriver ? 'Tekan "Penumpang sudah dijemput" setelah penumpang naik' : 'Silakan temui driver-mu 👋')
          : (forDriver ? 'Tekan "Selesaikan perjalanan"' : 'Menunggu driver menyelesaikan perjalanan');
      badge = Text(toPickup ? '📍' : '🏁', style: const TextStyle(fontSize: 24));
    } else {
      final at = TimeOfDay.fromDateTime(e.arriveAt).format(context);
      title = forDriver
          ? (toPickup ? 'Ke titik jemput ± ${e.minutes} menit' : 'Ke tujuan ± ${e.minutes} menit')
          : (toPickup ? 'Driver tiba ± ${e.minutes} menit lagi' : 'Sampai tujuan ± ${e.minutes} menit lagi');
      final km = e.km < 1 ? '${(e.km * 1000).round()} m' : '${e.km.toStringAsFixed(1).replaceAll('.', ',')} km';
      sub = '$km lagi · perkiraan ${toPickup ? 'dijemput' : 'tiba'} pukul $at${e.estimate ? ' (kasar)' : ''}';
      badge = Column(mainAxisSize: MainAxisSize.min, children: [
        Text('${e.minutes}', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: fg, height: 1)),
        Text('mnt', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: fg.withValues(alpha: .7))),
      ]);
    }

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
          color: bg, borderRadius: BorderRadius.circular(14), border: Border.all(color: fg.withValues(alpha: .18), width: 1.5)),
      child: Row(children: [
        Container(
          width: 54,
          height: 54,
          alignment: Alignment.center,
          decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(14),
              boxShadow: const [BoxShadow(color: Color(0x14000000), blurRadius: 4)]),
          child: badge,
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: TextStyle(fontWeight: FontWeight.w700, color: fg)),
            if (sub.isNotEmpty) Text(sub, style: TextStyle(fontSize: 12.5, color: fg.withValues(alpha: .85))),
          ]),
        ),
      ]),
    );
  }
}

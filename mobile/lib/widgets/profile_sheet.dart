import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../theme.dart';
import 'common.dart';

/// Jendela profil driver / penumpang (hanya untuk yang pernah satu perjalanan).
Future<void> showProfileSheet(BuildContext context, ApiClient api, int userId) {
  return showModalBottomSheet(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(22))),
    builder: (_) => DraggableScrollableSheet(
      expand: false,
      initialChildSize: .7,
      maxChildSize: .92,
      builder: (ctx, scroll) => FutureBuilder<Map<String, dynamic>>(
        future: api.get('/pengguna/$userId'),
        builder: (ctx, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snap.hasError) {
            return Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(errorText(snap.error!))));
          }
          final p = PublicProfile.fromJson(Map<String, dynamic>.from(snap.data!['profile']));
          return ListView(controller: scroll, padding: const EdgeInsets.all(16), children: [
            ProfileHeader(profile: p),
            const SizedBox(height: 12),
            ProfileStats(profile: p),
            if (p.isDriver) ...[
              const SizedBox(height: 16),
              ReviewSection(profile: p),
            ],
          ]);
        },
      ),
    ),
  );
}

class ProfileHeader extends StatelessWidget {
  const ProfileHeader({super.key, required this.profile, this.subtitle});
  final PublicProfile profile;
  final String? subtitle;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(18),
          gradient: const LinearGradient(
              colors: [OjColors.greenLight, OjColors.green, Color(0xFF065A30)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight),
        ),
        child: Row(children: [
          Avatar(profile.initials, size: 64, inverted: true),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(profile.name, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 20)),
              const SizedBox(height: 6),
              Wrap(spacing: 6, runSpacing: 4, crossAxisAlignment: WrapCrossAlignment.center, children: [
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                  decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(99)),
                  child: Text(profile.isDriver ? '🏍️ Driver' : '🧍 Penumpang',
                      style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12)),
                ),
                if (profile.vehiclePlate != null) Plate(profile.vehiclePlate!),
              ]),
              const SizedBox(height: 6),
              Text(subtitle ?? 'Bergabung sejak ${profile.memberSince ?? '-'}',
                  style: TextStyle(color: Colors.white.withValues(alpha: .85), fontSize: 12.5)),
            ]),
          ),
        ]),
      );
}

class ProfileStats extends StatelessWidget {
  const ProfileStats({super.key, required this.profile});
  final PublicProfile profile;

  @override
  Widget build(BuildContext context) {
    final p = profile;
    final items = p.isDriver
        ? [('Rating', p.rating == null || p.rating!.count == 0 ? '–' : '★ ${p.rating!.label}'), ('Perjalanan', '${p.completedTrips}'), ('Penilaian', '${p.rating?.count ?? 0}')]
        : [('Perjalanan', '${p.completedTrips}'), ('Rating diberikan', '${p.ratingsGiven}'), ('Dibatalkan', '${p.cancelledTrips}')];
    return Row(
      children: items
          .map((e) => Expanded(
                child: Container(
                  margin: const EdgeInsets.symmetric(horizontal: 4),
                  padding: const EdgeInsets.symmetric(vertical: 10),
                  decoration: BoxDecoration(color: OjColors.bg, borderRadius: BorderRadius.circular(12)),
                  child: Column(children: [
                    Text(e.$2, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
                    Text(e.$1, style: const TextStyle(color: OjColors.muted, fontSize: 12)),
                  ]),
                ),
              ))
          .toList(),
    );
  }
}

class ReviewSection extends StatelessWidget {
  const ReviewSection({super.key, required this.profile});
  final PublicProfile profile;

  @override
  Widget build(BuildContext context) {
    final p = profile;
    if (p.rating == null || p.rating!.count == 0) {
      return const Padding(
        padding: EdgeInsets.all(12),
        child: Text('Driver ini belum punya ulasan.', textAlign: TextAlign.center, style: TextStyle(color: OjColors.muted)),
      );
    }
    final sum = p.breakdown.values.fold<int>(0, (a, b) => a + b);
    final total = sum < 1 ? 1 : sum;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      for (final s in [5, 4, 3, 2, 1])
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 2),
          child: Row(children: [
            SizedBox(width: 28, child: Text('$s★', style: const TextStyle(fontSize: 12, color: OjColors.muted))),
            Expanded(
              child: ClipRRect(
                borderRadius: BorderRadius.circular(9),
                child: LinearProgressIndicator(
                  value: (p.breakdown[s] ?? 0) / total,
                  minHeight: 8,
                  color: OjColors.amber,
                  backgroundColor: const Color(0xFFEDF0EE),
                ),
              ),
            ),
            SizedBox(width: 26, child: Text('${p.breakdown[s] ?? 0}', textAlign: TextAlign.right, style: const TextStyle(fontSize: 12, color: OjColors.muted))),
          ]),
        ),
      const SizedBox(height: 12),
      const Text('Ulasan terbaru', style: TextStyle(fontWeight: FontWeight.w700)),
      for (final r in p.reviews)
        Container(
          padding: const EdgeInsets.symmetric(vertical: 10),
          decoration: const BoxDecoration(border: Border(top: BorderSide(color: OjColors.line))),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Text(r.by, style: const TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(width: 8),
              Stars(r.rating, size: 14),
              const Spacer(),
              Text(r.date ?? '', style: const TextStyle(color: OjColors.muted, fontSize: 12)),
            ]),
            if (r.review != null) ...[
              const SizedBox(height: 4),
              Text('“${r.review}”', style: const TextStyle(fontStyle: FontStyle.italic)),
            ],
          ]),
        ),
    ]);
  }
}

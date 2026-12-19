import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ojekin_mobile/models/models.dart';
import 'package:ojekin_mobile/widgets/common.dart';

Map<String, dynamic> _json(Object? seconds) => {
      'id': 1,
      'pickup': {'lat': -6.1754, 'lng': 106.8272},
      'dest': {'lat': -6.2, 'lng': 106.84},
      'offer_seconds_left': seconds,
    };

void main() {
  test('tawaran khusus punya batas waktu, pesanan terbuka tidak', () {
    final left = Ride.fromJson(_json(15)).offerEndsAt!.difference(DateTime.now()).inSeconds;
    expect(left, inInclusiveRange(13, 15));
    expect(Ride.fromJson(_json(null)).offerEndsAt, isNull);
  });

  testWidgets('hitung mundur tampil dan berakhir', (tester) async {
    await tester.pumpWidget(MaterialApp(home: OfferCountdown(DateTime.now().add(const Duration(minutes: 1)))));
    expect(find.textContaining('Ditawarkan untukmu dulu'), findsOneWidget);

    await tester.pumpWidget(MaterialApp(home: OfferCountdown(DateTime.now())));
    expect(find.text('Waktu tawaran habis'), findsOneWidget);
  });
}

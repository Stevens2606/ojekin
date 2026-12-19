import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ojekin_mobile/main.dart';
import 'package:ojekin_mobile/screens/auth/login_screen.dart';
import 'package:ojekin_mobile/screens/auth/offline_screen.dart';
import 'package:ojekin_mobile/screens/driver/driver_beranda.dart';
import 'package:ojekin_mobile/screens/driver/driver_home.dart';
import 'package:ojekin_mobile/state/session.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

const driverJson = {
  'id': 2,
  'name': 'Andi Driver',
  'initials': 'AD',
  'email': 'driver@demo.test',
  'phone': '0812',
  'role': 'driver',
  'status': 'active',
  'status_label': 'Aktif',
  'vehicle_plate': 'B 1 AB',
  'is_online': false,
  'lat': -6.1754,
  'lng': 106.8272,
  'rating': {'avg': null, 'count': 0},
  'balance': 0,
};

http.Response json(Object body, [int status = 200]) =>
    http.Response(jsonEncode(body), status, headers: {'content-type': 'application/json'});

Future<String?> savedToken() async => (await SharedPreferences.getInstance()).getString('token');

Widget app(Session s) => ChangeNotifierProvider.value(value: s, child: const OjekinApp());

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({'token': '2|rahasia'}));

  test('server mati: token tetap tersimpan dan bisa dicoba lagi', () async {
    var up = false;
    final s = Session(httpClient: MockClient((_) async {
      if (!up) throw const SocketException('mati');
      return json({'user': driverJson});
    }));

    await s.init();
    expect(s.ready, isTrue);
    expect(s.loggedIn, isFalse);
    expect(s.connectionError, isNotNull);
    expect(await savedToken(), '2|rahasia');

    up = true;
    await s.retry();
    expect(s.loggedIn, isTrue);
    expect(s.connectionError, isNull);
  });

  test('token ditolak: token dihapus', () async {
    final s = Session(httpClient: MockClient((_) async => json({'message': 'Unauthenticated.'}, 401)));
    await s.init();
    expect(s.connectionError, isNull);
    expect(await savedToken(), isNull);
  });

  test('alamat bukan server Ojekin: tidak macet di layar memuat', () async {
    final s = Session(httpClient: MockClient((_) async => http.Response('<html></html>', 200)));
    await s.init();
    expect(s.ready, isTrue);
    expect(s.connectionError, isNotNull);
  });

  test('jawaban /me rusak: tidak macet di layar memuat', () async {
    final s = Session(httpClient: MockClient((_) async => json({'user': {'id': 'bukan angka'}})));
    await s.init();
    expect(s.ready, isTrue);
    expect(s.connectionError, isNotNull);
    expect(await savedToken(), '2|rahasia');
  });

  testWidgets('server mati menampilkan layar tidak terhubung, bukan login', (tester) async {
    final s = Session(httpClient: MockClient((_) async => json({'message': 'rusak'}, 500)));
    await tester.pumpWidget(app(s));
    await tester.runAsync(s.init);
    await tester.pump();
    expect(find.byType(OfflineScreen), findsOneWidget);
    expect(find.byType(LoginScreen), findsNothing);
  });

  for (final allowed in [true, false]) {
    testWidgets('saklar simulasi ${allowed ? 'tampil' : 'tidak tampil'} sesuai izin server', (tester) async {
      final s = Session(httpClient: MockClient((req) async {
        if (req.url.path.endsWith('/me')) return json({'user': {...driverJson, 'simulation': allowed}});
        if (req.url.path.endsWith('/driver/pesanan')) return json({'active': null, 'nearby': []});
        return json({'message': 'tidak dipakai di tes'}, 500);
      }));
      await tester.pumpWidget(app(s));
      await tester.runAsync(s.init);
      await tester.pump();
      tester.state<NavigatorState>(find.byType(Navigator).first).push(MaterialPageRoute(builder: (_) => const DriverHome()));
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      expect(find.textContaining('Mode simulasi (geser'), allowed ? findsOneWidget : findsNothing);
      await tester.pumpWidget(const SizedBox());
    });
  }

  testWidgets('sesi berakhir di layar peta kembali ke login tanpa crash', (tester) async {
    var valid = true;
    final s = Session(httpClient: MockClient((req) async {
      if (!valid) return json({'message': 'Unauthenticated.'}, 401);
      if (req.url.path.endsWith('/me')) return json({'user': driverJson});
      if (req.url.path.endsWith('/driver/pesanan')) return json({'active': null, 'nearby': []});
      return json({'message': 'tidak dipakai di tes'}, 500);
    }));
    await tester.pumpWidget(app(s));
    await tester.runAsync(s.init);
    await tester.pump();
    await tester.pump();
    expect(find.byType(DriverBeranda), findsOneWidget);

    tester.state<NavigatorState>(find.byType(Navigator).first).push(MaterialPageRoute(builder: (_) => const DriverHome()));
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    expect(find.byType(DriverHome), findsOneWidget);

    valid = false; // mis. akun diblokir admin, token dihapus
    await tester.pump(const Duration(seconds: 4));
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));

    expect(tester.takeException(), isNull);
    expect(find.byType(DriverHome), findsNothing);
    expect(find.byType(LoginScreen), findsOneWidget);
    expect(find.text('Sesi berakhir, silakan masuk lagi.'), findsOneWidget);
  });
}

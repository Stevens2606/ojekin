import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ojekin_mobile/main.dart';
import 'package:ojekin_mobile/state/session.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

const sentMessage = 'Kalau email itu terdaftar, tautan sudah dikirim.';

http.Response json(Object body, [int status = 200]) =>
    http.Response(jsonEncode(body), status, headers: {'content-type': 'application/json'});

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  /// Buka aplikasi, isi [email] di layar login, lalu ketuk "Lupa password?".
  Future<void> openForgot(WidgetTester tester, MockClientHandler handler, {String email = ''}) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);
    final session = Session(httpClient: MockClient(handler));
    await tester.pumpWidget(ChangeNotifierProvider.value(value: session, child: const OjekinApp()));
    await tester.runAsync(session.init);
    await tester.pump();
    await tester.enterText(find.widgetWithText(TextField, 'Email'), email);
    await tester.tap(find.text('Lupa password?'));
    await tester.pumpAndSettle();
  }

  Future<void> send(WidgetTester tester) async {
    await tester.tap(find.text('Kirim tautan'));
    await tester.pumpAndSettle();
  }

  testWidgets('mengirim email dari layar login dan menampilkan pesan server', (tester) async {
    final requests = <http.Request>[];
    await openForgot(tester, (req) async {
      requests.add(req);
      return json({'message': sentMessage});
    }, email: ' budi@tes.id ');
    await send(tester);

    expect(requests, hasLength(1));
    expect(requests.single.url.path, '/api/v1/lupa-password');
    expect(jsonDecode(requests.single.body), {'email': 'budi@tes.id'});
    expect(find.text(sentMessage), findsOneWidget);
    expect(find.text('Kirim tautan'), findsNothing);

    await tester.tap(find.text('Kembali ke halaman masuk'));
    await tester.pumpAndSettle();
    expect(find.text('Masuk'), findsOneWidget);
  });

  testWidgets('email kosong tidak dikirim ke server', (tester) async {
    var calls = 0;
    await openForgot(tester, (_) async {
      calls++;
      return json({'message': sentMessage});
    });
    await send(tester);

    expect(calls, 0);
    expect(find.text('Isi email dulu.'), findsOneWidget);
  });

  testWidgets('email ditolak server: pesannya tampil dan bisa dicoba lagi', (tester) async {
    var valid = false;
    await openForgot(
        tester,
        (_) async => valid
            ? json({'message': sentMessage})
            : json({
                'message': 'x',
                'errors': {
                  'email': ['Format email salah.']
                }
              }, 422),
        email: 'budi');
    await send(tester);
    expect(find.text('Format email salah.'), findsOneWidget);

    valid = true;
    await send(tester);
    expect(find.text(sentMessage), findsOneWidget);
  });

  testWidgets('server mati: pesan koneksi tampil', (tester) async {
    await openForgot(tester, (_) async => throw const SocketException('mati'), email: 'budi@tes.id');
    await send(tester);

    expect(find.textContaining('Tidak bisa terhubung ke server'), findsOneWidget);
    expect(find.text('Kirim tautan'), findsOneWidget);
  });

  testWidgets('terlalu sering meminta: pesan berbahasa Indonesia', (tester) async {
    await openForgot(tester, (_) async => json({'message': 'Too Many Attempts.'}, 429), email: 'budi@tes.id');
    await send(tester);

    expect(find.text('Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.'), findsOneWidget);
  });
}

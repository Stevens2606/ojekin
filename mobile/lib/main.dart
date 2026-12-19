import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:provider/provider.dart';

import 'screens/auth/login_screen.dart';
import 'screens/auth/offline_screen.dart';
import 'screens/driver/driver_beranda.dart';
import 'screens/passenger/passenger_beranda.dart';
import 'state/session.dart';
import 'theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('id_ID');
  final session = Session();
  // Tampilkan aplikasi dulu: server yang lambat / mati tidak boleh menahan layar pertama.
  runApp(ChangeNotifierProvider.value(value: session, child: const OjekinApp()));
  await session.init();
}

class OjekinApp extends StatelessWidget {
  const OjekinApp({super.key});

  @override
  Widget build(BuildContext context) {
    final userId = context.select<Session, int?>((s) => s.user?.id);
    return MaterialApp(
      // Ganti akun / sesi berakhir: buang semua layar yang masih terbuka (peta, chat, ...),
      // karena layar itu butuh pengguna yang sedang login.
      key: ValueKey(userId),
      title: 'Ojekin',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      locale: const Locale('id'),
      supportedLocales: const [Locale('id'), Locale('en')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      home: const _Root(),
    );
  }
}

/// Pilih layar sesuai status login & peran.
class _Root extends StatelessWidget {
  const _Root();

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    if (!session.ready) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (session.connectionError != null) return const OfflineScreen();
    if (!session.loggedIn) return const LoginScreen();
    // Key berbeda per pengguna supaya state lama tidak terbawa setelah ganti akun.
    // Layar pertama = Beranda; peta pemesanan / peta kerja dibuka dari sana.
    return session.user!.isDriver
        ? DriverBeranda(key: ValueKey('driver-${session.user!.id}'))
        : PassengerBeranda(key: ValueKey('passenger-${session.user!.id}'));
  }
}

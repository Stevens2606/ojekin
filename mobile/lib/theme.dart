import 'package:flutter/material.dart';

/// Warna Ojekin (sama dengan web).
class OjColors {
  static const green = Color(0xFF0B8A4A);
  static const greenDark = Color(0xFF076B39);
  static const greenLight = Color(0xFF13A85C);
  static const greenSoft = Color(0xFFE6F4EC);
  static const red = Color(0xFFD93B3B);
  static const amber = Color(0xFFF5A623);
  static const blue = Color(0xFF2F6FDF);
  static const ink = Color(0xFF1C2420);
  static const muted = Color(0xFF6B7772);
  static const line = Color(0xFFE2E8E5);
  static const bg = Color(0xFFF4F6F5);
}

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: OjColors.green,
    primary: OjColors.green,
    error: OjColors.red,
    surface: Colors.white,
  );
  final radius = BorderRadius.circular(12);
  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: OjColors.bg,
    appBarTheme: const AppBarTheme(
      backgroundColor: OjColors.green,
      foregroundColor: Colors.white,
      elevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: Colors.white),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      border: OutlineInputBorder(borderRadius: radius, borderSide: const BorderSide(color: OjColors.line, width: 1.5)),
      enabledBorder: OutlineInputBorder(borderRadius: radius, borderSide: const BorderSide(color: OjColors.line, width: 1.5)),
      focusedBorder: OutlineInputBorder(borderRadius: radius, borderSide: const BorderSide(color: OjColors.green, width: 2)),
      errorBorder: OutlineInputBorder(borderRadius: radius, borderSide: const BorderSide(color: OjColors.red, width: 1.5)),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: OjColors.green,
        minimumSize: const Size.fromHeight(50),
        shape: RoundedRectangleBorder(borderRadius: radius),
        textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(48),
        shape: RoundedRectangleBorder(borderRadius: radius),
        textStyle: const TextStyle(fontWeight: FontWeight.w700),
      ),
    ),
    cardTheme: CardThemeData(
      color: Colors.white,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: OjColors.line)),
    ),
    snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
  );
}

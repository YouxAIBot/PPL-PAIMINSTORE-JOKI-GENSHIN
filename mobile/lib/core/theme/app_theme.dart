import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

class AppColors {
  static const accent = Color(0xFF2F4B8F);
  static const text = Color(0xFF0F172A);
  static const textMuted = Color(0xFF64748B);
  static const background = Color(0xFFF8FAFC);
  static const surface = Color(0xFFF6F8FB);
  static const border = Color(0xFFE2E8F0);
  static const accentSoft = Color(0xFFE8F0FC);
  static const gold = Color(0xFFC9A96E);
  static const danger = Color(0xFFDC2626);
  static const warning = Color(0xFFF59E0A);
  static const success = Color(0xFF16A34A);
}

TextTheme _interTextTheme() {
  final base = ThemeData.light().textTheme.apply(
    bodyColor: AppColors.text,
    displayColor: AppColors.text,
  );
  TextStyle? inter(TextStyle? s) => GoogleFonts.inter(textStyle: s);
  return TextTheme(
    displayLarge: inter(base.displayLarge),
    displayMedium: inter(base.displayMedium),
    displaySmall: inter(base.displaySmall),
    headlineLarge: inter(base.headlineLarge),
    headlineMedium: inter(base.headlineMedium),
    headlineSmall: inter(base.headlineSmall),
    titleLarge: inter(base.titleLarge),
    titleMedium: inter(base.titleMedium),
    titleSmall: inter(base.titleSmall),
    bodyLarge: inter(base.bodyLarge),
    bodyMedium: inter(base.bodyMedium),
    bodySmall: inter(base.bodySmall),
    labelLarge: inter(base.labelLarge),
    labelMedium: inter(base.labelMedium),
    labelSmall: inter(base.labelSmall),
  );
}

ThemeData buildTheme() {
  final border = OutlineInputBorder(
    borderRadius: BorderRadius.circular(28),
    borderSide: const BorderSide(color: AppColors.border),
  );
  final text = _interTextTheme();
  return ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(
      seedColor: AppColors.accent,
      primary: AppColors.accent,
      error: AppColors.danger,
      surface: Colors.white,
    ),
    scaffoldBackgroundColor: Colors.white,
    textTheme: text,
    dividerColor: AppColors.border,
    dividerTheme: const DividerThemeData(
      color: AppColors.border,
      thickness: 1,
      space: 1,
    ),
    appBarTheme: AppBarTheme(
      backgroundColor: Colors.white,
      foregroundColor: AppColors.text,
      elevation: 0,
      scrolledUnderElevation: 0,
      surfaceTintColor: Colors.transparent,
      titleTextStyle: text.titleLarge?.copyWith(fontWeight: FontWeight.w700),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(56),
        shape: const StadiumBorder(),
        textStyle: text.titleMedium?.copyWith(fontWeight: FontWeight.w700),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: const StadiumBorder(),
        side: const BorderSide(color: AppColors.border),
        foregroundColor: AppColors.accent,
        textStyle: text.titleSmall?.copyWith(fontWeight: FontWeight.w700),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: AppColors.surface,
      contentPadding: const EdgeInsets.symmetric(horizontal: 24, vertical: 18),
      hintStyle: const TextStyle(color: AppColors.textMuted),
      border: border,
      enabledBorder: border,
      focusedBorder: border.copyWith(
        borderSide: const BorderSide(color: AppColors.accent, width: 1.5),
      ),
      errorBorder: border.copyWith(
        borderSide: const BorderSide(color: AppColors.danger),
      ),
      focusedErrorBorder: border.copyWith(
        borderSide: const BorderSide(color: AppColors.danger, width: 1.5),
      ),
    ),
    snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
  );
}

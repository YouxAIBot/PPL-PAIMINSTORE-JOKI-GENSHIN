import 'package:flutter/material.dart';

String errorText(Object e) {
  final s = e.toString();
  return s.startsWith('Exception: ') ? s.substring(11) : 'Terjadi kesalahan';
}

void showSnack(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

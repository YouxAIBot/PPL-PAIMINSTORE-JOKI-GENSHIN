import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class TokenStorage {
  static const _key = 'token';
  static Future<String?>? _token;
  static final _changes = StreamController<void>.broadcast(sync: true);

  static Stream<void> get changes => _changes.stream;

  final _s = const FlutterSecureStorage();

  Future<String?> read() => _token ??= _load();

  Future<String?> _load() async {
    try {
      return await _s.read(key: _key);
    } catch (_) {
      _token = null;
      rethrow;
    }
  }

  Future<void> save(String t) async {
    await _s.write(key: _key, value: t);
    _token = Future.value(t);
    _changes.add(null);
  }

  Future<void> clear() async {
    _token = Future.value(null);
    _changes.add(null);
    await _s.delete(key: _key);
  }

  @visibleForTesting
  static void resetCache() => _token = null;
}

import 'dart:typed_data';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:paiminstore_mobile/core/storage/token_storage.dart';
import 'package:paiminstore_mobile/features/auth/data/auth_repository.dart';

class _Adapter implements HttpClientAdapter {
  final int status;
  final String body;
  RequestOptions? last;

  _Adapter(this.status, this.body);

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    last = options;
    return ResponseBody.fromString(body, status, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

Dio _dio(_Adapter a) =>
    Dio(BaseOptions(baseUrl: 'http://test/api/v1'))..httpClientAdapter = a;

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    TokenStorage.resetCache();
  });

  test('login dengan password pendek ditolak', () async {
    final repo = FakeAuthRepository();
    expect(() => repo.login('a@b.com', 'pendek'), throwsException);
  });

  test('login berhasil menyimpan sesi, logout menghapusnya', () async {
    final repo = FakeAuthRepository();
    await repo.login('a@b.com', 'password123');
    expect(await repo.hasSession(), isTrue);
    await repo.logout();
    expect(await repo.hasSession(), isFalse);
  });

  test('daftar wajib verifikasi kode sebelum bisa masuk', () async {
    final repo = FakeAuthRepository();
    await repo.register('Firaas', 'a@b.com', 'password123');
    await expectLater(repo.login('a@b.com', 'password123'),
        throwsA(isA<EmailUnverifiedException>()));
    await expectLater(repo.verifyEmail('a@b.com', '000000'), throwsException);
    expect(await repo.hasSession(), isFalse);
    await repo.verifyEmail('a@b.com', repo.demoCode!);
    expect(await repo.hasSession(), isTrue);
  });

  test('API: login belum terverifikasi dikenali dari kode error', () async {
    final a = _Adapter(403, '{"code":"email_unverified","message":"Belum"}');
    await expectLater(ApiAuthRepository(_dio(a)).login('a@b.com', 'password123'),
        throwsA(isA<EmailUnverifiedException>()));
  });

  test('API: verifikasi menyimpan token', () async {
    final a = _Adapter(200, '{"data":{"token":"abc"}}');
    final repo = ApiAuthRepository(_dio(a));
    await repo.verifyEmail('a@b.com', '123456');
    expect(a.last!.path, '/auth/email/verify');
    expect(a.last!.data, {'email': 'a@b.com', 'code': '123456'});
    expect(await repo.hasSession(), isTrue);
  });
}

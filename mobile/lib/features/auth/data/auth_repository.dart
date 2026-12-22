import 'package:dio/dio.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/storage/token_storage.dart';

class EmailUnverifiedException implements Exception {
  const EmailUnverifiedException();
}

abstract class AuthRepository {
  Future<void> login(String email, String password);
  Future<void> register(String name, String email, String password);
  Future<void> verifyEmail(String email, String code);
  Future<void> resendCode(String email);
  Future<void> forgotPassword(String email);
  Future<void> resetPassword(String email, String code, String password);
  Future<bool> hasSession();
  Future<void> logout();
  String? get demoCode;
}

class FakeAuthRepository implements AuthRepository {
  final _storage = TokenStorage();
  final _unverified = <String>{};

  @override
  String? get demoCode => '123456';

  @override
  Future<void> login(String email, String password) async {
    await Future.delayed(const Duration(milliseconds: 500));
    if (password.length < 8) throw Exception('Email atau password salah');
    if (_unverified.contains(email)) throw const EmailUnverifiedException();
    await _storage.save('fake-token');
  }

  @override
  Future<void> register(String name, String email, String password) async {
    await Future.delayed(const Duration(milliseconds: 500));
    _unverified.add(email);
  }

  @override
  Future<void> verifyEmail(String email, String code) async {
    await Future.delayed(const Duration(milliseconds: 500));
    if (code != demoCode) {
      throw Exception('Kode salah atau sudah kedaluwarsa');
    }
    _unverified.remove(email);
    await _storage.save('fake-token');
  }

  @override
  Future<void> resendCode(String email) async {
    await Future.delayed(const Duration(milliseconds: 500));
  }

  @override
  Future<void> forgotPassword(String email) => resendCode(email);

  @override
  Future<void> resetPassword(String email, String code, String password) async {
    await Future.delayed(const Duration(milliseconds: 500));
    if (code != demoCode) {
      throw Exception('Kode salah atau sudah kedaluwarsa');
    }
    _unverified.remove(email);
  }

  @override
  Future<bool> hasSession() async => (await _storage.read()) != null;

  @override
  Future<void> logout() => _storage.clear();
}

class ApiAuthRepository implements AuthRepository {
  final Dio dio;
  final TokenStorage _storage;

  ApiAuthRepository(this.dio, [TokenStorage? storage])
      : _storage = storage ?? TokenStorage();

  @override
  String? get demoCode => null;

  @override
  Future<void> login(String email, String password) => guard(() async {
        try {
          final r = await dio.post('/auth/login',
              data: {'email': email, 'password': password});
          await _storage.save(r.data['data']['token']);
        } on DioException catch (e) {
          final data = e.response?.data;
          if (data is Map && data['code'] == 'email_unverified') {
            throw const EmailUnverifiedException();
          }
          rethrow;
        }
      });

  @override
  Future<void> verifyEmail(String email, String code) => guard(() async {
        final r = await dio
            .post('/auth/email/verify', data: {'email': email, 'code': code});
        await _storage.save(r.data['data']['token']);
      });

  @override
  Future<void> resendCode(String email) => guard(() async {
        await dio.post('/auth/email/resend', data: {'email': email});
      });

  @override
  Future<void> forgotPassword(String email) => guard(() async {
        await dio.post('/auth/password/forgot', data: {'email': email});
      });

  @override
  Future<void> resetPassword(String email, String code, String password) =>
      guard(() async {
        await dio.post('/auth/password/reset', data: {
          'email': email,
          'code': code,
          'password': password,
          'password_confirmation': password,
        });
      });

  @override
  Future<void> register(String name, String email, String password) =>
      guard(() async {
        await dio.post('/auth/register', data: {
          'name': name,
          'email': email,
          'password': password,
          'password_confirmation': password,
        });
      });

  @override
  Future<bool> hasSession() async => (await _storage.read()) != null;

  @override
  Future<void> logout() async {
    try {
      await dio.post('/auth/logout');
    } catch (_) {
    } finally {
      await _storage.clear();
    }
  }
}

final authRepositoryProvider = Provider<AuthRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE');
  return useFake ? FakeAuthRepository() : ApiAuthRepository(ref.read(dioProvider));
});
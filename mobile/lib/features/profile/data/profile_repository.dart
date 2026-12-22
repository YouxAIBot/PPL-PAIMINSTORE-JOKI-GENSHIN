import 'package:dio/dio.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/keep_fresh.dart';

class Profile {
  final String name;
  final String email;
  final bool emailVerified;
  final String? avatarUrl;
  final bool showOnLeaderboard;

  const Profile({
    required this.name,
    required this.email,
    required this.emailVerified,
    this.avatarUrl,
    this.showOnLeaderboard = true,
  });

  factory Profile.fromJson(Map<String, dynamic> j) => Profile(
        name: j['name'],
        email: j['email'],
        emailVerified: j['email_verified'] ?? false,
        avatarUrl: j['avatar_url'],
        showOnLeaderboard: j['show_on_leaderboard'] ?? true,
      );
}

abstract class ProfileRepository {
  Future<Profile> me();
  Future<Profile> update({required String name, required String email});
  Future<void> changePassword({
    required String current,
    required String password,
  });
  Future<void> updateAvatar(String path);
  Future<void> setLeaderboardVisibility(bool show);
}

class FakeProfileRepository implements ProfileRepository {
  Profile _profile = const Profile(
    name: 'Pengguna Contoh',
    email: 'user@paiminstore.test',
    emailVerified: true,
  );

  @override
  Future<Profile> me() async {
    await Future.delayed(const Duration(milliseconds: 300));
    return _profile;
  }

  @override
  Future<Profile> update({required String name, required String email}) async {
    await Future.delayed(const Duration(milliseconds: 400));
    final changed = email.trim() != _profile.email;
    _profile = Profile(
      name: name.trim(),
      email: email.trim(),
      emailVerified: changed ? false : _profile.emailVerified,
      avatarUrl: _profile.avatarUrl,
      showOnLeaderboard: _profile.showOnLeaderboard,
    );
    return _profile;
  }

  @override
  Future<void> changePassword({
    required String current,
    required String password,
  }) async {
    await Future.delayed(const Duration(milliseconds: 400));
    if (current.length < 8) throw Exception('Password lama salah');
  }

  @override
  Future<void> updateAvatar(String path) async {
    throw Exception('Foto profil butuh koneksi ke server');
  }

  @override
  Future<void> setLeaderboardVisibility(bool show) async {
    _profile = Profile(
      name: _profile.name,
      email: _profile.email,
      emailVerified: _profile.emailVerified,
      showOnLeaderboard: show,
    );
  }
}

class ApiProfileRepository implements ProfileRepository {
  final Dio dio;
  ApiProfileRepository(this.dio);

  @override
  Future<Profile> me() => guard(() async {
        final r = await dio.get('/me');
        return Profile.fromJson(r.data['data']);
      });

  @override
  Future<Profile> update({required String name, required String email}) =>
      guard(() async {
        final r = await dio.patch('/me', data: {'name': name, 'email': email});
        return Profile.fromJson(r.data['data']);
      });

  @override
  Future<void> changePassword({
    required String current,
    required String password,
  }) =>
      guard(() async {
        await dio.put('/me/password', data: {
          'current_password': current,
          'password': password,
          'password_confirmation': password,
        });
      });

  @override
  Future<void> updateAvatar(String path) => guard(() async {
        await dio.post('/me/avatar',
            data: FormData.fromMap(
                {'avatar': await MultipartFile.fromFile(path)}));
      });

  @override
  Future<void> setLeaderboardVisibility(bool show) => guard(() async {
        await dio.put('/me/leaderboard', data: {'show': show});
      });
}

final profileRepositoryProvider = Provider<ProfileRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE');
  return useFake ? FakeProfileRepository() : ApiProfileRepository(ref.read(dioProvider));
});

final profileProvider = FutureProvider.autoDispose<Profile>((ref) {
  keepFresh(ref);
  return ref.watch(profileRepositoryProvider).me();
});

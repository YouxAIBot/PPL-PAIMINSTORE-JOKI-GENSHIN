import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/keep_fresh.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';

enum LeaderboardPeriod {
  all('all', 'Semua'),
  monthly('monthly', 'Bulanan'),
  weekly('weekly', 'Mingguan');

  final String value;
  final String label;
  const LeaderboardPeriod(this.value, this.label);
}

class LeaderboardEntry {
  final int rank;
  final String name;
  final int totalSpent;
  final int orderCount;
  final bool isMe;

  const LeaderboardEntry({
    required this.rank,
    required this.name,
    required this.totalSpent,
    required this.orderCount,
    this.isMe = false,
  });

  factory LeaderboardEntry.fromJson(Map<String, dynamic> j) => LeaderboardEntry(
        rank: (j['rank'] as num).toInt(),
        name: j['name'],
        totalSpent: (j['total_spent'] as num).toInt(),
        orderCount: (j['order_count'] as num).toInt(),
        isMe: j['is_me'] ?? false,
      );
}

class Leaderboard {
  final List<LeaderboardEntry> items;
  final LeaderboardEntry? me;
  const Leaderboard({required this.items, this.me});

  factory Leaderboard.fromJson(Map<String, dynamic> j) => Leaderboard(
        items: (j['items'] as List)
            .map((e) => LeaderboardEntry.fromJson(e))
            .toList(),
        me: j['me'] == null ? null : LeaderboardEntry.fromJson(j['me']),
      );
}

abstract class LeaderboardRepository {
  Future<Leaderboard> fetch(LeaderboardPeriod period);
}

class FakeLeaderboardRepository implements LeaderboardRepository {
  static const _names = [
    ('Aether', 1250000, 9),
    ('Anonim', 980000, 7),
    ('Lumine', 640000, 5),
    ('Pengguna Contoh', 210000, 2),
  ];

  @override
  Future<Leaderboard> fetch(LeaderboardPeriod period) async {
    await Future.delayed(const Duration(milliseconds: 300));
    final divider = switch (period) {
      LeaderboardPeriod.all => 1,
      LeaderboardPeriod.monthly => 2,
      LeaderboardPeriod.weekly => 5,
    };
    final items = [
      for (var i = 0; i < _names.length; i++)
        LeaderboardEntry(
          rank: i + 1,
          name: _names[i].$1,
          totalSpent: _names[i].$2 ~/ divider,
          orderCount: (_names[i].$3 / divider).ceil(),
          isMe: i == 3,
        ),
    ];
    return Leaderboard(items: items, me: items.last);
  }
}

class ApiLeaderboardRepository implements LeaderboardRepository {
  final Dio dio;
  ApiLeaderboardRepository(this.dio);

  @override
  Future<Leaderboard> fetch(LeaderboardPeriod period) => guard(() async {
        final r = await dio
            .get('/leaderboard', queryParameters: {'period': period.value});
        return Leaderboard.fromJson(r.data['data']);
      });
}

final leaderboardRepositoryProvider = Provider<LeaderboardRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE');
  return useFake
      ? FakeLeaderboardRepository()
      : ApiLeaderboardRepository(ref.read(dioProvider));
});

final leaderboardProvider = FutureProvider.autoDispose
    .family<Leaderboard, LeaderboardPeriod>((ref, period) {
  keepFresh(ref);
  return ref.watch(leaderboardRepositoryProvider).fetch(period);
});

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/keep_fresh.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import '../../../core/polling.dart';

class AppNotification {
  final String id;
  final String title;
  final String body;
  final String? orderNo;
  final DateTime createdAt;
  final bool read;

  const AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.createdAt,
    this.orderNo,
    this.read = false,
  });

  factory AppNotification.fromJson(Map<String, dynamic> j) => AppNotification(
        id: j['id'].toString(),
        title: j['title'] ?? '',
        body: j['body'] ?? '',
        orderNo: j['order_no'],
        createdAt: DateTime.parse(j['created_at']).toLocal(),
        read: j['read_at'] != null,
      );

  AppNotification markedRead() => AppNotification(
        id: id,
        title: title,
        body: body,
        orderNo: orderNo,
        createdAt: createdAt,
        read: true,
      );
}

abstract class NotificationRepository {
  Future<List<AppNotification>> list();
  Future<void> markRead(String id);
  Future<void> markAllRead();
  Future<int> unreadCount();
}

class FakeNotificationRepository implements NotificationRepository {
  final _items = <AppNotification>[];
  int _seq = 0;

  FakeNotificationRepository() {
    add('Selamat datang di Paiminstore',
        'Pesan joki, bayar, lalu pantau antrean dari aplikasi.');
  }

  void add(String title, String body, [String? orderNo]) {
    _items.insert(
      0,
      AppNotification(
        id: 'n${++_seq}',
        title: title,
        body: body,
        orderNo: orderNo,
        createdAt: DateTime.now(),
      ),
    );
  }

  @override
  Future<List<AppNotification>> list() async {
    await Future.delayed(const Duration(milliseconds: 200));
    return List.of(_items);
  }

  @override
  Future<void> markRead(String id) async {
    final i = _items.indexWhere((n) => n.id == id);
    if (i >= 0) _items[i] = _items[i].markedRead();
  }

  @override
  Future<void> markAllRead() async {
    for (var i = 0; i < _items.length; i++) {
      _items[i] = _items[i].markedRead();
    }
  }

  @override
  Future<int> unreadCount() async => _items.where((n) => !n.read).length;
}

class ApiNotificationRepository implements NotificationRepository {
  final Dio dio;
  ApiNotificationRepository(this.dio);

  @override
  Future<List<AppNotification>> list() => guard(() async {
        final r = await dio.get('/notifications');
        return (r.data['data'] as List)
            .map((e) => AppNotification.fromJson(e))
            .toList();
      });

  @override
  Future<void> markRead(String id) => guard(() async {
        await dio.post('/notifications/$id/read');
      });

  @override
  Future<void> markAllRead() => guard(() async {
        await dio.post('/notifications/read-all');
      });

  @override
  Future<int> unreadCount() => guard(() async {
        final r = await dio.get('/notifications/unread-count');
        return (r.data['data']['count'] as num).toInt();
      });
}

final notificationRepositoryProvider = Provider<NotificationRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE');
  return useFake
      ? FakeNotificationRepository()
      : ApiNotificationRepository(ref.read(dioProvider));
});

final notificationsProvider =
    FutureProvider.autoDispose<List<AppNotification>>((ref) {
  keepFresh(ref);
  return ref.watch(notificationRepositoryProvider).list();
});

final notificationUnreadProvider = StreamProvider.autoDispose<int>((ref) {
  final repo = ref.watch(notificationRepositoryProvider);
  return pollEvery(ref, const Duration(seconds: 30), repo.unreadCount);
});

import 'dart:typed_data';
import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:paiminstore_mobile/core/storage/token_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:paiminstore_mobile/features/auth/data/auth_repository.dart';
import 'package:paiminstore_mobile/features/catalog/data/catalog_repository.dart';
import 'package:paiminstore_mobile/features/leaderboard/data/leaderboard_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_repository.dart';
import 'package:paiminstore_mobile/features/profile/data/profile_repository.dart';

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

  group('lupa password', () {
    test('tiruan menolak kode salah', () async {
      final repo = FakeAuthRepository();
      await repo.forgotPassword('a@b.com');
      await expectLater(
          repo.resetPassword('a@b.com', '000000', 'passwordBaru1'),
          throwsException);
      await repo.resetPassword('a@b.com', repo.demoCode!, 'passwordBaru1');
    });

    test('API mengirim kode dan password baru', () async {
      final a = _Adapter(200, '{"message":"ok"}');
      await ApiAuthRepository(_dio(a))
          .resetPassword('a@b.com', '123456', 'passwordBaru1');
      expect(a.last!.path, '/auth/password/reset');
      expect(a.last!.data, {
        'email': 'a@b.com',
        'code': '123456',
        'password': 'passwordBaru1',
        'password_confirmation': 'passwordBaru1',
      });
    });
  });

  group('ulasan', () {
    test('tiruan hanya sekali untuk pesanan selesai', () async {
      final repo = FakeOrderRepository(FakeCatalogRepository());
      final o = await repo.create(
        packageId: 9,
        uid: '812345678',
        server: 'asia',
        username: 'a',
        password: 'b',
      );
      await expectLater(repo.review(o.orderNo, 5, null), throwsException);
      repo.complete(o.orderNo);
      await repo.review(o.orderNo, 5, 'Mantap');
      final after = await repo.detail(o.orderNo);
      expect(after.reviewRating, 5);
      expect(after.reviewComment, 'Mantap');
      await expectLater(repo.review(o.orderNo, 1, null), throwsException);
    });

    test('order membaca ulasan dari API', () {
      final j = {
        'order_no': 'PMS-1',
        'status': 'completed',
        'total_amount': 1000,
      };
      expect(Order.fromJson(j).reviewRating, isNull);
      final o = Order.fromJson({
        ...j,
        'review': {'rating': 4, 'comment': null},
      });
      expect(o.reviewRating, 4);
    });

    test('API mengirim rating tanpa komentar kosong', () async {
      final a = _Adapter(201, '{"data":{"rating":5}}');
      await ApiOrderRepository(_dio(a)).review('PMS-1', 5, null);
      expect(a.last!.path, '/orders/PMS-1/review');
      expect(a.last!.data, {'rating': 5});
    });
  });

  group('leaderboard', () {
    test('API membaca peringkat dan periode', () async {
      final a = _Adapter(200,
          '{"data":{"period":"weekly","items":[{"rank":1,"name":"Anonim","total_spent":50000,"order_count":2,"is_me":false}],"me":null}}');
      final b = await ApiLeaderboardRepository(_dio(a))
          .fetch(LeaderboardPeriod.weekly);
      expect(a.last!.queryParameters, {'period': 'weekly'});
      expect(b.items.single.name, 'Anonim');
      expect(b.items.single.totalSpent, 50000);
      expect(b.me, isNull);
    });

    test('pengaturan anonim tersimpan', () async {
      final repo = FakeProfileRepository();
      expect((await repo.me()).showOnLeaderboard, isTrue);
      await repo.setLeaderboardVisibility(false);
      expect((await repo.me()).showOnLeaderboard, isFalse);
    });
  });
}

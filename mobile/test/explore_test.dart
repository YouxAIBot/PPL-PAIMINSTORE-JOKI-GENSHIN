import 'dart:typed_data';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:paiminstore_mobile/features/catalog/data/catalog_repository.dart';
import 'package:paiminstore_mobile/features/chat/data/chat_repository.dart';
import 'package:paiminstore_mobile/features/explore/data/explore_models.dart';
import 'package:paiminstore_mobile/features/explore/data/explore_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_status.dart';
import 'package:paiminstore_mobile/features/order/presentation/order_entry_screen.dart';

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

const _sumeru = ExploreRegion(
  id: 4,
  name: 'Sumeru',
  slug: 'sumeru',
  pricePerArea: 45000,
  pricePerPercent: 1500,
  areas: [
    ExploreArea(id: 1, name: 'Avidya Forest'),
    ExploreArea(id: 2, name: 'Lokapala Jungle'),
    ExploreArea(id: 3, name: 'Desert of Hadramaveth'),
  ],
);

void main() {
  group('hitung harga', () {
    test('per daerah cukup pilih daerah tanpa progres', () {
      final q = quoteExplore(_sumeru, ExploreMode.area, {1: null, 2: null});
      expect(q.valid, isTrue);
      expect(q.total, 90000);
      expect(q.lines.first.progress, isNull);
    });

    test('per persen menghitung sisa progres', () {
      final q = quoteExplore(_sumeru, ExploreMode.percent, {1: 70, 3: 95});
      expect(q.valid, isTrue);
      expect(q.total, (30 + 5) * 1500);
    });

    test('progres kosong atau lebih dari 99 ditolak', () {
      final q = quoteExplore(_sumeru, ExploreMode.percent, {1: null, 2: 100});
      expect(q.errors[1], 'Isi progres sekarang');
      expect(q.errors[2], 'Progres 0 sampai 99%');
      expect(q.valid, isFalse);
    });

    test('tanpa daerah tidak valid', () {
      expect(quoteExplore(_sumeru, ExploreMode.area, {}).valid, isFalse);
    });

    test('nama layanan dan ringkasan chat', () {
      final q = quoteExplore(_sumeru, ExploreMode.percent, {1: 70});
      final sel = ExploreSelection(
        region: _sumeru,
        mode: ExploreMode.percent,
        lines: q.lines,
      );
      expect(sel.serviceName, 'Explore Sumeru (Per Persen)');
      expect(sel.summary('PMS-1'), contains('sisa 30%'));
    });
  });

  group('data wilayah', () {
    test('tiruan berisi 8 wilayah dengan harga stakeholder', () async {
      final list = await FakeExploreRepository().regions();
      expect(list.length, 8);
      expect(list.first.name, 'Mondstadt');
      expect(list.first.pricePerArea, 35000);
      expect(list.last.name, 'Snezhnaya');
      expect(list.last.pricePerPercent, 2500);
    });

    test('api membaca wilayah', () async {
      final a = _Adapter(200,
          '{"data":[{"id":1,"name":"Mondstadt","slug":"mondstadt","price_per_area":35000,"price_per_percent":500,"max_area_progress":60,"areas":[{"id":1,"name":"Starfell Valley"}]}]}');
      final list = await ApiExploreRepository(_dio(a)).regions();
      expect(a.last!.path, '/explore/regions');
      expect(list.single.areas.single.name, 'Starfell Valley');
    });
  });

  group('order explore', () {
    final sel = ExploreSelection(
      region: _sumeru,
      mode: ExploreMode.area,
      lines: quoteExplore(_sumeru, ExploreMode.area, {1: null}).lines,
    );

    test('tiruan menunggu admin lalu disetujui', () async {
      Order? approved;
      final repo = FakeOrderRepository(
        FakeCatalogRepository(),
        approvalDelay: const Duration(milliseconds: 50),
        onApproved: (o) => approved = o,
      );
      final o = await repo.createExplore(
        selection: sel,
        uid: '812345678',
        server: 'asia',
        username: 'a',
        password: 'b',
      );
      expect(o.awaitingAdmin, isTrue);
      expect(labelOf(o.status), 'Menunggu Admin');
      expect(orderTarget(o), startsWith('/chat?order='));
      await Future.delayed(const Duration(milliseconds: 120));
      final after = await repo.detail(o.orderNo);
      expect(after.status, 'pending_payment');
      expect(after.expiresAt, isNotNull);
      expect(approved?.orderNo, o.orderNo);
      expect(orderTarget(after), endsWith('/pay'));
    });

    test('api mengirim field explore', () async {
      final a = _Adapter(201,
          '{"data":{"order_no":"PMS-1","status":"awaiting_admin","package":{"id":null,"name":"Explore Sumeru (Per Daerah)"},"total_amount":45000}}');
      final o = await ApiOrderRepository(_dio(a)).createExplore(
        selection: sel,
        uid: '812345678',
        server: 'asia',
        username: 'a',
        password: 'b',
      );
      final f = {
        for (final e in (a.last!.data as FormData).fields) e.key: e.value
      };
      expect(a.last!.path, '/orders/explore');
      expect(f['region_id'], '4');
      expect(f['mode'], 'area');
      expect(f['items[0][area_id]'], '1');
      expect(f.containsKey('items[0][progress]'), isFalse);
      expect(f['game_username'], 'a');
      expect(o.awaitingAdmin, isTrue);
    });
  });

  group('chat', () {
    test('kartu tagihan dari admin', () {
      final m = ChatMessage.fromJson({
        'id': 9,
        'body': 'Pesanan disetujui',
        'type': 'payment_request',
        'sender': 'admin',
        'order_no': 'PMS-1',
        'created_at': '2026-12-08T10:00:00+07:00',
        'order': {
          'order_no': 'PMS-1',
          'status': 'pending_payment',
          'total_amount': 45000,
        },
      });
      expect(m.isPaymentRequest, isTrue);
      expect(m.orderStatus, 'pending_payment');
      expect(m.orderTotal, 45000);
    });

    test('pesan biasa bukan tagihan', () {
      final m = ChatMessage.fromJson({
        'id': 1,
        'body': 'Halo',
        'created_at': '2026-12-08T10:00:00+07:00',
      });
      expect(m.isPaymentRequest, isFalse);
    });
  });
}

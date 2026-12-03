import 'dart:io';
import 'dart:typed_data';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:paiminstore_mobile/features/catalog/data/catalog_repository.dart';
import 'package:paiminstore_mobile/features/chat/data/chat_repository.dart';
import 'package:paiminstore_mobile/features/notification/data/notification_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_status.dart';
import 'package:paiminstore_mobile/features/payment/data/payment_repository.dart';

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

Map<String, String> _fields(RequestOptions o) =>
    {for (final e in (o.data as FormData).fields) e.key: e.value};

Future<String> _tempImage() async {
  final f = File('${Directory.systemTemp.path}/paimin_test.jpg');
  await f.writeAsBytes([0xFF, 0xD8, 0xFF, 0xD9]);
  return f.path;
}

Future<Order> _order(FakeOrderRepository repo) => repo.create(
      packageId: 1,
      uid: '812345678',
      server: 'asia',
      username: 'a',
      password: 'b',
    );

void main() {
  group('chat', () {
    test('parsing pesan dari admin', () {
      final m = ChatMessage.fromJson({
        'id': 7,
        'body': 'Halo',
        'sender': 'admin',
        'order_no': 'PMS-2026-001',
        'attachment_url': null,
        'created_at': '2026-12-03T02:00:00Z',
      });
      expect(m.id, 7);
      expect(m.fromAdmin, isTrue);
      expect(m.orderNo, 'PMS-2026-001');
    });

    test('chat tiruan menyimpan pesan dan membalas otomatis', () async {
      final repo = FakeChatRepository(replyDelay: Duration.zero);
      final first = await repo.messages();
      final sent = await repo.send(body: ' Halo admin ', orderNo: 'PMS-2026-001');
      expect(sent.body, 'Halo admin');
      expect(sent.fromAdmin, isFalse);
      await Future.delayed(const Duration(milliseconds: 10));
      final fresh = await repo.messages(afterId: first.last.id);
      expect(fresh.length, 2);
      expect(fresh.last.fromAdmin, isTrue);
      expect(await repo.unreadCount(), greaterThan(0));
      await repo.markRead();
      expect(await repo.unreadCount(), 0);
    });

    test('chat tiruan menolak pesan kosong', () {
      expect(FakeChatRepository().send(body: '  '), throwsException);
    });

    test('chat API meneruskan after_id', () async {
      final a = _Adapter(200, '{"data":[]}');
      await ApiChatRepository(_dio(a)).messages(afterId: 12);
      expect(a.last!.path, '/chat/messages');
      expect(a.last!.queryParameters['after_id'], 12);
    });

    test('chat API mengirim teks, nomor order, dan gambar', () async {
      final a = _Adapter(201,
          '{"data":{"id":3,"body":"Cek ya","sender":"user","order_no":"PMS-2026-001","attachment_url":"https://cdn/x.jpg","created_at":"2026-12-03T02:00:00Z"}}');
      final m = await ApiChatRepository(_dio(a)).send(
        body: 'Cek ya',
        orderNo: 'PMS-2026-001',
        imagePath: await _tempImage(),
      );
      expect(m.attachmentUrl, 'https://cdn/x.jpg');
      expect(a.last!.method, 'POST');
      expect(_fields(a.last!)['body'], 'Cek ya');
      expect(_fields(a.last!)['order_no'], 'PMS-2026-001');
      expect((a.last!.data as FormData).files.single.key, 'attachment');
    });

    test('chat API membaca jumlah belum dibaca', () async {
      final a = _Adapter(200, '{"data":{"count":4}}');
      expect(await ApiChatRepository(_dio(a)).unreadCount(), 4);
      expect(a.last!.path, '/chat/unread-count');
    });
  });

  group('notifikasi', () {
    test('parsing notifikasi', () {
      final n = AppNotification.fromJson({
        'id': 'abc',
        'title': 'Pembayaran diterima',
        'body': 'Masuk antrean',
        'order_no': 'PMS-2026-001',
        'read_at': null,
        'created_at': '2026-12-03T02:00:00Z',
      });
      expect(n.read, isFalse);
      expect(n.orderNo, 'PMS-2026-001');
    });

    test('notifikasi tiruan bisa ditandai dibaca', () async {
      final repo = FakeNotificationRepository();
      repo.add('Tes', 'Isi', 'PMS-2026-001');
      expect(await repo.unreadCount(), 2);
      final items = await repo.list();
      await repo.markRead(items.first.id);
      expect(await repo.unreadCount(), 1);
      await repo.markAllRead();
      expect(await repo.unreadCount(), 0);
    });

    test('notifikasi API memakai path yang benar', () async {
      final a = _Adapter(200, '{"data":{"count":2}}');
      final repo = ApiNotificationRepository(_dio(a));
      expect(await repo.unreadCount(), 2);
      await repo.markRead('abc');
      expect(a.last!.path, '/notifications/abc/read');
      await repo.markAllRead();
      expect(a.last!.path, '/notifications/read-all');
    });
  });

  group('pembayaran manual dan status', () {
    test('parsing order dengan data pembayaran', () {
      final o = Order.fromJson({
        'order_no': 'PMS-2026-002',
        'status': 'pending_payment',
        'package': {'id': 5, 'name': 'Fontaine 100%'},
        'total_amount': 175000,
        'payment': {'method': 'manual', 'status': 'pending'},
      });
      expect(o.awaitingVerification, isTrue);
      expect(displayStatus(o), 'Menunggu Verifikasi');
    });

    test('status refund dan bukti ditolak', () {
      const refunded = Order(
        orderNo: 'X',
        status: 'cancelled',
        packageName: 'P',
        total: 1,
        paymentMethod: 'gateway',
        paymentStatus: 'refunded',
      );
      const rejected = Order(
        orderNo: 'Y',
        status: 'pending_payment',
        packageName: 'P',
        total: 1,
        paymentMethod: 'manual',
        paymentStatus: 'failed',
      );
      expect(displayStatus(refunded), 'Dana Dikembalikan');
      expect(displayStatus(rejected), 'Bukti Ditolak');
      expect(rejected.hasInvoice, isFalse);
    });

    test('unggah bukti tiruan membuat order menunggu verifikasi', () async {
      final orders = FakeOrderRepository(FakeCatalogRepository());
      final notifications = FakeNotificationRepository();
      final pay = FakePaymentRepository(orders, notifications: notifications);
      final o = await _order(orders);
      await pay.uploadManualProof(o.orderNo, 'bukti.jpg');
      final d = await orders.detail(o.orderNo);
      expect(d.awaitingVerification, isTrue);
      expect(d.status, 'pending_payment');
      expect(await notifications.unreadCount(), 2);
    });

    test('bayar online tiruan mengirim notifikasi sekali', () async {
      final orders = FakeOrderRepository(FakeCatalogRepository());
      final notifications = FakeNotificationRepository();
      final pay = FakePaymentRepository(orders, notifications: notifications);
      final o = await _order(orders);
      await pay.createGateway(o.orderNo);
      await pay.status(o.orderNo);
      await pay.status(o.orderNo);
      final d = await orders.detail(o.orderNo);
      expect(d.paymentStatus, 'paid');
      expect(d.hasInvoice, isTrue);
      expect(await notifications.unreadCount(), 2);
    });

    test('API transfer manual mengirim file bukti', () async {
      final a = _Adapter(201, '{"data":{"status":"pending"}}');
      await ApiPaymentRepository(_dio(a))
          .uploadManualProof('PMS-2026-001', await _tempImage());
      expect(a.last!.path, '/orders/PMS-2026-001/payments/manual');
      expect((a.last!.data as FormData).files.single.key, 'proof');
    });

    test('API info rekening', () async {
      final a = _Adapter(200,
          '{"data":{"bank_name":"BCA","account_number":"123","account_name":"Paiminstore"}}');
      final info = await ApiPaymentRepository(_dio(a)).manualInfo();
      expect(info.bankName, 'BCA');
      expect(a.last!.path, '/payments/manual-info');
    });
  });

  group('invoice dan lampiran', () {
    test('API link invoice', () async {
      final a = _Adapter(200, '{"data":{"url":"https://x/invoice.pdf?signature=1"}}');
      final url = await ApiOrderRepository(_dio(a)).invoiceLink('PMS-2026-001');
      expect(url, contains('invoice.pdf'));
      expect(a.last!.path, '/orders/PMS-2026-001/invoice-link');
    });

    test('invoice tiruan memberi pesan jelas', () {
      final repo = FakeOrderRepository(FakeCatalogRepository());
      expect(repo.invoiceLink('X'), throwsException);
    });

    test('buat order mengirim lampiran foto', () async {
      final a = _Adapter(201,
          '{"data":{"order_no":"PMS-2026-001","status":"pending_payment","package":{"id":5,"name":"Fontaine 100%"},"total_amount":175000}}');
      await ApiOrderRepository(_dio(a)).create(
        packageId: 5,
        uid: '812345678',
        server: 'twhkmo',
        username: 'a',
        password: 'b',
        attachmentPath: await _tempImage(),
      );
      expect(_fields(a.last!)['server'], 'twhkmo');
      expect((a.last!.data as FormData).files.single.key, 'attachment');
    });
  });
}

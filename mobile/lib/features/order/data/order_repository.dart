import 'package:dio/dio.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/keep_fresh.dart';
import '../../catalog/data/catalog_repository.dart';
import '../../chat/data/chat_repository.dart';
import '../../explore/data/explore_models.dart';
import '../../notification/data/notification_repository.dart';

class Order {
  final String orderNo;
  final String status;
  final String packageName;
  final int total;
  final int? queuePosition;
  final DateTime? expiresAt;
  final String? paymentMethod;
  final String? paymentStatus;
  final String? uid;
  final String? server;
  final DateTime? createdAt;
  final int? reviewRating;
  final String? reviewComment;

  const Order({
    required this.orderNo,
    required this.status,
    required this.packageName,
    required this.total,
    this.queuePosition,
    this.expiresAt,
    this.paymentMethod,
    this.paymentStatus,
    this.uid,
    this.server,
    this.createdAt,
    this.reviewRating,
    this.reviewComment,
  });

  factory Order.fromJson(Map<String, dynamic> j) => Order(
        orderNo: j['order_no'],
        status: j['status'],
        packageName: j['package']?['name'] ?? '-',
        total: (j['total_amount'] as num).toInt(),
        queuePosition: j['queue_position'],
        expiresAt: j['expires_at'] == null
            ? null
            : DateTime.parse(j['expires_at']).toLocal(),
        paymentMethod: j['payment']?['method'],
        paymentStatus: j['payment']?['status'],
        uid: j['uid'],
        server: j['server'],
        createdAt: j['created_at'] == null
            ? null
            : DateTime.parse(j['created_at']).toLocal(),
        reviewRating: (j['review']?['rating'] as num?)?.toInt(),
        reviewComment: j['review']?['comment'],
      );

  bool get awaitingAdmin => status == 'awaiting_admin';

  bool get awaitingVerification =>
      status == 'pending_payment' &&
      paymentMethod == 'manual' &&
      paymentStatus == 'pending';

  bool get proofRejected =>
      status == 'pending_payment' &&
      paymentMethod == 'manual' &&
      paymentStatus == 'failed';

  bool get refunded => paymentStatus == 'refunded';

  bool get hasInvoice =>
      paymentStatus == 'paid' ||
      const ['queued', 'in_progress', 'completed'].contains(status);

  Order copyWith({
    String? status,
    int? queuePosition,
    int? total,
    DateTime? expiresAt,
    String? paymentMethod,
    String? paymentStatus,
    int? reviewRating,
    String? reviewComment,
  }) =>
      Order(
        orderNo: orderNo,
        status: status ?? this.status,
        packageName: packageName,
        total: total ?? this.total,
        queuePosition: queuePosition ?? this.queuePosition,
        expiresAt: expiresAt ?? this.expiresAt,
        paymentMethod: paymentMethod ?? this.paymentMethod,
        paymentStatus: paymentStatus ?? this.paymentStatus,
        uid: uid,
        server: server,
        createdAt: createdAt,
        reviewRating: reviewRating ?? this.reviewRating,
        reviewComment: reviewComment ?? this.reviewComment,
      );
}

class QueueInfo {
  final String status;
  final int? position;
  final int ordersAhead;
  final int activeBoosters;
  final int? estimateHours;

  const QueueInfo({
    required this.status,
    this.position,
    this.ordersAhead = 0,
    this.activeBoosters = 0,
    this.estimateHours,
  });

  factory QueueInfo.fromJson(Map<String, dynamic> j) => QueueInfo(
        status: j['status'],
        position: j['position'],
        ordersAhead: j['orders_ahead'] ?? 0,
        activeBoosters: j['active_boosters'] ?? 0,
        estimateHours: j['estimate_hours'],
      );
}

abstract class OrderRepository {
  Future<Order> create({
    required int packageId,
    required String uid,
    required String server,
    required String username,
    required String password,
    String? notes,
    String? attachmentPath,
  });
  Future<List<Order>> list({String? status});
  Future<Order> detail(String orderNo);
  Future<QueueInfo> queue(String orderNo);
  Future<String> invoiceLink(String orderNo);
  Future<void> review(String orderNo, int rating, String? comment);
  Future<Order> createExplore({
    required ExploreSelection selection,
    required String uid,
    required String server,
    required String username,
    required String password,
    String? notes,
    String? attachmentPath,
  });
}

class FakeOrderRepository implements OrderRepository {
  final CatalogRepository catalog;
  final Duration approvalDelay;
  final void Function(Order order, String summary)? onExploreCreated;
  final void Function(Order order)? onApproved;
  final _orders = <Order>[];

  FakeOrderRepository(
    this.catalog, {
    this.approvalDelay = const Duration(seconds: 6),
    this.onExploreCreated,
    this.onApproved,
  });

  @override
  Future<Order> createExplore({
    required ExploreSelection selection,
    required String uid,
    required String server,
    required String username,
    required String password,
    String? notes,
    String? attachmentPath,
  }) async {
    await Future.delayed(const Duration(milliseconds: 600));
    if (selection.lines.isEmpty) throw Exception('Pilih minimal satu daerah');
    final no = 'PMS-${DateTime.now().year}-'
        '${(_orders.length + 1).toString().padLeft(3, '0')}';
    final order = Order(
      orderNo: no,
      status: 'awaiting_admin',
      packageName: selection.serviceName,
      total: selection.total,
      uid: uid,
      server: server,
      createdAt: DateTime.now(),
    );
    _orders.insert(0, order);
    onExploreCreated?.call(order, selection.summary(no));
    Future.delayed(approvalDelay, () => approve(no));
    return order;
  }

  void approve(String orderNo) {
    final i = _orders.indexWhere((o) => o.orderNo == orderNo);
    if (i < 0 || _orders[i].status != 'awaiting_admin') return;
    _orders[i] = _orders[i].copyWith(
      status: 'pending_payment',
      expiresAt: DateTime.now().add(const Duration(hours: 24)),
    );
    onApproved?.call(_orders[i]);
  }

  @override
  Future<Order> create({
    required int packageId,
    required String uid,
    required String server,
    required String username,
    required String password,
    String? notes,
    String? attachmentPath,
  }) async {
    await Future.delayed(const Duration(milliseconds: 600));
    final pkg = await catalog.package(packageId);
    final no = 'PMS-${DateTime.now().year}-'
        '${(_orders.length + 1).toString().padLeft(3, '0')}';
    final order = Order(
      orderNo: no,
      status: 'pending_payment',
      packageName: pkg.name,
      total: pkg.price,
      expiresAt: DateTime.now().add(const Duration(hours: 24)),
      uid: uid,
      server: server,
      createdAt: DateTime.now(),
    );
    _orders.insert(0, order);
    return order;
  }

  @override
  Future<List<Order>> list({String? status}) async {
    await Future.delayed(const Duration(milliseconds: 300));
    return status == null
        ? List.of(_orders)
        : _orders.where((o) => o.status == status).toList();
  }

  @override
  Future<Order> detail(String orderNo) async =>
      _orders.firstWhere((o) => o.orderNo == orderNo);

  @override
  Future<QueueInfo> queue(String orderNo) async {
    await Future.delayed(const Duration(milliseconds: 300));
    final o = _orders.firstWhere((o) => o.orderNo == orderNo);
    if (o.status != 'queued') return QueueInfo(status: o.status);
    final ahead = (o.queuePosition ?? 1) - 1;
    return QueueInfo(
      status: 'queued',
      position: o.queuePosition,
      ordersAhead: ahead,
      activeBoosters: 2,
      estimateHours: (ahead * 12 / 2).ceil(),
    );
  }

  @override
  Future<String> invoiceLink(String orderNo) async {
    throw Exception('Invoice tersedia setelah aplikasi tersambung ke server');
  }

  @override
  Future<void> review(String orderNo, int rating, String? comment) async {
    await Future.delayed(const Duration(milliseconds: 300));
    final i = _orders.indexWhere((o) => o.orderNo == orderNo);
    if (i < 0 || _orders[i].status != 'completed') {
      throw Exception('Ulasan hanya bisa diberikan setelah pesanan selesai');
    }
    if (_orders[i].reviewRating != null) {
      throw Exception('Pesanan ini sudah diberi ulasan');
    }
    _orders[i] =
        _orders[i].copyWith(reviewRating: rating, reviewComment: comment);
  }

  void complete(String orderNo) {
    final i = _orders.indexWhere((o) => o.orderNo == orderNo);
    if (i >= 0) _orders[i] = _orders[i].copyWith(status: 'completed');
  }

  Future<void> markPaid(String orderNo) async {
    final i = _orders.indexWhere((o) => o.orderNo == orderNo);
    if (i < 0 || _orders[i].status != 'pending_payment') return;
    final queued = _orders.where((o) => o.status == 'queued').length;
    _orders[i] = _orders[i].copyWith(
      status: 'queued',
      queuePosition: queued + 1,
      paymentMethod: _orders[i].paymentMethod ?? 'gateway',
      paymentStatus: 'paid',
    );
  }

  void setPayment(String orderNo, String method, String status) {
    final i = _orders.indexWhere((o) => o.orderNo == orderNo);
    if (i < 0) return;
    _orders[i] =
        _orders[i].copyWith(paymentMethod: method, paymentStatus: status);
  }
}

class ApiOrderRepository implements OrderRepository {
  final Dio dio;
  ApiOrderRepository(this.dio);

  @override
  Future<Order> create({
    required int packageId,
    required String uid,
    required String server,
    required String username,
    required String password,
    String? notes,
    String? attachmentPath,
  }) =>
      guard(() async {
        final form = FormData.fromMap({
          'package_id': packageId,
          'uid': uid,
          'server': server,
          'game_username': username,
          'game_password': password,
          'accept_disclaimer': '1',
          'notes': ?notes,
          if (attachmentPath != null)
            'attachment': await MultipartFile.fromFile(attachmentPath),
        });
        final r = await dio.post('/orders', data: form);
        return Order.fromJson(r.data['data']);
      });

  @override
  Future<List<Order>> list({String? status}) => guard(() async {
        final r = await dio.get('/orders',
            queryParameters: {'status': ?status});
        return (r.data['data'] as List).map((e) => Order.fromJson(e)).toList();
      });

  @override
  Future<Order> detail(String orderNo) => guard(() async {
        final r = await dio.get('/orders/$orderNo');
        return Order.fromJson(r.data['data']);
      });

  @override
  Future<QueueInfo> queue(String orderNo) => guard(() async {
        final r = await dio.get('/orders/$orderNo/queue');
        return QueueInfo.fromJson(r.data['data']);
      });

  @override
  Future<String> invoiceLink(String orderNo) => guard(() async {
        final r = await dio.get('/orders/$orderNo/invoice-link');
        return r.data['data']['url'] as String;
      });

  @override
  Future<void> review(String orderNo, int rating, String? comment) =>
      guard(() async {
        await dio.post('/orders/$orderNo/review',
            data: {'rating': rating, 'comment': ?comment});
      });

  @override
  Future<Order> createExplore({
    required ExploreSelection selection,
    required String uid,
    required String server,
    required String username,
    required String password,
    String? notes,
    String? attachmentPath,
  }) =>
      guard(() async {
        final form = FormData.fromMap({
          'region_id': selection.region.id,
          'mode': selection.mode.value,
          for (var i = 0; i < selection.lines.length; i++) ...{
            'items[$i][area_id]': selection.lines[i].area.id,
            if (selection.lines[i].progress != null)
              'items[$i][progress]': selection.lines[i].progress,
          },
          'uid': uid,
          'server': server,
          'game_username': username,
          'game_password': password,
          'accept_disclaimer': '1',
          'notes': ?notes,
          if (attachmentPath != null)
            'attachment': await MultipartFile.fromFile(attachmentPath),
        });
        final r = await dio.post('/orders/explore', data: form);
        return Order.fromJson(r.data['data']);
      });
}

final orderRepositoryProvider = Provider<OrderRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE');
  if (!useFake) return ApiOrderRepository(ref.read(dioProvider));
  final chat = ref.read(chatRepositoryProvider);
  final notifications = ref.read(notificationRepositoryProvider);
  return FakeOrderRepository(
    ref.read(catalogRepositoryProvider),
    onExploreCreated: (order, summary) {
      if (chat is FakeChatRepository) chat.postUser(summary, order.orderNo);
    },
    onApproved: (order) {
      if (chat is FakeChatRepository) {
        chat.postPaymentRequest(order.orderNo, order.total);
      }
      if (notifications is FakeNotificationRepository) {
        notifications.add(
          'Pesanan disetujui',
          'Pesanan #${order.orderNo} disetujui admin. Silakan lanjut bayar.',
          order.orderNo,
        );
      }
    },
  );
});

final orderDetailProvider =
    FutureProvider.autoDispose.family<Order, String>((ref, orderNo) {
  return ref.watch(orderRepositoryProvider).detail(orderNo);
});

final ordersProvider = FutureProvider.autoDispose<List<Order>>((ref) {
  keepFresh(ref);
  return ref.watch(orderRepositoryProvider).list();
});

final queueProvider =
    FutureProvider.autoDispose.family<QueueInfo, String>((ref, orderNo) {
  return ref.watch(orderRepositoryProvider).queue(orderNo);
});

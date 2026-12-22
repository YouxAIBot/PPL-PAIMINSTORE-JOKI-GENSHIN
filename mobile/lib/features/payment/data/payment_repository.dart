import 'package:dio/dio.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../notification/data/notification_repository.dart';
import '../../order/data/order_repository.dart';

class GatewayLink {
  final String redirectUrl;
  const GatewayLink(this.redirectUrl);

  factory GatewayLink.fromJson(Map<String, dynamic> j) =>
      GatewayLink(j['redirect_url']);
}

class ManualInfo {
  final String bankName;
  final String accountNumber;
  final String accountName;
  final String? qrisUrl;

  const ManualInfo({
    required this.bankName,
    required this.accountNumber,
    required this.accountName,
    this.qrisUrl,
  });

  bool get hasBank => accountNumber.isNotEmpty;

  bool get ready => hasBank || qrisUrl != null;

  factory ManualInfo.fromJson(Map<String, dynamic> j) => ManualInfo(
        bankName: j['bank_name'],
        accountNumber: j['account_number'],
        accountName: j['account_name'],
        qrisUrl: j['qris_url'],
      );
}

abstract class PaymentRepository {
  Future<GatewayLink> createGateway(String orderNo);

  Future<String> status(String orderNo);

  Future<ManualInfo> manualInfo();

  Future<void> uploadManualProof(String orderNo, String imagePath);
}

class FakePaymentRepository implements PaymentRepository {
  final FakeOrderRepository orders;
  final FakeNotificationRepository? notifications;
  final _started = <String>{};

  FakePaymentRepository(this.orders, {this.notifications});

  @override
  Future<GatewayLink> createGateway(String orderNo) async {
    await Future.delayed(const Duration(milliseconds: 400));
    _started.add(orderNo);
    return GatewayLink('fake://snap/$orderNo');
  }

  @override
  Future<String> status(String orderNo) async {
    await Future.delayed(const Duration(milliseconds: 300));
    if (!_started.contains(orderNo)) return 'pending';
    final before = await orders.detail(orderNo);
    await orders.markPaid(orderNo);
    if (before.status == 'pending_payment') {
      notifications?.add(
        'Pembayaran diterima',
        'Pesanan #$orderNo sudah masuk antrean.',
        orderNo,
      );
    }
    return 'paid';
  }

  @override
  Future<ManualInfo> manualInfo() async {
    await Future.delayed(const Duration(milliseconds: 200));
    return const ManualInfo(
      bankName: 'BCA',
      accountNumber: '1234567890',
      accountName: 'Paiminstore',
    );
  }

  @override
  Future<void> uploadManualProof(String orderNo, String imagePath) async {
    await Future.delayed(const Duration(milliseconds: 600));
    orders.setPayment(orderNo, 'manual', 'pending');
    notifications?.add(
      'Bukti transfer terkirim',
      'Bukti untuk pesanan #$orderNo sedang diverifikasi admin.',
      orderNo,
    );
  }
}

class ApiPaymentRepository implements PaymentRepository {
  final Dio dio;
  ApiPaymentRepository(this.dio);

  @override
  Future<GatewayLink> createGateway(String orderNo) => guard(() async {
        final r = await dio.post('/orders/$orderNo/payments/gateway');
        return GatewayLink.fromJson(r.data['data']);
      });

  @override
  Future<String> status(String orderNo) => guard(() async {
        final r = await dio.get('/orders/$orderNo/payment');
        return r.data['data']['status'] as String;
      });

  @override
  Future<ManualInfo> manualInfo() => guard(() async {
        final r = await dio.get('/payments/manual-info');
        return ManualInfo.fromJson(r.data['data']);
      });

  @override
  Future<void> uploadManualProof(String orderNo, String imagePath) =>
      guard(() async {
        final form = FormData.fromMap({
          'proof': await MultipartFile.fromFile(imagePath),
        });
        await dio.post('/orders/$orderNo/payments/manual', data: form);
      });
}

final paymentRepositoryProvider = Provider<PaymentRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE');
  if (!useFake) return ApiPaymentRepository(ref.read(dioProvider));
  final notifications = ref.read(notificationRepositoryProvider);
  return FakePaymentRepository(
    ref.read(orderRepositoryProvider) as FakeOrderRepository,
    notifications: notifications is FakeNotificationRepository
        ? notifications
        : null,
  );
});

final manualInfoProvider = FutureProvider.autoDispose<ManualInfo>((ref) {
  return ref.watch(paymentRepositoryProvider).manualInfo();
});

Future<bool> waitPaid(
  PaymentRepository repo,
  String orderNo, {
  Duration interval = const Duration(seconds: 3),
  int maxTries = 40,
}) async {
  for (var i = 0; i < maxTries; i++) {
    final s = await repo.status(orderNo);
    if (s == 'paid') return true;
    if (s == 'failed' || s == 'expired' || s == 'refunded') return false;
    await Future.delayed(interval);
  }
  return false;
}

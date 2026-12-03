import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../../notification/data/notification_repository.dart';
import '../../order/data/order_repository.dart';
import '../data/payment_repository.dart';
import 'snap_webview.dart';

class PaymentSummaryScreen extends ConsumerStatefulWidget {
  final String orderNo;
  const PaymentSummaryScreen({super.key, required this.orderNo});

  @override
  ConsumerState<PaymentSummaryScreen> createState() =>
      _PaymentSummaryScreenState();
}

class _PaymentSummaryScreenState extends ConsumerState<PaymentSummaryScreen> {
  Timer? _timer;
  bool _busy = false;
  String _method = 'gateway';

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  String _fmt(Duration d) {
    String two(int n) => n.toString().padLeft(2, '0');
    return '${two(d.inHours)}:${two(d.inMinutes % 60)}:${two(d.inSeconds % 60)}';
  }

  Future<void> _payOnline() async {
    setState(() => _busy = true);
    final repo = ref.read(paymentRepositoryProvider);
    try {
      final link = await repo.createGateway(widget.orderNo);
      if (!mounted) return;
      final finished = await Navigator.of(context).push<bool>(
        MaterialPageRoute(builder: (_) => SnapWebView(url: link.redirectUrl)),
      );
      if (finished != true || !mounted) return;

      showSnack(context, 'Memeriksa pembayaran...');
      final paid = await waitPaid(repo, widget.orderNo);
      if (!mounted) return;
      ref.invalidate(orderDetailProvider(widget.orderNo));
      ref.invalidate(ordersProvider);
      ref.invalidate(notificationUnreadProvider);
      if (paid) {
        context.go('/orders/${widget.orderNo}/wait');
      } else {
        showSnack(context,
            'Pembayaran belum terkonfirmasi. Cek lagi di menu Pesanan.');
      }
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _payManual() async {
    await context.push('/orders/${widget.orderNo}/manual');
    if (mounted) ref.invalidate(orderDetailProvider(widget.orderNo));
  }

  Widget _option(String value, String title, String subtitle) {
    final selected = _method == value;
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(
        selected ? Icons.check_circle : Icons.circle_outlined,
        color: selected ? AppColors.accent : AppColors.textMuted,
      ),
      title: Text(title),
      subtitle: Text(subtitle),
      onTap: _busy ? null : () => setState(() => _method = value),
    );
  }

  Widget _notice(IconData icon, Color color, String text) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.1),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Row(
          children: [
            Icon(icon, color: color),
            const SizedBox(width: 12),
            Expanded(child: Text(text)),
          ],
        ),
      );

  @override
  Widget build(BuildContext context) {
    final order = ref.watch(orderDetailProvider(widget.orderNo));
    return Scaffold(
      appBar: AppBar(title: const Text('Ringkasan Pembayaran')),
      body: AsyncView(
        value: order,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderNo)),
        builder: (o) {
          final remaining = o.expiresAt?.difference(DateTime.now());
          final expired = remaining != null && remaining.isNegative;
          final waiting = o.awaitingVerification;
          return Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('#${o.orderNo}',
                    style: const TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                Text(o.packageName),
                const SizedBox(height: 4),
                Text(
                  rupiah(o.total),
                  style: Theme.of(context)
                      .textTheme
                      .headlineSmall
                      ?.copyWith(fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 12),
                if (remaining != null && !waiting)
                  Text(expired
                      ? 'Waktu pembayaran habis'
                      : 'Bayar dalam ${_fmt(remaining)}'),
                const SizedBox(height: 16),
                if (waiting)
                  _notice(
                    Icons.hourglass_top,
                    AppColors.warning,
                    'Bukti transfer sedang diverifikasi admin. '
                    'Status pesanan berubah setelah disetujui.',
                  ),
                if (o.proofRejected)
                  _notice(
                    Icons.error_outline,
                    AppColors.danger,
                    'Bukti transfer ditolak. Unggah ulang bukti yang benar '
                    'atau bayar online.',
                  ),
                if (!waiting) ...[
                  const SizedBox(height: 8),
                  _option('gateway', 'Pembayaran Online',
                      'QRIS, e-wallet, virtual account lewat Midtrans'),
                  _option('manual', 'Transfer Manual',
                      'Transfer bank lalu unggah bukti'),
                ],
                const Spacer(),
                if (waiting)
                  OutlinedButton(
                    onPressed: () => context.push(
                        '/chat?order=${Uri.encodeComponent(o.orderNo)}'),
                    child: const Text('Tanya Admin'),
                  )
                else
                  FilledButton(
                    onPressed: (_busy || expired)
                        ? null
                        : (_method == 'gateway' ? _payOnline : _payManual),
                    child: _busy
                        ? const SizedBox(
                            height: 20,
                            width: 20,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : Text(_method == 'gateway'
                            ? 'Bayar Sekarang'
                            : 'Lanjut Transfer Manual'),
                  ),
              ],
            ),
          );
        },
      ),
    );
  }
}

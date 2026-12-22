import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../../notification/data/notification_repository.dart';
import '../../order/data/order_repository.dart';
import '../../order/presentation/order_form_screen.dart';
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

  Widget _row(String label, String value, {bool strong = false}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Row(
          children: [
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  color: strong ? AppColors.text : AppColors.textMuted,
                  fontWeight: strong ? FontWeight.w700 : FontWeight.w400,
                ),
              ),
            ),
            Flexible(
              child: Text(
                value,
                textAlign: TextAlign.right,
                style: TextStyle(
                  fontSize: strong ? 21 : 15,
                  fontWeight: strong ? FontWeight.w800 : FontWeight.w600,
                  color: strong ? AppColors.accent : AppColors.text,
                ),
              ),
            ),
          ],
        ),
      );

  Widget _option(String value, String title, String subtitle) {
    final selected = _method == value;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: SurfaceCard(
        radius: 36,
        padding: const EdgeInsets.symmetric(horizontal: 26, vertical: 18),
        borderColor: selected ? AppColors.accent : null,
        onTap: _busy ? null : () => setState(() => _method = value),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(subtitle,
                      style: const TextStyle(color: AppColors.textMuted)),
                ],
              ),
            ),
            if (selected)
              const Icon(Icons.check_circle, color: AppColors.accent),
          ],
        ),
      ),
    );
  }

  Widget _notice(IconData icon, Color color, String text) => Container(
        margin: const EdgeInsets.only(bottom: 16),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.1),
          borderRadius: BorderRadius.circular(20),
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
    final o = order.asData?.value;
    final remaining = o?.expiresAt?.difference(DateTime.now());
    final expired = remaining != null && remaining.isNegative;
    final waiting =
        (o?.awaitingVerification ?? false) || (o?.awaitingAdmin ?? false);
    return Scaffold(
      appBar: PageHeader(
        fallback: '/orders',
        title: 'Pembayaran',
        subtitle: 'Order #${widget.orderNo}',
        trailing: remaining == null || waiting
            ? null
            : Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                decoration: BoxDecoration(
                  color: expired ? const Color(0xFFFDECEC) : AppColors.accentSoft,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Text(
                  expired ? 'Habis' : _fmt(remaining),
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    color: expired ? AppColors.danger : AppColors.accent,
                  ),
                ),
              ),
      ),
      body: AsyncView(
        value: order,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderNo)),
        builder: (o) => ActionLayout(
          body: ListView(
            padding: const EdgeInsets.fromLTRB(24, 24, 24, 16),
            children: [
              SurfaceCard(
                padding: const EdgeInsets.all(24),
                child: Column(
                  children: [
                    _row('Paket Layanan', o.packageName),
                    if (o.uid != null)
                      _row(
                        'UID / Server',
                        '${o.uid} (${serverLabels[o.server] ?? o.server ?? '-'})',
                      ),
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 10),
                      child: Divider(),
                    ),
                    _row('Total Pembayaran', rupiah(o.total), strong: true),
                  ],
                ),
              ),
              const SizedBox(height: 28),
              if (o.awaitingAdmin)
                _notice(
                  Icons.support_agent,
                  AppColors.warning,
                  'Pesanan menunggu konfirmasi admin. Tombol bayar muncul '
                  'di chat setelah admin menyetujui.',
                ),
              if (waiting && !o.awaitingAdmin)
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
              if (expired && !waiting)
                _notice(
                  Icons.timer_off_outlined,
                  AppColors.danger,
                  'Waktu pembayaran habis. Pesanan akan dibatalkan otomatis.',
                ),
              if (!waiting) ...[
                const Padding(
                  padding: EdgeInsets.only(left: 8, bottom: 14),
                  child: Text(
                    'Pilih Metode Pembayaran',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
                  ),
                ),
                _option('gateway', 'Pembayaran Otomatis (Midtrans)',
                    'QRIS, Virtual Account, GoPay, DANA'),
                _option('manual', 'QRIS Toko / Transfer Bank',
                    'Bayar, lalu unggah bukti untuk dicek admin'),
              ],
            ],
          ),
          action: waiting
              ? OutlinedButton(
                  onPressed: () => context.push(
                      '/chat?order=${Uri.encodeComponent(o.orderNo)}'),
                  child: const Text('Tanya Admin'),
                )
              : FilledButton(
                  onPressed: (_busy || expired)
                      ? null
                      : (_method == 'gateway' ? _payOnline : _payManual),
                  child: LoadingLabel(
                    loading: _busy,
                    text: _method == 'gateway'
                        ? 'Bayar Sekarang'
                        : 'Lanjut Bayar Manual',
                  ),
                ),
        ),
      ),
    );
  }
}

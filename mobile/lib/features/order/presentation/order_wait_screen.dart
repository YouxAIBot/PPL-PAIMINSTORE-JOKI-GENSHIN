import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../data/order_repository.dart';
import '../data/order_status.dart';

class OrderWaitScreen extends ConsumerStatefulWidget {
  final String orderNo;
  const OrderWaitScreen({super.key, required this.orderNo});

  @override
  ConsumerState<OrderWaitScreen> createState() => _OrderWaitScreenState();
}

class _OrderWaitScreenState extends ConsumerState<OrderWaitScreen> {
  static const steps = ['Dibayar', 'Antrian', 'Dikerjakan', 'Selesai'];
  Timer? _poll;
  bool _opening = false;

  @override
  void initState() {
    super.initState();
    _poll = Timer.periodic(const Duration(seconds: 30), (_) {
      ref.invalidate(orderDetailProvider(widget.orderNo));
      ref.invalidate(queueProvider(widget.orderNo));
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  String _headline(Order o, QueueInfo? q) {
    if (o.refunded) return 'Dana dikembalikan';
    switch (o.status) {
      case 'queued':
        return q?.position == null
            ? 'Menunggu antrian'
            : 'Posisi antrian ${q!.position}';
      case 'in_progress':
        return 'Sedang dikerjakan';
      case 'completed':
        return 'Pesanan selesai';
      case 'cancelled':
        return 'Pesanan dibatalkan';
      default:
        return displayStatus(o);
    }
  }

  Future<void> _invoice() async {
    setState(() => _opening = true);
    try {
      final url =
          await ref.read(orderRepositoryProvider).invoiceLink(widget.orderNo);
      final ok = await launchUrl(
        Uri.parse(url),
        mode: LaunchMode.externalApplication,
      );
      if (!ok && mounted) showSnack(context, 'Tidak bisa membuka invoice');
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _opening = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final order = ref.watch(orderDetailProvider(widget.orderNo));
    final queue = ref.watch(queueProvider(widget.orderNo)).asData?.value;
    return Scaffold(
      appBar: AppBar(title: Text('#${widget.orderNo}')),
      body: AsyncView(
        value: order,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderNo)),
        builder: (o) => SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SizedBox(height: 16),
              Text(
                _headline(o, queue),
                textAlign: TextAlign.center,
                style: Theme.of(context)
                    .textTheme
                    .headlineSmall
                    ?.copyWith(fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 8),
              Text(o.packageName, textAlign: TextAlign.center),
              Text(
                rupiah(o.total),
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppColors.textMuted),
              ),
              if (o.status == 'queued' && queue?.estimateHours != null) ...[
                const SizedBox(height: 8),
                Text(estimasi(queue!.estimateHours!),
                    textAlign: TextAlign.center),
              ],
              if (o.refunded) ...[
                const SizedBox(height: 8),
                const Text(
                  'Dana sudah dikembalikan sesuai metode pembayaran.',
                  textAlign: TextAlign.center,
                ),
              ],
              const SizedBox(height: 24),
              if (o.status != 'cancelled')
                Stepper(
                  physics: const NeverScrollableScrollPhysics(),
                  currentStep: stepOf(o.status),
                  controlsBuilder: (_, _) => const SizedBox.shrink(),
                  steps: [
                    for (var i = 0; i < steps.length; i++)
                      Step(
                        title: Text(steps[i]),
                        content: const SizedBox.shrink(),
                        isActive: i <= stepOf(o.status),
                      ),
                  ],
                ),
              const SizedBox(height: 16),
              if (o.hasInvoice)
                OutlinedButton.icon(
                  onPressed: _opening ? null : _invoice,
                  icon: const Icon(Icons.receipt_long_outlined),
                  label: const Text('Lihat Invoice'),
                ),
              const SizedBox(height: 8),
              OutlinedButton.icon(
                onPressed: () => context.push(
                    '/chat?order=${Uri.encodeComponent(o.orderNo)}'),
                icon: const Icon(Icons.chat_bubble_outline),
                label: const Text('Tanya Admin soal Pesanan Ini'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

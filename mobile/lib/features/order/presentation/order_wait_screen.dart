import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/order_repository.dart';
import '../data/order_status.dart';
import 'review_card.dart';

class OrderWaitScreen extends ConsumerStatefulWidget {
  final String orderNo;
  const OrderWaitScreen({super.key, required this.orderNo});

  @override
  ConsumerState<OrderWaitScreen> createState() => _OrderWaitScreenState();
}

class _OrderWaitScreenState extends ConsumerState<OrderWaitScreen> {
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
      appBar: PageHeader(
        fallback: '/orders',
        title: 'Status Antrian',
        subtitle: 'Order #${widget.orderNo}',
      ),
      body: AsyncView(
        value: order,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderNo)),
        builder: (o) => ActionLayout(
          body: RefreshIndicator(
            onRefresh: () async {
              ref.invalidate(orderDetailProvider(widget.orderNo));
              ref.invalidate(queueProvider(widget.orderNo));
            },
            child: ListView(
              padding: const EdgeInsets.fromLTRB(24, 24, 24, 16),
              children: [
                _StatusCard(order: o, queue: queue),
                const SizedBox(height: 28),
                if (o.status == 'cancelled')
                  Text(
                    o.refunded
                        ? 'Dana sudah dikembalikan sesuai metode pembayaran.'
                        : 'Pesanan ini dibatalkan. Hubungi admin jika ada pertanyaan.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: AppColors.textMuted),
                  )
                else
                  _Steps(order: o, queue: queue),
                if (o.status == 'completed') ...[
                  const SizedBox(height: 12),
                  ReviewCard(order: o),
                ],
                if (o.hasInvoice) ...[
                  const SizedBox(height: 12),
                  OutlinedButton.icon(
                    onPressed: _opening ? null : _invoice,
                    icon: const Icon(Icons.receipt_long_outlined),
                    label: const Text('Invoice PDF'),
                  ),
                ],
              ],
            ),
          ),
          action: FilledButton(
            onPressed: () => context
                .push('/chat?order=${Uri.encodeComponent(o.orderNo)}'),
            child: const Text('Hubungi Admin di Chat'),
          ),
        ),
      ),
    );
  }
}

class _StatusCard extends StatelessWidget {
  final Order order;
  final QueueInfo? queue;
  const _StatusCard({required this.order, required this.queue});

  @override
  Widget build(BuildContext context) {
    final o = order;
    final position = o.status == 'queued' ? queue?.position : null;
    final big = position != null
        ? '#${position.toString().padLeft(2, '0')}'
        : switch (o.status) {
            'in_progress' => 'Dikerjakan',
            'completed' => 'Selesai',
            'cancelled' => o.refunded ? 'Refund' : 'Batal',
            _ => '-',
          };
    final tone = switch (o.status) {
      'cancelled' => BadgeTone.danger,
      'completed' => BadgeTone.success,
      _ => BadgeTone.accent,
    };
    return SurfaceCard(
      radius: 36,
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 26),
      child: Column(
        children: [
          StatusBadge(displayStatus(o), tone: tone),
          const SizedBox(height: 12),
          Text(
            big,
            style: TextStyle(
              fontSize: position != null ? 64 : 36,
              fontWeight: FontWeight.w900,
              color: o.status == 'cancelled' ? AppColors.danger : AppColors.accent,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            o.packageName,
            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
          ),
          if (position != null && queue?.estimateHours != null) ...[
            const SizedBox(height: 6),
            Text(
              'Estimasi Waktu Tunggu: ~${queue!.estimateHours} Jam',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
          ],
          if (position != null) ...[
            const SizedBox(height: 4),
            Text(
              '${queue!.ordersAhead} order di depanmu • '
              '${queue!.activeBoosters} Booster aktif',
              style: const TextStyle(color: AppColors.textMuted),
            ),
          ],
          if (position == null) ...[
            const SizedBox(height: 4),
            Text(
              rupiah(o.total),
              style: const TextStyle(color: AppColors.textMuted),
            ),
          ],
        ],
      ),
    );
  }
}

class _Steps extends StatelessWidget {
  final Order order;
  final QueueInfo? queue;
  const _Steps({required this.order, required this.queue});

  @override
  Widget build(BuildContext context) {
    final current = stepOf(order.status);
    final paidVia = order.paymentMethod == 'manual'
        ? 'Lunas via transfer manual'
        : 'Lunas via Midtrans';
    final pos = queue?.position;
    final items = [
      ('Pembayaran Terverifikasi', paidVia),
      (
        pos == null || order.status != 'queued'
            ? 'Menunggu Antrian'
            : 'Menunggu Antrian (Posisi #${pos.toString().padLeft(2, '0')})',
        'Urutan otomatis berdasarkan waktu bayar',
      ),
      ('Dikerjakan Booster', 'Mohon tidak login selama proses'),
      ('Selesai', 'Invoice PDF & ulasan tersedia'),
    ];
    return Column(
      children: [
        for (var i = 0; i < items.length; i++)
          Padding(
            padding: const EdgeInsets.only(bottom: 22),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  width: 34,
                  height: 34,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: i <= current ? AppColors.accent : AppColors.surface,
                    border: Border.all(
                      color: i <= current ? AppColors.accent : AppColors.border,
                    ),
                  ),
                  child: Text(
                    '${i + 1}',
                    style: TextStyle(
                      fontWeight: FontWeight.w700,
                      color: i <= current ? Colors.white : AppColors.textMuted,
                    ),
                  ),
                ),
                const SizedBox(width: 18),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        items[i].$1,
                        style: const TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        items[i].$2,
                        style: const TextStyle(color: AppColors.textMuted),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

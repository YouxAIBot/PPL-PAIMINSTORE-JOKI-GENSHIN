import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_nav_bar.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/ui.dart';
import '../data/order_repository.dart';
import '../data/order_status.dart';
import 'order_entry_screen.dart';

class OrdersScreen extends ConsumerStatefulWidget {
  const OrdersScreen({super.key});

  @override
  ConsumerState<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends ConsumerState<OrdersScreen> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final orders = ref.watch(ordersProvider);
    return Scaffold(
      bottomNavigationBar: const AppNavBar(selected: 1),
      body: SafeArea(
        bottom: false,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(24, 28, 24, 16),
              child: Text(
                'Pesanan Saya',
                style: TextStyle(fontSize: 26, fontWeight: FontWeight.w800),
              ),
            ),
            ChipTabs(
              labels: const ['Semua', 'Menunggu', 'Dikerjakan', 'Selesai'],
              index: _tab,
              onChanged: (i) => setState(() => _tab = i),
            ),
            const SizedBox(height: 8),
            Expanded(
              child: AsyncView(
                value: orders,
                onRetry: () => ref.invalidate(ordersProvider),
                builder: (all) {
                  final items =
                      all.where((o) => matchesTab(_tab, o.status)).toList();
                  return RefreshIndicator(
                    onRefresh: () async => ref.invalidate(ordersProvider),
                    child: items.isEmpty
                        ? ListView(
                            children: const [
                              SizedBox(height: 120),
                              Center(child: Text('Belum ada pesanan')),
                            ],
                          )
                        : ListView.separated(
                            padding: const EdgeInsets.symmetric(horizontal: 24),
                            itemCount: items.length,
                            separatorBuilder: (_, _) => const Divider(),
                            itemBuilder: (_, i) => _OrderTile(order: items[i]),
                          ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

BadgeTone toneOf(Order o) {
  if (o.status == 'cancelled' || o.proofRejected) return BadgeTone.danger;
  if (o.status == 'completed') return BadgeTone.dark;
  if (o.status == 'in_progress') return BadgeTone.accent;
  if (o.awaitingVerification || o.awaitingAdmin) return BadgeTone.warning;
  return BadgeTone.muted;
}

String shortStatus(Order o) {
  if (o.refunded) return 'Refund';
  if (o.awaitingVerification) return 'Verifikasi';
  if (o.awaitingAdmin) return 'Menunggu Admin';
  return switch (o.status) {
    'pending_payment' || 'queued' => 'Menunggu',
    'in_progress' => 'Dikerjakan',
    'completed' => 'Selesai',
    'cancelled' => 'Dibatalkan',
    _ => o.status,
  };
}

String orderNote(Order o) {
  if (o.refunded) return 'Dana dikembalikan';
  if (o.awaitingVerification) return 'Menunggu verifikasi';
  if (o.proofRejected) return 'Bukti ditolak';
  if (o.awaitingAdmin) return 'Menunggu konfirmasi admin';
  return switch (o.status) {
    'pending_payment' => 'Menunggu Bayar',
    'queued' => o.queuePosition == null
        ? 'Dalam antrian'
        : 'Antrian #${o.queuePosition.toString().padLeft(2, '0')}',
    'in_progress' => 'Sedang dikerjakan',
    'completed' => 'Invoice PDF',
    'cancelled' => 'Dibatalkan',
    _ => labelOf(o.status),
  };
}

class _OrderTile extends StatelessWidget {
  final Order order;
  const _OrderTile({required this.order});

  @override
  Widget build(BuildContext context) {
    final o = order;
    final head = [
      '#${orderSingkat(o.orderNo)}',
      if (o.createdAt != null) tanggalSingkat(o.createdAt!),
    ].join(' • ');
    return InkWell(
      onTap: () => context.push(orderTarget(o)),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 18),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(head,
                      style: const TextStyle(
                          color: AppColors.textMuted, fontSize: 13)),
                  const SizedBox(height: 4),
                  Text(
                    o.packageName,
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${rupiah(o.total)} • ${orderNote(o)}',
                    style: const TextStyle(color: AppColors.textMuted),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 12),
            StatusBadge(shortStatus(o), tone: toneOf(o)),
          ],
        ),
      ),
    );
  }
}

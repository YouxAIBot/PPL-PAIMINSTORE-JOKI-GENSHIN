import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/ui.dart';
import '../data/order_repository.dart';

String orderTarget(Order o) {
  final no = Uri.encodeComponent(o.orderNo);
  if (o.awaitingAdmin) return '/chat?order=$no';
  if (o.status == 'pending_payment') return '/orders/$no/pay';
  return '/orders/$no/wait';
}

class OrderEntryScreen extends ConsumerStatefulWidget {
  final String orderNo;
  const OrderEntryScreen({super.key, required this.orderNo});

  @override
  ConsumerState<OrderEntryScreen> createState() => _OrderEntryScreenState();
}

class _OrderEntryScreenState extends ConsumerState<OrderEntryScreen> {
  bool _moved = false;

  void _move(Order o) {
    if (_moved) return;
    _moved = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.replace(orderTarget(o));
    });
  }

  @override
  Widget build(BuildContext context) {
    final order = ref.watch(orderDetailProvider(widget.orderNo));
    final ready = order.asData?.value;
    if (ready != null) _move(ready);
    return Scaffold(
      appBar: PageHeader(
        title: 'Pesanan',
        subtitle: '#${widget.orderNo}',
        fallback: '/orders',
      ),
      body: AsyncView(
        value: order,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderNo)),
        builder: (_) => const Center(child: CircularProgressIndicator()),
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/notification_repository.dart';

class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  void _refresh(WidgetRef ref) {
    ref.invalidate(notificationsProvider);
    ref.invalidate(notificationUnreadProvider);
  }

  Future<void> _readAll(BuildContext context, WidgetRef ref) async {
    try {
      await ref.read(notificationRepositoryProvider).markAllRead();
      if (context.mounted) _refresh(ref);
    } catch (e) {
      if (context.mounted) showSnack(context, errorText(e));
    }
  }

  Future<void> _open(
    BuildContext context,
    WidgetRef ref,
    AppNotification n,
  ) async {
    if (!n.read) {
      try {
        await ref.read(notificationRepositoryProvider).markRead(n.id);
        if (context.mounted) _refresh(ref);
      } catch (_) {}
    }
    if (n.orderNo != null && context.mounted) {
      context.push('/orders/${Uri.encodeComponent(n.orderNo!)}');
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final items = ref.watch(notificationsProvider);
    return Scaffold(
      appBar: PageHeader(
        title: 'Notifikasi',
        trailing: TextButton(
          onPressed: () => _readAll(context, ref),
          child: const Text('Tandai dibaca'),
        ),
      ),
      body: AsyncView(
        value: items,
        isEmpty: (l) => l.isEmpty,
        onRetry: () => _refresh(ref),
        builder: (list) => RefreshIndicator(
          onRefresh: () async => _refresh(ref),
          child: ListView.separated(
            itemCount: list.length,
            separatorBuilder: (_, _) => const Divider(height: 1),
            itemBuilder: (_, i) {
              final n = list[i];
              return ListTile(
                tileColor: n.read ? null : AppColors.accentSoft,
                leading: Icon(
                  n.read
                      ? Icons.notifications_none
                      : Icons.notifications_active,
                  color: n.read ? AppColors.textMuted : AppColors.accent,
                ),
                title: Text(
                  n.title,
                  style: TextStyle(
                    fontWeight: n.read ? FontWeight.w400 : FontWeight.w700,
                  ),
                ),
                subtitle: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (n.body.isNotEmpty) Text(n.body),
                    Text(
                      DateFormat('dd/MM/yyyy HH:mm').format(n.createdAt),
                      style: const TextStyle(fontSize: 12),
                    ),
                  ],
                ),
                onTap: () => _open(context, ref, n),
              );
            },
          ),
        ),
      ),
    );
  }
}

class NotificationBell extends ConsumerWidget {
  const NotificationBell({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final count = ref.watch(notificationUnreadProvider).asData?.value ?? 0;
    return IconButton(
      tooltip: 'Notifikasi',
      onPressed: () async {
        await context.push('/notifications');
        if (context.mounted) ref.invalidate(notificationUnreadProvider);
      },
      icon: Badge(
        isLabelVisible: count > 0,
        label: Text(count > 99 ? '99+' : '$count'),
        child: const Icon(Icons.notifications_none),
      ),
    );
  }
}

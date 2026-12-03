import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../features/chat/data/chat_repository.dart';

class AppNavBar extends ConsumerWidget {
  final int selected;
  const AppNavBar({super.key, required this.selected});

  static const _paths = ['/home', '/orders', '/chat', '/profile'];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final unread = ref.watch(chatUnreadProvider).asData?.value ?? 0;
    return NavigationBar(
      selectedIndex: selected,
      onDestinationSelected: (i) {
        if (i != selected) context.go(_paths[i]);
      },
      destinations: [
        const NavigationDestination(
            icon: Icon(Icons.home_outlined), label: 'Beranda'),
        const NavigationDestination(
            icon: Icon(Icons.receipt_long_outlined), label: 'Pesanan'),
        NavigationDestination(
          icon: Badge(
            isLabelVisible: unread > 0 && selected != 2,
            label: Text(unread > 99 ? '99+' : '$unread'),
            child: const Icon(Icons.chat_bubble_outline),
          ),
          label: 'Chat',
        ),
        const NavigationDestination(
            icon: Icon(Icons.person_outline), label: 'Profil'),
      ],
    );
  }
}

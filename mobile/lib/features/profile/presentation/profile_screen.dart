import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_nav_bar.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/data/auth_repository.dart';
import '../../order/data/order_repository.dart';
import '../data/profile_repository.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  Future<void> _logout(BuildContext context, WidgetRef ref) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Keluar'),
        content: const Text('Yakin ingin keluar dari akun ini?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Keluar'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    await ref.read(authRepositoryProvider).logout();
    if (context.mounted) context.go('/auth');
  }

  Future<void> _setVisibility(
    BuildContext context,
    WidgetRef ref,
    bool show,
  ) async {
    try {
      await ref.read(profileRepositoryProvider).setLeaderboardVisibility(show);
      ref.invalidate(profileProvider);
    } catch (e) {
      if (context.mounted) showSnack(context, errorText(e));
    }
  }

  Widget _row(String title, {VoidCallback? onTap, Color? color}) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 22),
        child: Row(
          children: [
            Expanded(
              child: Text(
                title,
                style: TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w600,
                  color: color ?? AppColors.text,
                ),
              ),
            ),
            if (color == null)
              const Icon(Icons.chevron_right, color: AppColors.textMuted),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final profile = ref.watch(profileProvider);
    final orderCount = ref.watch(ordersProvider).asData?.value.length;
    return Scaffold(
      bottomNavigationBar: const AppNavBar(selected: 3),
      body: SafeArea(
        bottom: false,
        child: AsyncView(
          value: profile,
          onRetry: () => ref.invalidate(profileProvider),
          builder: (p) => ListView(
            children: [
              Container(
                padding: const EdgeInsets.fromLTRB(24, 28, 24, 24),
                decoration: const BoxDecoration(
                  border: Border(bottom: BorderSide(color: AppColors.border)),
                ),
                child: Row(
                  children: [
                    ProfileAvatar(url: p.avatarUrl),
                    const SizedBox(width: 18),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            p.name,
                            style: const TextStyle(
                              fontSize: 20,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            orderCount == null
                                ? p.email
                                : '${p.email} • $orderCount Order',
                            style: const TextStyle(color: AppColors.textMuted),
                          ),
                          if (!p.emailVerified)
                            const Padding(
                              padding: EdgeInsets.only(top: 4),
                              child: Text(
                                'Email belum diverifikasi',
                                style: TextStyle(
                                  color: AppColors.warning,
                                  fontSize: 12,
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 24),
                child: Column(
                  children: [
                    _row('Ubah Profil', onTap: () => context.push('/profile/edit')),
                    const Divider(),
                    _row('Ganti Password',
                        onTap: () => context.push('/profile/password')),
                    const Divider(),
                    SwitchListTile(
                      contentPadding: const EdgeInsets.symmetric(vertical: 8),
                      title: const Text(
                        'Tampilkan nama di leaderboard',
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      subtitle: Text(
                        p.showOnLeaderboard
                            ? 'Nama kamu terlihat pelanggan lain'
                            : 'Kamu tampil sebagai Anonim',
                        style: const TextStyle(color: AppColors.textMuted),
                      ),
                      value: p.showOnLeaderboard,
                      onChanged: (v) => _setVisibility(context, ref, v),
                    ),
                    const Divider(),
                    _row('Keluar Akun',
                        color: AppColors.danger,
                        onTap: () => _logout(context, ref)),
                    const Divider(),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

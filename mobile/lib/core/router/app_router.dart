import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../features/auth/data/auth_repository.dart';
import '../../features/auth/presentation/auth_screen.dart';
import '../../features/auth/presentation/forgot_password_screen.dart';
import '../../features/auth/presentation/verify_email_screen.dart';
import '../../features/catalog/presentation/home_screen.dart';
import '../../features/catalog/presentation/package_detail_screen.dart';
import '../../features/catalog/presentation/package_list_screen.dart';
import '../../features/chat/presentation/chat_screen.dart';
import '../../features/explore/data/explore_models.dart';
import '../../features/explore/presentation/explore_order_screen.dart';
import '../../features/explore/presentation/explore_regions_screen.dart';
import '../../features/leaderboard/presentation/leaderboard_screen.dart';
import '../../features/notification/presentation/notifications_screen.dart';
import '../../features/order/presentation/order_entry_screen.dart';
import '../../features/order/presentation/order_form_screen.dart';
import '../../features/order/presentation/order_wait_screen.dart';
import '../../features/order/presentation/orders_screen.dart';
import '../../features/payment/presentation/manual_transfer_screen.dart';
import '../../features/payment/presentation/payment_summary_screen.dart';
import '../../features/profile/presentation/change_password_screen.dart';
import '../../features/profile/presentation/edit_profile_screen.dart';
import '../../features/profile/presentation/profile_screen.dart';

final routerProvider = Provider<GoRouter>((ref) {
  return GoRouter(
    initialLocation: '/home',
    redirect: (context, state) async {
      final logged = await ref.read(authRepositoryProvider).hasSession();
      final atAuth = state.matchedLocation.startsWith('/auth');
      if (!logged && !atAuth) return '/auth';
      if (logged && atAuth) return '/home';
      return null;
    },
    routes: [
      GoRoute(path: '/auth', builder: (_, _) => const AuthScreen()),
      GoRoute(
        path: '/auth/verify',
        redirect: (_, s) => s.extra is String ? null : '/auth',
        builder: (_, s) => VerifyEmailScreen(email: s.extra! as String),
      ),
      GoRoute(
        path: '/auth/forgot',
        builder: (_, s) =>
            ForgotPasswordScreen(email: s.extra is String ? s.extra! as String : ''),
      ),
      GoRoute(
        path: '/leaderboard',
        builder: (_, _) => const LeaderboardScreen(),
      ),
      GoRoute(path: '/home', builder: (_, _) => const HomeScreen()),
      GoRoute(
        path: '/category/:slug',
        builder: (_, s) => s.pathParameters['slug'] == exploreCategorySlug
            ? const ExploreRegionsScreen()
            : PackageListScreen(slug: s.pathParameters['slug']!),
      ),
      GoRoute(
        path: '/explore/:slug',
        builder: (_, s) => ExploreOrderScreen(slug: s.pathParameters['slug']!),
      ),
      GoRoute(
        path: '/order/explore',
        redirect: (_, s) =>
            s.extra is ExploreSelection ? null : '/category/$exploreCategorySlug',
        builder: (_, s) =>
            OrderFormScreen(explore: s.extra! as ExploreSelection),
      ),
      GoRoute(
        path: '/package/:id',
        builder: (_, s) =>
            PackageDetailScreen(id: int.parse(s.pathParameters['id']!)),
      ),
      GoRoute(
        path: '/order/new/:packageId',
        builder: (_, s) => OrderFormScreen(
          packageId: int.parse(s.pathParameters['packageId']!),
        ),
      ),
      GoRoute(
        path: '/orders/:no/pay',
        builder: (_, s) =>
            PaymentSummaryScreen(orderNo: s.pathParameters['no']!),
      ),
      GoRoute(
        path: '/orders/:no/manual',
        builder: (_, s) =>
            ManualTransferScreen(orderNo: s.pathParameters['no']!),
      ),
      GoRoute(path: '/orders', builder: (_, _) => const OrdersScreen()),
      GoRoute(
        path: '/chat',
        builder: (_, s) => ChatScreen(orderNo: s.uri.queryParameters['order']),
      ),
      GoRoute(
        path: '/notifications',
        builder: (_, _) => const NotificationsScreen(),
      ),
      GoRoute(path: '/profile', builder: (_, _) => const ProfileScreen()),
      GoRoute(path: '/profile/edit', builder: (_, _) => const EditProfileScreen()),
      GoRoute(
        path: '/profile/password',
        builder: (_, _) => const ChangePasswordScreen(),
      ),
      GoRoute(
        path: '/orders/:no',
        builder: (_, s) => OrderEntryScreen(orderNo: s.pathParameters['no']!),
      ),
      GoRoute(
        path: '/orders/:no/wait',
        builder: (_, s) => OrderWaitScreen(orderNo: s.pathParameters['no']!),
      ),
    ],
  );
});

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/ui.dart';
import '../../catalog/presentation/package_list_screen.dart';
import '../data/explore_models.dart';
import '../data/explore_repository.dart';

class ExploreRegionsScreen extends ConsumerWidget {
  const ExploreRegionsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final regions = ref.watch(exploreRegionsProvider);
    return Scaffold(
      appBar: const PageHeader(
        title: 'Joki Explore Map',
        subtitle: 'Pilih wilayah, lalu joki per daerah atau per persen',
      ),
      body: AsyncView(
        value: regions,
        isEmpty: (l) => l.isEmpty,
        onRetry: () => ref.invalidate(exploreRegionsProvider),
        builder: (list) => ListView.separated(
          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
          itemCount: list.length,
          separatorBuilder: (_, _) => const Divider(),
          itemBuilder: (_, i) => _RegionTile(region: list[i]),
        ),
      ),
    );
  }
}

class _RegionTile extends StatelessWidget {
  final ExploreRegion region;
  const _RegionTile({required this.region});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () => context.push('/explore/${region.slug}'),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 18),
        child: Row(
          children: [
            PackageIcon(name: '${region.name} 100%'),
            const SizedBox(width: 18),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    region.name,
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${region.areas.length} daerah • '
                    '${rupiah(region.pricePerPercent)}/persen',
                    style: const TextStyle(color: AppColors.textMuted),
                  ),
                ],
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                const Text(
                  'Per daerah',
                  style: TextStyle(color: AppColors.textMuted, fontSize: 12),
                ),
                Text(
                  rupiah(region.pricePerArea),
                  style: const TextStyle(
                    fontSize: 16,
                    fontWeight: FontWeight.w800,
                    color: AppColors.accent,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

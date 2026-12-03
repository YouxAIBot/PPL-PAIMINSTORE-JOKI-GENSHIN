import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/format.dart';
import '../../../core/region.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/ui.dart';
import '../data/catalog_models.dart';
import '../data/catalog_providers.dart';

class PackageListScreen extends ConsumerWidget {
  final String slug;
  const PackageListScreen({super.key, required this.slug});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final pkgs = ref.watch(packagesProvider(slug));
    final cats = ref.watch(categoriesProvider).asData?.value ?? const [];
    final cat = cats.where((c) => c.slug == slug).firstOrNull;
    final explore = slug.contains('explore');
    return Scaffold(
      appBar: PageHeader(
        title: cat?.name ?? 'Pilih Paket',
        subtitle: explore
            ? 'Pilih wilayah eksplorasi 100%'
            : (cat?.description ?? 'Pilih paket joki'),
      ),
      body: AsyncView(
        value: pkgs,
        isEmpty: (l) => l.isEmpty,
        onRetry: () => ref.invalidate(packagesProvider(slug)),
        builder: (list) => ListView.separated(
          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
          itemCount: list.length,
          separatorBuilder: (_, _) => const Divider(),
          itemBuilder: (_, i) => _PackageTile(package: list[i]),
        ),
      ),
    );
  }
}

class PackageIcon extends StatelessWidget {
  final String name;
  final double size;
  const PackageIcon({super.key, required this.name, this.size = 60});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(size * 0.25),
        border: Border.all(color: AppColors.border),
      ),
      child: Icon(packageIcon(name), color: AppColors.gold, size: size * 0.55),
    );
  }
}

class _PackageTile extends StatelessWidget {
  final Package package;
  const _PackageTile({required this.package});

  @override
  Widget build(BuildContext context) {
    final region = regionOf(package.name);
    final info = [
      'Est. ${rentangHari(package.estimatedHours)}',
      if (region != null && package.name.contains('100%')) region.element,
    ].join(' • ');
    return InkWell(
      onTap: () => context.push('/package/${package.id}'),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 20),
        child: Row(
          children: [
            PackageIcon(name: package.name),
            const SizedBox(width: 18),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    package.name,
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(info, style: const TextStyle(color: AppColors.textMuted)),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Text(
              rupiah(package.price),
              style: const TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.w800,
                color: AppColors.accent,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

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

String packageTitle(Package p) {
  final region = regionOf(p.name);
  return region != null && p.name.contains('100%') ? 'Explore ${p.name}' : p.name;
}

class PackageDetailScreen extends ConsumerWidget {
  final int id;
  const PackageDetailScreen({super.key, required this.id});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final pkg = ref.watch(packageProvider(id));
    final p = pkg.asData?.value;
    return Scaffold(
      body: AsyncView(
        value: pkg,
        onRetry: () => ref.invalidate(packageProvider(id)),
        builder: (p) => ActionLayout(
          body: SingleChildScrollView(child: _Content(package: p)),
          action: FilledButton(
            onPressed: () => context.push('/order/new/${p.id}'),
            child: const Text('Pesan Paket Ini'),
          ),
        ),
      ),
      floatingActionButtonLocation: FloatingActionButtonLocation.startTop,
      floatingActionButton: p == null
          ? Padding(
              padding: const EdgeInsets.only(top: 8),
              child: CircleIconButton(
                icon: Icons.arrow_back,
                onPressed: () => context.pop(),
              ),
            )
          : null,
    );
  }
}

class _Content extends StatelessWidget {
  final Package package;
  const _Content({required this.package});

  @override
  Widget build(BuildContext context) {
    final p = package;
    final region = p.name.contains('100%') ? regionOf(p.name) : null;
    final includes = region?.includes ??
        const [
          'Dikerjakan manual oleh booster berpengalaman',
          'Progres bisa dipantau dari menu Pesanan',
          'Bisa tanya admin kapan saja lewat Chat',
        ];
    final estimate = [
      'Estimasi pengerjaan: ${rentangHari(p.estimatedHours)}',
      if (p.tier != null) 'Tier ${p.tier}',
    ].join(' • ');
    final description = p.description ??
        (region != null
            ? 'Pengerjaan eksplorasi 100% seluruh area ${region.name} oleh '
                'booster profesional tanpa program ilegal (100% manual).'
            : 'Dikerjakan oleh booster profesional tanpa program ilegal '
                '(100% manual).');
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Hero(package: p, region: region),
        Padding(
          padding: const EdgeInsets.fromLTRB(24, 4, 24, 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Text(
                      packageTitle(p),
                      style: const TextStyle(
                        fontSize: 22,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Text(
                    rupiah(p.price),
                    style: const TextStyle(
                      fontSize: 20,
                      fontWeight: FontWeight.w800,
                      color: AppColors.accent,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              Text(estimate, style: const TextStyle(color: AppColors.textMuted)),
              const SizedBox(height: 18),
              Text(
                description,
                style: const TextStyle(fontSize: 15, height: 1.45),
              ),
              const SizedBox(height: 20),
              const Divider(),
              const SizedBox(height: 18),
              const Text(
                'Yang Termasuk:',
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 10),
              for (final item in includes)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(Icons.check, size: 18, color: AppColors.textMuted),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          item,
                          style: const TextStyle(color: AppColors.textMuted),
                        ),
                      ),
                    ],
                  ),
                ),
              const SizedBox(height: 8),
              const Divider(),
              const SizedBox(height: 18),
              Text(
                region != null
                    ? 'Syarat: Minimal AR 35 & tidak login saat status order Dikerjakan.'
                    : 'Syarat: Tidak login saat status order Dikerjakan.',
                style: const TextStyle(
                  color: AppColors.textMuted,
                  fontWeight: FontWeight.w500,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Hero extends StatelessWidget {
  final Package package;
  final RegionStyle? region;
  const _Hero({required this.package, required this.region});

  @override
  Widget build(BuildContext context) {
    final color = region?.color ?? AppColors.accent;
    final top = MediaQuery.of(context).padding.top;
    return SizedBox(
      height: 260 + top,
      child: Stack(
        fit: StackFit.expand,
        children: [
          DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [
                  Color.lerp(color, Colors.white, 0.55)!,
                  color,
                ],
              ),
            ),
          ),
          Positioned(
            right: -30,
            bottom: 30,
            child: Icon(
              packageIcon(package.name),
              size: 220,
              color: Colors.white.withValues(alpha: 0.28),
            ),
          ),
          const Positioned(
            left: -20,
            bottom: 20,
            child: Icon(Icons.landscape, size: 160, color: Color(0x26FFFFFF)),
          ),
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                stops: [0.65, 1],
                colors: [Color(0x00FFFFFF), Colors.white],
              ),
            ),
          ),
          Positioned(
            top: top + 16,
            left: 20,
            right: 20,
            child: Row(
              children: [
                CircleIconButton(
                  icon: Icons.arrow_back,
                  onPressed: () => context.pop(),
                ),
                const Spacer(),
                if (region != null)
                  Container(
                    padding:
                        const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
                    decoration: BoxDecoration(
                      color: AppColors.accent,
                      borderRadius: BorderRadius.circular(24),
                    ),
                    child: Text(
                      'Region: ${region!.name}',
                      style: const TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

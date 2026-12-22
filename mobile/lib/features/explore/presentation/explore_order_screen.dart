import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/ui.dart';
import '../data/explore_models.dart';
import '../data/explore_repository.dart';

class ExploreOrderScreen extends ConsumerWidget {
  final String slug;
  const ExploreOrderScreen({super.key, required this.slug});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final regions = ref.watch(exploreRegionsProvider);
    final region = regions.asData?.value
        .where((r) => r.slug == slug)
        .firstOrNull;
    return Scaffold(
      appBar: PageHeader(
        title: region == null ? 'Explore Map' : 'Explore ${region.name}',
        subtitle: 'Pilih daerah yang mau dijoki',
        fallback: '/category/joki-explore-map',
      ),
      body: AsyncView(
        value: regions,
        onRetry: () => ref.invalidate(exploreRegionsProvider),
        builder: (_) => region == null
            ? const Center(child: Text('Wilayah tidak ditemukan'))
            : _ExploreForm(region: region),
      ),
    );
  }
}

class _ExploreForm extends StatefulWidget {
  final ExploreRegion region;
  const _ExploreForm({required this.region});

  @override
  State<_ExploreForm> createState() => _ExploreFormState();
}

class _ExploreFormState extends State<_ExploreForm> {
  ExploreMode _mode = ExploreMode.area;
  final Map<int, int?> _picked = {};
  final Map<int, TextEditingController> _ctrl = {};
  bool _tried = false;

  @override
  void dispose() {
    for (final c in _ctrl.values) {
      c.dispose();
    }
    super.dispose();
  }

  TextEditingController _controllerFor(int id) =>
      _ctrl.putIfAbsent(id, TextEditingController.new);

  void _toggle(ExploreArea area, bool on) {
    setState(() {
      if (on) {
        _picked[area.id] = int.tryParse(_controllerFor(area.id).text);
      } else {
        _picked.remove(area.id);
      }
    });
  }

  void _setProgress(ExploreArea area, String text) {
    setState(() => _picked[area.id] = int.tryParse(text));
  }

  void _next(ExploreQuote quote) {
    setState(() => _tried = true);
    if (!quote.valid) return;
    context.push(
      '/order/explore',
      extra: ExploreSelection(
        region: widget.region,
        mode: _mode,
        lines: quote.lines,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final region = widget.region;
    final quote = quoteExplore(region, _mode, _picked);
    final perArea = _mode == ExploreMode.area;
    final rule = perArea
        ? 'Cukup centang daerah yang mau dijoki. Harga tetap '
            '${rupiah(region.pricePerArea)} per daerah.\n'
            'Khusus daerah yang progresnya masih ${region.maxAreaProgress}% '
            'ke bawah. Kalau sudah di atas ${region.maxAreaProgress}%, '
            'pakai Joki per Persen.'
        : 'Isi progres sekarang tiap daerah (lihat di menu peta Genshin). '
            'Kami joki sisanya sampai 100%.\n'
            'Harga = (100% − progres sekarang) × '
            '${rupiah(region.pricePerPercent)}.\n'
            'Contoh: progres 70% → sisa 30% × '
            '${rupiah(region.pricePerPercent)} = '
            '${rupiah(30 * region.pricePerPercent)}.';
    return ActionLayout(
      body: ListView(
        padding: const EdgeInsets.fromLTRB(24, 20, 24, 16),
        children: [
          PillTabs(
            labels: const ['Joki per Daerah', 'Joki per Persen'],
            index: _mode.index,
            onChanged: (i) => setState(() => _mode = ExploreMode.values[i]),
          ),
          const SizedBox(height: 16),
          SurfaceCard(
            padding: const EdgeInsets.all(16),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(Icons.info_outline, color: AppColors.accent),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    rule,
                    style: const TextStyle(color: AppColors.textMuted),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          for (final area in region.areas)
            _AreaRow(
              area: area,
              mode: _mode,
              pricePerPercent: region.pricePerPercent,
              selected: _picked.containsKey(area.id),
              controller: _controllerFor(area.id),
              line: quote.lines
                  .where((l) => l.area.id == area.id)
                  .firstOrNull,
              error: _picked.containsKey(area.id) &&
                      (_tried || _picked[area.id] != null)
                  ? quote.errors[area.id]
                  : null,
              onToggle: (v) => _toggle(area, v),
              onChanged: (t) => _setProgress(area, t),
            ),
          if (_tried && _picked.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 8),
              child: Text(
                'Pilih minimal satu daerah',
                style: TextStyle(color: AppColors.danger),
              ),
            ),
        ],
      ),
      action: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Text(
                '${quote.lines.length} daerah',
                style: const TextStyle(color: AppColors.textMuted),
              ),
              const Spacer(),
              Text(
                rupiah(quote.total),
                style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w800,
                  color: AppColors.accent,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          FilledButton(
            onPressed: () => _next(quote),
            child: const Text('Lanjut Isi Data Akun'),
          ),
        ],
      ),
    );
  }
}

class _AreaRow extends StatelessWidget {
  final ExploreArea area;
  final ExploreMode mode;
  final int pricePerPercent;
  final bool selected;
  final TextEditingController controller;
  final ExploreLine? line;
  final String? error;
  final ValueChanged<bool> onToggle;
  final ValueChanged<String> onChanged;

  const _AreaRow({
    required this.area,
    required this.mode,
    required this.pricePerPercent,
    required this.selected,
    required this.controller,
    required this.line,
    required this.error,
    required this.onToggle,
    required this.onChanged,
  });

  String? get _detail {
    final l = line;
    if (l == null) return null;
    if (l.progress == null) return rupiah(l.price);
    final rest = 100 - l.progress!;
    return 'Progres ${l.progress}% → sisa $rest% × '
        '${rupiah(pricePerPercent)} = ${rupiah(l.price)}';
  }

  @override
  Widget build(BuildContext context) {
    final perPercent = mode == ExploreMode.percent;
    final detail = _detail;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: SurfaceCard(
        padding: const EdgeInsets.fromLTRB(8, 8, 16, 8),
        borderColor: selected ? AppColors.accent : null,
        onTap: perPercent ? null : () => onToggle(!selected),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Checkbox(
                  value: selected,
                  onChanged: (v) => onToggle(v ?? false),
                ),
                Expanded(
                  child: GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: () => onToggle(!selected),
                    child: Text(
                      area.name,
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ),
                if (perPercent && selected)
                  SizedBox(
                    width: 96,
                    child: TextField(
                      controller: controller,
                      keyboardType: TextInputType.number,
                      textAlign: TextAlign.center,
                      inputFormatters: [
                        FilteringTextInputFormatter.digitsOnly,
                        LengthLimitingTextInputFormatter(2),
                      ],
                      decoration: const InputDecoration(
                        labelText: 'Sekarang',
                        hintText: '0',
                        suffixText: '%',
                        isDense: true,
                        contentPadding: EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 12,
                        ),
                      ),
                      onChanged: onChanged,
                    ),
                  ),
              ],
            ),
            if (selected && (error != null || detail != null))
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 0, 0, 6),
                child: Text(
                  error ?? detail!,
                  style: TextStyle(
                    color: error != null ? AppColors.danger : AppColors.accent,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

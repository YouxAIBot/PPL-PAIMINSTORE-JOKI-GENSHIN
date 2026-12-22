const exploreCategorySlug = 'joki-explore-map';

class ExploreArea {
  final int id;
  final String name;
  const ExploreArea({required this.id, required this.name});

  factory ExploreArea.fromJson(Map<String, dynamic> j) =>
      ExploreArea(id: (j['id'] as num).toInt(), name: j['name']);
}

class ExploreRegion {
  final int id;
  final String name;
  final String slug;
  final int pricePerArea;
  final int pricePerPercent;
  final int maxAreaProgress;
  final List<ExploreArea> areas;

  const ExploreRegion({
    required this.id,
    required this.name,
    required this.slug,
    required this.pricePerArea,
    required this.pricePerPercent,
    required this.areas,
    this.maxAreaProgress = 60,
  });

  factory ExploreRegion.fromJson(Map<String, dynamic> j) => ExploreRegion(
        id: (j['id'] as num).toInt(),
        name: j['name'],
        slug: j['slug'],
        pricePerArea: (j['price_per_area'] as num).toInt(),
        pricePerPercent: (j['price_per_percent'] as num).toInt(),
        maxAreaProgress: (j['max_area_progress'] as num?)?.toInt() ?? 60,
        areas: ((j['areas'] as List?) ?? const [])
            .map((e) => ExploreArea.fromJson(e))
            .toList(),
      );
}

enum ExploreMode {
  area('area', 'Per Daerah'),
  percent('percent', 'Per Persen');

  final String value;
  final String label;
  const ExploreMode(this.value, this.label);
}

class ExploreLine {
  final ExploreArea area;
  final int? progress;
  final int price;
  const ExploreLine({
    required this.area,
    required this.progress,
    required this.price,
  });
}

class ExploreQuote {
  final List<ExploreLine> lines;
  final Map<int, String> errors;

  const ExploreQuote({required this.lines, required this.errors});

  int get total => lines.fold(0, (sum, l) => sum + l.price);

  bool get valid => errors.isEmpty && lines.isNotEmpty;
}

ExploreQuote quoteExplore(
  ExploreRegion region,
  ExploreMode mode,
  Map<int, int?> picked,
) {
  final lines = <ExploreLine>[];
  final errors = <int, String>{};
  for (final area in region.areas) {
    if (!picked.containsKey(area.id)) continue;
    if (mode == ExploreMode.area) {
      lines.add(
        ExploreLine(area: area, progress: null, price: region.pricePerArea),
      );
      continue;
    }
    final progress = picked[area.id];
    if (progress == null) {
      errors[area.id] = 'Isi progres sekarang';
      continue;
    }
    if (progress < 0 || progress > 99) {
      errors[area.id] = 'Progres 0 sampai 99%';
      continue;
    }
    final price = (100 - progress) * region.pricePerPercent;
    lines.add(ExploreLine(area: area, progress: progress, price: price));
  }
  return ExploreQuote(lines: lines, errors: errors);
}

class ExploreSelection {
  final ExploreRegion region;
  final ExploreMode mode;
  final List<ExploreLine> lines;

  const ExploreSelection({
    required this.region,
    required this.mode,
    required this.lines,
  });

  int get total => lines.fold(0, (sum, l) => sum + l.price);

  String get serviceName => 'Explore ${region.name} (${mode.label})';

  String summary(String orderNo) {
    final rows = lines.map((l) => l.progress == null
        ? '- ${l.area.name}'
        : '- ${l.area.name}: progres sekarang ${l.progress}%, '
            'sisa ${100 - l.progress!}% dijoki sampai 100%');
    return [
      'Halo admin, saya pesan $serviceName #$orderNo.',
      ...rows,
    ].join('\n');
  }
}

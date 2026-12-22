import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import 'explore_models.dart';

abstract class ExploreRepository {
  Future<List<ExploreRegion>> regions();
}

class FakeExploreRepository implements ExploreRepository {
  static const _data = [
    ('Mondstadt', 35000, 500, [
      'Starfell Valley',
      'Galesong Hill',
      'Windwail Highland',
      'Brightcrown Mountains',
      'Dragonspine',
    ]),
    ('Liyue', 35000, 500, [
      'Bishui Plain',
      'Qiongji Estuary',
      'Minlin',
      'Lisha',
      'Sea of Clouds',
      'The Chasm',
      'The Chasm: Underground Mines',
      'Chenyu Vale',
    ]),
    ('Inazuma', 40000, 1000, [
      'Narukami Island',
      'Kannazuka',
      'Yashiori Island',
      'Watatsumi Island',
      'Seirai Island',
      'Tsurumi Island',
      'Enkanomiya',
    ]),
    ('Sumeru', 45000, 1500, [
      'Avidya Forest',
      'Lokapala Jungle',
      'Ardravi Valley',
      'Ashavan Realm',
      'Vissudha Field',
      'Lost Nursery',
      'Desert of Hadramaveth',
      'Land of Lower Setekh',
      'Land of Upper Setekh',
      'Girdle of the Sands',
    ]),
    ('Fontaine', 45000, 1500, [
      'Court of Fontaine Region',
      'Belleau Region',
      'Beryl Region',
      'Liffey Region',
      'Erinnyes Forest',
      'Morte Region',
      'Sea of Bygone Eras',
      'Nostoi Region',
    ]),
    ('Natlan', 45000, 2000, [
      'Tequemecan Valley',
      'Toyac Springs',
      'Coatepec Mountain',
      'Basin of Unnumbered Flames',
      'Tezcatepetonco Range',
      'Ochkanatlan',
      'Atocpan',
    ]),
    ('Nod-Krai', 45000, 2000, [
      'Nod-Krai Area 1',
      'Nod-Krai Area 2',
      'Nod-Krai Area 3',
    ]),
    ('Snezhnaya', 50000, 2500, [
      'Snezhnaya Area 1',
      'Snezhnaya Area 2',
      'Snezhnaya Area 3',
    ]),
  ];

  static List<ExploreRegion> build() {
    var areaId = 0;
    return [
      for (var i = 0; i < _data.length; i++)
        ExploreRegion(
          id: i + 1,
          name: _data[i].$1,
          slug: _data[i].$1.toLowerCase(),
          pricePerArea: _data[i].$2,
          pricePerPercent: _data[i].$3,
          areas: [
            for (final name in _data[i].$4)
              ExploreArea(id: ++areaId, name: name),
          ],
        ),
    ];
  }

  @override
  Future<List<ExploreRegion>> regions() async {
    await Future.delayed(const Duration(milliseconds: 300));
    return build();
  }
}

class ApiExploreRepository implements ExploreRepository {
  final Dio dio;
  ApiExploreRepository(this.dio);

  @override
  Future<List<ExploreRegion>> regions() => guard(() async {
        final r = await dio.get('/explore/regions');
        return (r.data['data'] as List)
            .map((e) => ExploreRegion.fromJson(e))
            .toList();
      });
}

final exploreRepositoryProvider = Provider<ExploreRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE', defaultValue: true);
  return useFake
      ? FakeExploreRepository()
      : ApiExploreRepository(ref.read(dioProvider));
});

final exploreRegionsProvider = FutureProvider<List<ExploreRegion>>((ref) {
  return ref.watch(exploreRepositoryProvider).regions();
});

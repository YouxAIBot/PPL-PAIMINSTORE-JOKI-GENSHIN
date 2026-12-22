import 'package:dio/dio.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'catalog_models.dart';

abstract class CatalogRepository {
  Future<List<Category>> categories();
  Future<List<Package>> packages(String slug);
  Future<Package> package(int id);
}

class FakeCatalogRepository implements CatalogRepository {
  static const _cats = [
    Category(
      id: 1,
      name: 'Joki Explore Map',
      slug: 'joki-explore-map',
      description: 'Per daerah atau per persen, Mondstadt hingga Snezhnaya',
    ),
    Category(
      id: 2,
      name: 'Joki Satuan',
      slug: 'joki-satuan',
      description: 'Oculus, Teleport, Spiral Abyss, Imaginarium',
    ),
    Category(
      id: 3,
      name: 'Joki Quest',
      slug: 'joki-quest',
      description: 'Quest Archon, Story Character, Hangout',
    ),
  ];

  static const Map<String, List<Package>> _pkgs = {
    'joki-explore-map': <Package>[],
    'joki-satuan': [
      Package(id: 9, name: 'Spiral Abyss Floor 9-12', price: 45000, estimatedHours: 12),
    ],
    'joki-quest': [
      Package(id: 10, name: 'Quest Archon Fontaine', price: 60000, estimatedHours: 24),
    ],
  };

  @override
  Future<List<Category>> categories() async {
    await Future.delayed(const Duration(milliseconds: 400));
    return _cats;
  }

  @override
  Future<List<Package>> packages(String slug) async {
    await Future.delayed(const Duration(milliseconds: 400));
    return _pkgs[slug] ?? [];
  }

  @override
  Future<Package> package(int id) async {
    await Future.delayed(const Duration(milliseconds: 200));
    return _pkgs.values.expand((e) => e).firstWhere((p) => p.id == id);
  }
}

class ApiCatalogRepository implements CatalogRepository {
  final Dio dio;
  ApiCatalogRepository(this.dio);

  @override
  Future<List<Category>> categories() => guard(() async {
        final r = await dio.get('/categories');
        return (r.data['data'] as List).map((e) => Category.fromJson(e)).toList();
      });

  @override
  Future<List<Package>> packages(String slug) => guard(() async {
        final r = await dio.get('/categories/$slug/packages');
        return (r.data['data'] as List).map((e) => Package.fromJson(e)).toList();
      });

  @override
  Future<Package> package(int id) => guard(() async {
        final r = await dio.get('/packages/$id');
        return Package.fromJson(r.data['data']);
      });
}

final catalogRepositoryProvider = Provider<CatalogRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE', defaultValue: true);
  return useFake ? FakeCatalogRepository() : ApiCatalogRepository(ref.read(dioProvider));
});

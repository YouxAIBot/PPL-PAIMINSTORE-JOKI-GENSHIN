import 'package:flutter_test/flutter_test.dart';
import 'package:paiminstore_mobile/core/format.dart';
import 'package:paiminstore_mobile/features/catalog/data/catalog_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_repository.dart';
import 'package:paiminstore_mobile/features/order/presentation/order_form_screen.dart';

void main() {
  test('rupiah memakai pemisah titik', () {
    expect(rupiah(175000), contains('175.000'));
  });

  test('estimasi jam dan hari', () {
    expect(estimasi(12), 'Est. 12 jam');
    expect(estimasi(60), 'Est. ±3 hari');
  });

  test('repository tiruan memuat paket dari kategori', () async {
    final repo = FakeCatalogRepository();
    expect(await repo.packages('joki-explore-map'), isEmpty);
    final pkgs = await repo.packages('joki-satuan');
    expect(pkgs.single.name, 'Spiral Abyss Floor 9-12');
  });

  test('detail paket Quest Archon Fontaine memiliki harga 60000', () async {
    final p = await FakeCatalogRepository().package(10);
    expect(p.name, 'Quest Archon Fontaine');
    expect(p.price, 60000);
  });

  test('order tiruan memakai nama dan harga paket', () async {
    final repo = FakeOrderRepository(FakeCatalogRepository());
    final o = await repo.create(
      packageId: 10,
      uid: '812345678',
      server: 'asia',
      username: 'akun@example.com',
      password: 'rahasia123',
    );
    expect(o.status, 'pending_payment');
    expect(o.packageName, 'Quest Archon Fontaine');
    expect(o.total, 60000);
    expect(o.orderNo, startsWith('PMS-'));
    expect((await repo.list()).length, 1);
  });

  test('validasi UID harus 9 atau 10 digit', () {
    expect(validateUid('812345678'), isNull);
    expect(validateUid('1234'), isNotNull);
    expect(validateUid('abc123456'), isNotNull);
    expect(validateUid(null), isNotNull);
  });
}

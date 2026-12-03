import 'package:flutter_test/flutter_test.dart';
import 'package:paiminstore_mobile/core/format.dart';
import 'package:paiminstore_mobile/core/region.dart';
import 'package:paiminstore_mobile/features/catalog/data/catalog_models.dart';
import 'package:paiminstore_mobile/features/catalog/presentation/package_detail_screen.dart';
import 'package:paiminstore_mobile/features/chat/data/chat_repository.dart';
import 'package:paiminstore_mobile/features/order/data/order_repository.dart';
import 'package:paiminstore_mobile/features/order/presentation/orders_screen.dart';

void main() {
  test('rentang hari dari jam estimasi', () {
    expect(rentangHari(12), '12 Jam');
    expect(rentangHari(36), '1–2 Hari');
    expect(rentangHari(60), '2–3 Hari');
    expect(rentangHari(72), '3 Hari');
  });

  test('tanggal singkat', () {
    final now = DateTime(2026, 12, 3, 10);
    expect(tanggalSingkat(DateTime(2026, 12, 3, 1), now: now), 'Hari Ini');
    expect(tanggalSingkat(DateTime(2026, 12, 2, 23), now: now), 'Kemarin');
    expect(tanggalSingkat(DateTime(2026, 10, 12), now: now), '12 Okt');
  });

  test('nomor order singkat', () {
    expect(orderSingkat('PMS-2026-089'), 'PMS-089');
    expect(orderSingkat('X1'), 'X1');
  });

  test('wilayah dan elemen dari nama paket', () {
    expect(regionOf('Fontaine 100%')?.element, 'Hydro');
    expect(regionOf('Nod-Krai 100%')?.element, 'Frost');
    expect(regionOf('Spiral Abyss Floor 9-12'), isNull);
    expect(regionOf('Liyue 100%')!.includes.length, 3);
  });

  test('judul paket eksplorasi', () {
    const explore = Package(id: 5, name: 'Fontaine 100%', price: 1, estimatedHours: 1);
    const quest = Package(id: 10, name: 'Quest Archon Fontaine', price: 1, estimatedHours: 1);
    expect(packageTitle(explore), 'Explore Fontaine 100%');
    expect(packageTitle(quest), 'Quest Archon Fontaine');
  });

  test('kategori membaca deskripsi', () {
    final c = Category.fromJson({
      'id': 1,
      'name': 'Joki Explore Map',
      'slug': 'joki-explore-map',
      'description': '8 Wilayah',
    });
    expect(c.description, '8 Wilayah');
  });

  test('ringkasan status di daftar pesanan', () {
    const queued = Order(
      orderNo: 'PMS-2026-089',
      status: 'queued',
      packageName: 'Fontaine 100%',
      total: 175000,
      queuePosition: 4,
    );
    expect(shortStatus(queued), 'Menunggu');
    expect(orderNote(queued), 'Antrian #04');
    const unpaid = Order(
      orderNo: 'PMS-2026-088',
      status: 'pending_payment',
      packageName: 'Spiral Abyss Floor 9-12',
      total: 45000,
    );
    expect(orderNote(unpaid), 'Menunggu Bayar');
  });

  test('order membaca uid, server, dan tanggal', () {
    final o = Order.fromJson({
      'order_no': 'PMS-2026-089',
      'status': 'queued',
      'package': {'id': 5, 'name': 'Fontaine 100%'},
      'total_amount': 175000,
      'uid': '819204512',
      'server': 'asia',
      'created_at': '2026-12-03T02:00:00Z',
    });
    expect(o.uid, '819204512');
    expect(o.server, 'asia');
    expect(o.createdAt, isNotNull);
  });

  test('chat tiruan menandai pesan pengguna dibaca saat admin membalas', () async {
    final repo = FakeChatRepository(replyDelay: Duration.zero);
    final sent = await repo.send(body: 'Halo');
    expect(sent.readAt, isNull);
    await Future.delayed(const Duration(milliseconds: 10));
    final all = await repo.messages();
    expect(all.firstWhere((m) => m.id == sent.id).readAt, isNotNull);
  });
}

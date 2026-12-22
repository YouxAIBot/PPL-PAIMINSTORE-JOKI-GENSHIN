import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:paiminstore_mobile/core/keep_fresh.dart';
import 'package:paiminstore_mobile/core/storage/token_storage.dart';

Future<void> tunggu() => Future<void>.delayed(const Duration(milliseconds: 20));

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    TokenStorage.resetCache();
  });

  test('data lama langsung tampil lalu diperbarui di belakang', () async {
    var calls = 0;
    final provider = FutureProvider.autoDispose<int>((ref) async {
      keepFresh(ref);
      return ++calls;
    });
    final container = ProviderContainer();
    addTearDown(container.dispose);

    final first = container.listen(provider, (_, _) {});
    await tunggu();
    expect(first.read().value, 1);
    first.close();
    await tunggu();

    final second = container.listen(provider, (_, _) {});
    expect(second.read().value, 1);
    await tunggu();
    expect(second.read().value, 2);
    expect(calls, 2);
  });

  test('data dibuang saat keluar dari akun', () async {
    final provider = FutureProvider.autoDispose<int>((ref) async {
      keepFresh(ref);
      return 1;
    });
    final container = ProviderContainer();
    addTearDown(container.dispose);

    final first = container.listen(provider, (_, _) {});
    await tunggu();
    first.close();
    await TokenStorage().clear();
    await tunggu();

    final second = container.listen(provider, (_, _) {});
    expect(second.read().hasValue, isFalse);
  });
}

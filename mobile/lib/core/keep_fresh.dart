import 'dart:async';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'storage/token_storage.dart';

void keepFresh(Ref ref) {
  final link = ref.keepAlive();
  final session = TokenStorage.changes.listen((_) => link.close());
  ref.onDispose(() => session.cancel());

  var idle = false;
  ref.onCancel(() => idle = true);
  ref.onResume(() {
    if (!idle) return;
    idle = false;
    scheduleMicrotask(() {
      if (ref.mounted) ref.invalidateSelf();
    });
  });
}

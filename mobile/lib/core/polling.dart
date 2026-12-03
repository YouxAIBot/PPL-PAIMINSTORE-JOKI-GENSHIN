import 'dart:async';
import 'package:flutter_riverpod/flutter_riverpod.dart';

Stream<T> pollEvery<T>(Ref ref, Duration interval, Future<T> Function() load) {
  final controller = StreamController<T>();
  Future<void> tick() async {
    try {
      final value = await load();
      if (!controller.isClosed) controller.add(value);
    } catch (_) {}
  }

  tick();
  final timer = Timer.periodic(interval, (_) => tick());
  ref.onDispose(() {
    timer.cancel();
    controller.close();
  });
  return controller.stream;
}

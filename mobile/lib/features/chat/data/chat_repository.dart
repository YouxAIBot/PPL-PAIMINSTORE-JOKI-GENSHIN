import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_error.dart';
import '../../../core/network/dio_provider.dart';
import '../../../core/polling.dart';

class ChatMessage {
  final int id;
  final String body;
  final String? attachmentUrl;
  final bool fromAdmin;
  final String? orderNo;
  final DateTime createdAt;
  final DateTime? readAt;
  final String type;
  final String? orderStatus;
  final int? orderTotal;

  const ChatMessage({
    required this.id,
    required this.body,
    required this.fromAdmin,
    required this.createdAt,
    this.attachmentUrl,
    this.orderNo,
    this.readAt,
    this.type = 'text',
    this.orderStatus,
    this.orderTotal,
  });

  bool get isPaymentRequest => type == 'payment_request' && orderNo != null;

  factory ChatMessage.fromJson(Map<String, dynamic> j) => ChatMessage(
        id: (j['id'] as num).toInt(),
        body: (j['body'] as String?) ?? '',
        attachmentUrl: j['attachment_url'],
        fromAdmin: j['sender'] == 'admin',
        orderNo: j['order_no'],
        createdAt: DateTime.parse(j['created_at']).toLocal(),
        readAt: j['read_at'] == null
            ? null
            : DateTime.parse(j['read_at']).toLocal(),
        type: (j['type'] as String?) ?? 'text',
        orderStatus: j['order']?['status'],
        orderTotal: (j['order']?['total_amount'] as num?)?.toInt(),
      );

  ChatMessage markedRead(DateTime at) => ChatMessage(
        id: id,
        body: body,
        fromAdmin: fromAdmin,
        createdAt: createdAt,
        attachmentUrl: attachmentUrl,
        orderNo: orderNo,
        readAt: readAt ?? at,
        type: type,
        orderStatus: orderStatus,
        orderTotal: orderTotal,
      );
}

abstract class ChatRepository {
  Future<List<ChatMessage>> messages({int? afterId});
  Future<ChatMessage> send({String? body, String? imagePath, String? orderNo});
  Future<void> markRead();
  Future<int> unreadCount();
}

class FakeChatRepository implements ChatRepository {
  final Duration replyDelay;
  final _items = <ChatMessage>[];
  int _seq = 0;
  int _unread = 1;

  FakeChatRepository({this.replyDelay = const Duration(seconds: 2)}) {
    _items.add(ChatMessage(
      id: ++_seq,
      body: 'Halo! Ada yang bisa kami bantu?',
      fromAdmin: true,
      createdAt: DateTime.now(),
    ));
  }

  @override
  Future<List<ChatMessage>> messages({int? afterId}) async {
    await Future.delayed(const Duration(milliseconds: 200));
    return _items.where((m) => afterId == null || m.id > afterId).toList();
  }

  @override
  Future<ChatMessage> send({
    String? body,
    String? imagePath,
    String? orderNo,
  }) async {
    if ((body == null || body.trim().isEmpty) && imagePath == null) {
      throw Exception('Pesan tidak boleh kosong');
    }
    await Future.delayed(const Duration(milliseconds: 300));
    final m = ChatMessage(
      id: ++_seq,
      body: body?.trim() ?? '',
      attachmentUrl: imagePath,
      fromAdmin: false,
      orderNo: orderNo,
      createdAt: DateTime.now(),
    );
    _items.add(m);
    Future.delayed(replyDelay, () {
      final now = DateTime.now();
      for (var i = 0; i < _items.length; i++) {
        if (!_items[i].fromAdmin) _items[i] = _items[i].markedRead(now);
      }
      _items.add(ChatMessage(
        id: ++_seq,
        body: 'Terima kasih, pesan Anda sudah kami terima. Admin akan segera membalas.',
        fromAdmin: true,
        createdAt: DateTime.now(),
      ));
      _unread++;
    });
    return m;
  }

  void postUser(String body, String orderNo) {
    _items.add(ChatMessage(
      id: ++_seq,
      body: body,
      fromAdmin: false,
      orderNo: orderNo,
      createdAt: DateTime.now(),
    ));
  }

  void postPaymentRequest(String orderNo, int total) {
    final now = DateTime.now();
    for (var i = 0; i < _items.length; i++) {
      if (!_items[i].fromAdmin) _items[i] = _items[i].markedRead(now);
    }
    _items.add(ChatMessage(
      id: ++_seq,
      body: 'Pesanan #$orderNo disetujui. Silakan bayar dalam 24 jam.',
      fromAdmin: true,
      orderNo: orderNo,
      createdAt: now,
      type: 'payment_request',
      orderStatus: 'pending_payment',
      orderTotal: total,
    ));
    _unread++;
  }

  @override
  Future<void> markRead() async => _unread = 0;

  @override
  Future<int> unreadCount() async => _unread;
}

class ApiChatRepository implements ChatRepository {
  final Dio dio;
  ApiChatRepository(this.dio);

  @override
  Future<List<ChatMessage>> messages({int? afterId}) => guard(() async {
        final r = await dio.get('/chat/messages',
            queryParameters: {'after_id': ?afterId});
        return (r.data['data'] as List)
            .map((e) => ChatMessage.fromJson(e))
            .toList();
      });

  @override
  Future<ChatMessage> send({
    String? body,
    String? imagePath,
    String? orderNo,
  }) =>
      guard(() async {
        final form = FormData.fromMap({
          if (body != null && body.trim().isNotEmpty) 'body': body.trim(),
          'order_no': ?orderNo,
          if (imagePath != null)
            'attachment': await MultipartFile.fromFile(imagePath),
        });
        final r = await dio.post('/chat/messages', data: form);
        return ChatMessage.fromJson(r.data['data']);
      });

  @override
  Future<void> markRead() => guard(() async {
        await dio.post('/chat/read');
      });

  @override
  Future<int> unreadCount() => guard(() async {
        final r = await dio.get('/chat/unread-count');
        return (r.data['data']['count'] as num).toInt();
      });
}

final chatRepositoryProvider = Provider<ChatRepository>((ref) {
  const useFake = bool.fromEnvironment('USE_FAKE', defaultValue: true);
  return useFake ? FakeChatRepository() : ApiChatRepository(ref.read(dioProvider));
});

final chatUnreadProvider = StreamProvider.autoDispose<int>((ref) {
  final repo = ref.watch(chatRepositoryProvider);
  return pollEvery(ref, const Duration(seconds: 30), repo.unreadCount);
});

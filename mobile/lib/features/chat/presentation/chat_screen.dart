import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_nav_bar.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/chat_repository.dart';

class ChatScreen extends ConsumerStatefulWidget {
  final String? orderNo;
  const ChatScreen({super.key, this.orderNo});

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  List<ChatMessage> _items = [];
  final _input = TextEditingController();
  final _scroll = ScrollController();
  Timer? _poll;
  String? _orderNo;
  bool _loading = true;
  bool _failed = false;
  bool _fetching = false;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _orderNo = widget.orderNo;
    _load();
    _poll = Timer.periodic(const Duration(seconds: 4), (_) => _load());
  }

  @override
  void dispose() {
    _poll?.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _scrollToEnd() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.jumpTo(_scroll.position.maxScrollExtent);
      }
    });
  }

  Future<void> _load() async {
    if (_fetching) return;
    _fetching = true;
    final repo = ref.read(chatRepositoryProvider);
    try {
      final fresh = await repo.messages();
      if (!mounted) return;
      fresh.sort((a, b) => a.id.compareTo(b.id));
      final lastOld = _items.isEmpty ? 0 : _items.last.id;
      final hasNew = fresh.isNotEmpty && fresh.last.id > lastOld;
      final newFromAdmin = fresh.any((m) => m.fromAdmin && m.id > lastOld);
      final first = _loading;
      setState(() {
        _items = fresh;
        _loading = false;
        _failed = false;
      });
      if (hasNew) _scrollToEnd();
      if (first || newFromAdmin) {
        await repo.markRead();
        if (mounted) ref.invalidate(chatUnreadProvider);
      }
    } catch (_) {
      if (mounted && _loading) {
        setState(() {
          _loading = false;
          _failed = true;
        });
      }
    } finally {
      _fetching = false;
    }
  }

  Future<void> _send({String? imagePath}) async {
    final text = _input.text.trim();
    if (text.isEmpty && imagePath == null) return;
    setState(() => _sending = true);
    try {
      final m = await ref.read(chatRepositoryProvider).send(
            body: text.isEmpty ? null : text,
            imagePath: imagePath,
            orderNo: _orderNo,
          );
      if (!mounted) return;
      setState(() {
        if (!_items.any((x) => x.id == m.id)) _items = [..._items, m];
        if (imagePath == null) _input.clear();
        _orderNo = null;
      });
      _scrollToEnd();
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _pickImage() async {
    final file = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 1600,
      imageQuality: 80,
    );
    if (file != null) await _send(imagePath: file.path);
  }

  Widget _body() {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_failed && _items.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text('Gagal memuat chat'),
            TextButton(
              onPressed: () {
                setState(() => _loading = true);
                _load();
              },
              child: const Text('Coba lagi'),
            ),
          ],
        ),
      );
    }
    if (_items.isEmpty) {
      return const Center(child: Text('Belum ada pesan. Tulis pertanyaanmu.'));
    }
    return ListView.builder(
      controller: _scroll,
      padding: const EdgeInsets.fromLTRB(20, 24, 20, 12),
      itemCount: _items.length,
      itemBuilder: (_, i) => _Bubble(message: _items[i]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final standalone = widget.orderNo == null;
    return Scaffold(
      appBar: const PageHeader(
        title: 'Admin Paiminstore',
        subtitle: 'Satu percakapan untuk semua pesanan',
      ),
      bottomNavigationBar: standalone ? const AppNavBar(selected: 2) : null,
      body: Column(
        children: [
          Expanded(child: _body()),
          if (_orderNo != null)
            Container(
              width: double.infinity,
              color: AppColors.accentSoft,
              padding: const EdgeInsets.only(left: 20),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      'Tentang pesanan #${orderSingkat(_orderNo!)}',
                      style: const TextStyle(
                        color: AppColors.accent,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close, size: 18),
                    onPressed: () => setState(() => _orderNo = null),
                  ),
                ],
              ),
            ),
          Container(
            decoration: const BoxDecoration(
              border: Border(top: BorderSide(color: AppColors.border)),
            ),
            padding: const EdgeInsets.fromLTRB(20, 12, 20, 12),
            child: SafeArea(
              top: false,
              child: Row(
                children: [
                  CircleIconButton(
                    icon: Icons.add,
                    size: 48,
                    onPressed: _sending ? null : _pickImage,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: TextField(
                      controller: _input,
                      minLines: 1,
                      maxLines: 4,
                      textCapitalization: TextCapitalization.sentences,
                      decoration: const InputDecoration(
                        hintText: 'Tulis pesan ke admin...',
                        contentPadding:
                            EdgeInsets.symmetric(horizontal: 20, vertical: 14),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  CircleIconButton(
                    icon: Icons.send_rounded,
                    size: 48,
                    background: AppColors.accent,
                    foreground: Colors.white,
                    onPressed: _sending ? null : () => _send(),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  final ChatMessage message;
  const _Bubble({required this.message});

  @override
  Widget build(BuildContext context) {
    if (message.isPaymentRequest) return _PaymentCard(message: message);
    final mine = !message.fromAdmin;
    final fg = mine ? Colors.white : AppColors.text;
    final time = DateFormat('HH:mm').format(message.createdAt);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Column(
        crossAxisAlignment:
            mine ? CrossAxisAlignment.end : CrossAxisAlignment.start,
        children: [
          Container(
            constraints: BoxConstraints(
              maxWidth: MediaQuery.of(context).size.width * 0.72,
            ),
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
            decoration: BoxDecoration(
              color: mine ? AppColors.accent : AppColors.surface,
              border: mine ? null : Border.all(color: AppColors.border),
              borderRadius: BorderRadius.circular(28),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (message.orderNo != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 4),
                    child: Text(
                      '#${orderSingkat(message.orderNo!)}',
                      style: TextStyle(
                        color: fg.withValues(alpha: 0.8),
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                if (message.attachmentUrl != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(16),
                      child: _Attachment(url: message.attachmentUrl!),
                    ),
                  ),
                if (message.body.isNotEmpty)
                  Text(
                    message.body,
                    style: TextStyle(color: fg, fontSize: 15, height: 1.4),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 6),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Text(
              mine && message.readAt != null ? '$time • Dibaca' : time,
              style: const TextStyle(color: AppColors.textMuted, fontSize: 12),
            ),
          ),
        ],
      ),
    );
  }
}

class _Attachment extends StatelessWidget {
  final String url;
  const _Attachment({required this.url});

  @override
  Widget build(BuildContext context) {
    Widget broken(_, _, _) => const SizedBox(
          height: 80,
          child: Center(child: Icon(Icons.broken_image_outlined)),
        );
    return url.startsWith('http')
        ? Image.network(url, fit: BoxFit.cover, errorBuilder: broken)
        : Image.file(File(url), fit: BoxFit.cover, errorBuilder: broken);
  }
}

class _PaymentCard extends StatelessWidget {
  final ChatMessage message;
  const _PaymentCard({required this.message});

  @override
  Widget build(BuildContext context) {
    final payable = message.orderStatus == 'pending_payment';
    final no = message.orderNo!;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            constraints: BoxConstraints(
              maxWidth: MediaQuery.of(context).size.width * 0.78,
            ),
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(24),
              border: Border.all(color: AppColors.accent, width: 1.5),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    Icon(Icons.check_circle, color: AppColors.success, size: 20),
                    SizedBox(width: 8),
                    Text(
                      'Pesanan disetujui',
                      style: TextStyle(fontWeight: FontWeight.w800),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Text(
                  message.body,
                  style: const TextStyle(color: AppColors.textMuted, height: 1.4),
                ),
                if (message.orderTotal != null) ...[
                  const SizedBox(height: 10),
                  Text(
                    rupiah(message.orderTotal!),
                    style: const TextStyle(
                      fontSize: 20,
                      fontWeight: FontWeight.w800,
                      color: AppColors.accent,
                    ),
                  ),
                ],
                const SizedBox(height: 12),
                SizedBox(
                  width: double.infinity,
                  child: payable
                      ? FilledButton(
                          style: FilledButton.styleFrom(
                            minimumSize: const Size.fromHeight(46),
                          ),
                          onPressed: () => context.push('/orders/$no'),
                          child: const Text('Bayar Sekarang'),
                        )
                      : OutlinedButton(
                          style: OutlinedButton.styleFrom(
                            minimumSize: const Size.fromHeight(46),
                          ),
                          onPressed: () => context.push('/orders/$no'),
                          child: const Text('Lihat Pesanan'),
                        ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 6),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Text(
              DateFormat('HH:mm').format(message.createdAt),
              style: const TextStyle(color: AppColors.textMuted, fontSize: 12),
            ),
          ),
        ],
      ),
    );
  }
}

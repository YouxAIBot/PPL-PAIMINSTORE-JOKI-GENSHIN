import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_nav_bar.dart';
import '../../../core/widgets/feedback.dart';
import '../data/chat_repository.dart';

class ChatScreen extends ConsumerStatefulWidget {
  final String? orderNo;
  const ChatScreen({super.key, this.orderNo});

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  final _items = <ChatMessage>[];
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

  void _merge(Iterable<ChatMessage> fresh) {
    for (final m in fresh) {
      if (!_items.any((x) => x.id == m.id)) _items.add(m);
    }
    _items.sort((a, b) => a.id.compareTo(b.id));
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
      final fresh = await repo.messages(
        afterId: _items.isEmpty ? null : _items.last.id,
      );
      if (!mounted) return;
      final first = _loading;
      if (fresh.isNotEmpty || first || _failed) {
        setState(() {
          _merge(fresh);
          _loading = false;
          _failed = false;
        });
        _scrollToEnd();
      }
      if (first || fresh.any((m) => m.fromAdmin)) {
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
        _merge([m]);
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
      padding: const EdgeInsets.all(12),
      itemCount: _items.length,
      itemBuilder: (_, i) => _Bubble(message: _items[i]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final standalone = widget.orderNo == null;
    return Scaffold(
      appBar: AppBar(title: const Text('Chat Admin')),
      bottomNavigationBar: standalone ? const AppNavBar(selected: 2) : null,
      body: Column(
        children: [
          Expanded(child: _body()),
          if (_orderNo != null)
            Container(
              width: double.infinity,
              color: AppColors.accentSoft,
              padding: const EdgeInsets.only(left: 16),
              child: Row(
                children: [
                  Expanded(child: Text('Tentang pesanan #$_orderNo')),
                  IconButton(
                    icon: const Icon(Icons.close, size: 18),
                    onPressed: () => setState(() => _orderNo = null),
                  ),
                ],
              ),
            ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(4, 8, 8, 8),
              child: Row(
                children: [
                  IconButton(
                    icon: const Icon(Icons.image_outlined),
                    onPressed: _sending ? null : _pickImage,
                  ),
                  Expanded(
                    child: TextField(
                      controller: _input,
                      minLines: 1,
                      maxLines: 4,
                      textCapitalization: TextCapitalization.sentences,
                      decoration: const InputDecoration(
                        hintText: 'Tulis pesan...',
                        isDense: true,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    icon: _sending
                        ? const SizedBox(
                            height: 18,
                            width: 18,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Icon(Icons.send),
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
    final mine = !message.fromAdmin;
    final fg = mine ? Colors.white : AppColors.text;
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        constraints: BoxConstraints(
          maxWidth: MediaQuery.of(context).size.width * 0.75,
        ),
        margin: const EdgeInsets.symmetric(vertical: 4),
        padding: const EdgeInsets.all(10),
        decoration: BoxDecoration(
          color: mine ? AppColors.accent : Colors.white,
          border: mine ? null : Border.all(color: AppColors.border),
          borderRadius: BorderRadius.circular(14),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (message.orderNo != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text(
                  '#${message.orderNo}',
                  style: TextStyle(
                    color: fg,
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            if (message.attachmentUrl != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(8),
                  child: _Attachment(url: message.attachmentUrl!),
                ),
              ),
            if (message.body.isNotEmpty)
              Text(message.body, style: TextStyle(color: fg)),
            const SizedBox(height: 2),
            Text(
              DateFormat('HH:mm').format(message.createdAt),
              style: TextStyle(color: fg.withValues(alpha: 0.7), fontSize: 11),
            ),
          ],
        ),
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

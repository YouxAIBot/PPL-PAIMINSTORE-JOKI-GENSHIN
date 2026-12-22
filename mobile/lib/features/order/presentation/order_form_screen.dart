import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/validators.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../../catalog/data/catalog_providers.dart';
import '../../catalog/presentation/package_detail_screen.dart';
import '../../explore/data/explore_models.dart';
import '../data/order_repository.dart';

String? validateUid(String? v) =>
    (v == null || !RegExp(r'^\d{9,10}$').hasMatch(v.trim()))
        ? 'UID harus 9 atau 10 digit'
        : null;

const serverLabels = {
  'asia': 'Asia',
  'america': 'America',
  'europe': 'Europe',
  'twhkmo': 'TW/HK/MO',
};

class OrderFormScreen extends ConsumerStatefulWidget {
  final int? packageId;
  final ExploreSelection? explore;
  const OrderFormScreen({super.key, this.packageId, this.explore})
      : assert(packageId != null || explore != null);

  @override
  ConsumerState<OrderFormScreen> createState() => _OrderFormScreenState();
}

class _OrderFormScreenState extends ConsumerState<OrderFormScreen> {
  final _form = GlobalKey<FormState>();
  final _uid = TextEditingController();
  final _user = TextEditingController();
  final _pass = TextEditingController();
  final _notes = TextEditingController();
  String _server = 'asia';
  String? _attachment;
  bool _agree = false;
  bool _loading = false;
  bool _hidePass = true;

  @override
  void dispose() {
    _uid.dispose();
    _user.dispose();
    _pass.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _pickAttachment() async {
    final file = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 1600,
      imageQuality: 80,
    );
    if (file != null) setState(() => _attachment = file.path);
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    if (!_agree) {
      showSnack(context, 'Setujui disclaimer terlebih dahulu');
      return;
    }
    setState(() => _loading = true);
    final notes = _notes.text.trim().isEmpty ? null : _notes.text.trim();
    final repo = ref.read(orderRepositoryProvider);
    try {
      final explore = widget.explore;
      if (explore != null) {
        final order = await repo.createExplore(
          selection: explore,
          uid: _uid.text.trim(),
          server: _server,
          username: _user.text.trim(),
          password: _pass.text,
          notes: notes,
          attachmentPath: _attachment,
        );
        if (!mounted) return;
        ref.invalidate(ordersProvider);
        final router = GoRouter.of(context);
        showSnack(context, 'Pesanan terkirim, tunggu konfirmasi admin di chat');
        router.go('/orders');
        router.push('/chat?order=${Uri.encodeComponent(order.orderNo)}');
        return;
      }
      final order = await repo.create(
        packageId: widget.packageId!,
        uid: _uid.text.trim(),
        server: _server,
        username: _user.text.trim(),
        password: _pass.text,
        notes: notes,
        attachmentPath: _attachment,
      );
      if (!mounted) return;
      ref.invalidate(ordersProvider);
      context.go('/orders/${order.orderNo}/pay');
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Widget _attachmentField() {
    if (_attachment != null) {
      return Stack(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(28),
            child: Image.file(
              File(_attachment!),
              height: 160,
              width: double.infinity,
              fit: BoxFit.cover,
            ),
          ),
          Positioned(
            top: 8,
            right: 8,
            child: CircleIconButton(
              icon: Icons.close,
              size: 36,
              onPressed: () => setState(() => _attachment = null),
            ),
          ),
        ],
      );
    }
    return GestureDetector(
      onTap: _pickAttachment,
      child: const DashedBox(
        child: SizedBox(
          height: 64,
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: 24),
            child: Align(
              alignment: Alignment.centerLeft,
              child: Text(
                '+ Lampiran Screenshot (Opsional)',
                style: TextStyle(color: AppColors.textMuted, fontSize: 15),
              ),
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final explore = widget.explore;
    final pkg = explore != null
        ? null
        : ref.watch(packageProvider(widget.packageId!)).asData?.value;
    final subtitle = explore != null
        ? '${explore.serviceName} • ${rupiah(explore.total)}'
        : (pkg == null ? null : packageTitle(pkg));
    return Scaffold(
      appBar: PageHeader(title: 'Data Akun Game', subtitle: subtitle),
      body: ActionLayout(
        body: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(24, 20, 24, 16),
          child: Form(
            key: _form,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      flex: 5,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          const FieldLabel('UID Genshin'),
                          TextFormField(
                            controller: _uid,
                            keyboardType: TextInputType.number,
                            decoration:
                                const InputDecoration(hintText: '8xxxxxxxx'),
                            validator: validateUid,
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      flex: 3,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          const FieldLabel('Server'),
                          DropdownButtonFormField<String>(
                            initialValue: _server,
                            isExpanded: true,
                            icon: const SizedBox.shrink(),
                            decoration: const InputDecoration(
                              contentPadding: EdgeInsets.symmetric(
                                  horizontal: 20, vertical: 18),
                            ),
                            items: serverLabels.entries
                                .map((e) => DropdownMenuItem(
                                      value: e.key,
                                      child: Text(
                                        e.value,
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ))
                                .toList(),
                            onChanged: (v) => setState(() => _server = v!),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 18),
                const FieldLabel('Email / Username HoYoverse'),
                TextFormField(
                  controller: _user,
                  keyboardType: TextInputType.emailAddress,
                  decoration:
                      const InputDecoration(hintText: 'traveler@gmail.com'),
                  validator: validateRequired,
                ),
                const SizedBox(height: 18),
                const FieldLabel('Password Akun Game'),
                TextFormField(
                  controller: _pass,
                  obscureText: _hidePass,
                  decoration: InputDecoration(
                    hintText: 'Password HoYoverse',
                    suffixIcon: IconButton(
                      icon: Icon(_hidePass
                          ? Icons.visibility_outlined
                          : Icons.visibility_off_outlined),
                      onPressed: () => setState(() => _hidePass = !_hidePass),
                    ),
                  ),
                  validator: validateRequired,
                ),
                const SizedBox(height: 10),
                const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 12),
                  child: Text(
                    'Dienkripsi dan dihapus otomatis 7 hari setelah order selesai',
                    style: TextStyle(
                      color: AppColors.accent,
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const SizedBox(height: 18),
                const FieldLabel('Catatan Tambahan'),
                TextFormField(
                  controller: _notes,
                  minLines: 1,
                  maxLines: 3,
                  decoration: const InputDecoration(
                      hintText: 'Jangan pakai Fragile Resin'),
                ),
                const SizedBox(height: 20),
                _attachmentField(),
                const SizedBox(height: 20),
                GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: () => setState(() => _agree = !_agree),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      SizedBox(
                        width: 28,
                        height: 28,
                        child: Checkbox(
                          value: _agree,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(6),
                          ),
                          onChanged: (v) => setState(() => _agree = v ?? false),
                        ),
                      ),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Text(
                          'Saya menyetujui Disclaimer Risiko Akun dan ketentuan '
                          'layanan joki Paiminstore.',
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        action: FilledButton(
          onPressed: _loading ? null : _submit,
          child: LoadingLabel(
            loading: _loading,
            text: widget.explore != null
                ? 'Kirim ke Admin'
                : 'Lanjut ke Pembayaran',
          ),
        ),
      ),
    );
  }
}

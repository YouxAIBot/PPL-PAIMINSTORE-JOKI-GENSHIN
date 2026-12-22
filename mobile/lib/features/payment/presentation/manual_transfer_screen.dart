import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../../order/data/order_repository.dart';
import '../data/payment_repository.dart';

class ManualTransferScreen extends ConsumerStatefulWidget {
  final String orderNo;
  const ManualTransferScreen({super.key, required this.orderNo});

  @override
  ConsumerState<ManualTransferScreen> createState() =>
      _ManualTransferScreenState();
}

class _ManualTransferScreenState extends ConsumerState<ManualTransferScreen> {
  String? _proofPath;
  bool _sending = false;

  Future<void> _pick() async {
    final file = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 1600,
      imageQuality: 85,
    );
    if (file != null) setState(() => _proofPath = file.path);
  }

  Future<void> _upload() async {
    final path = _proofPath;
    if (path == null) return;
    setState(() => _sending = true);
    try {
      await ref
          .read(paymentRepositoryProvider)
          .uploadManualProof(widget.orderNo, path);
      if (!mounted) return;
      ref.invalidate(orderDetailProvider(widget.orderNo));
      ref.invalidate(ordersProvider);
      showSnack(context, 'Bukti terkirim. Admin akan memverifikasi.');
      context.pop();
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Widget _copyRow(String label, String value) => ListTile(
        contentPadding: EdgeInsets.zero,
        title: Text(label, style: const TextStyle(fontSize: 13)),
        subtitle: Text(
          value,
          style: const TextStyle(
            fontSize: 16,
            fontWeight: FontWeight.w700,
            color: AppColors.text,
          ),
        ),
        trailing: IconButton(
          tooltip: 'Salin',
          icon: const Icon(Icons.copy, size: 20),
          onPressed: () async {
            await Clipboard.setData(ClipboardData(text: value));
            if (mounted) showSnack(context, '$label disalin');
          },
        ),
      );

  @override
  Widget build(BuildContext context) {
    final order = ref.watch(orderDetailProvider(widget.orderNo));
    final info = ref.watch(manualInfoProvider);
    final ready = info.asData?.value.ready ?? false;
    return Scaffold(
      appBar: PageHeader(
        title: 'QRIS / Transfer Bank',
        subtitle: 'Order #${widget.orderNo}',
      ),
      body: AsyncView(
        value: order,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderNo)),
        builder: (o) => ActionLayout(
          body: ListView(
          padding: const EdgeInsets.fromLTRB(24, 20, 24, 16),
          children: [
            Text('#${o.orderNo}',
                style: const TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            Text(o.packageName),
            const SizedBox(height: 16),
            const Text('Bayar tepat sejumlah'),
            Row(
              children: [
                Expanded(
                  child: Text(
                    rupiah(o.total),
                    style: Theme.of(context)
                        .textTheme
                        .headlineSmall
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                IconButton(
                  tooltip: 'Salin',
                  icon: const Icon(Icons.copy, size: 20),
                  onPressed: () async {
                    await Clipboard.setData(
                        ClipboardData(text: o.total.toString()));
                    if (context.mounted) showSnack(context, 'Nominal disalin');
                  },
                ),
              ],
            ),
            const SizedBox(height: 8),
            const Divider(),
            info.when(
              loading: () => const Padding(
                padding: EdgeInsets.all(16),
                child: Center(child: CircularProgressIndicator()),
              ),
              error: (_, _) => TextButton(
                onPressed: () => ref.invalidate(manualInfoProvider),
                child: const Text('Gagal memuat rekening. Coba lagi'),
              ),
              data: (i) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (!i.ready)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 16),
                      child: Text(
                        'Tujuan pembayaran belum diatur. Hubungi admin lewat '
                        'chat sebelum membayar.',
                        style: TextStyle(color: AppColors.danger),
                      ),
                    ),
                  if (i.qrisUrl != null) _QrisCard(url: i.qrisUrl!),
                  if (i.hasBank) ...[
                    _copyRow('Bank', i.bankName),
                    _copyRow('Nomor rekening', i.accountNumber),
                    _copyRow('Atas nama', i.accountName),
                  ],
                ],
              ),
            ),
            const Divider(),
            const SizedBox(height: 8),
            const Text(
              'Setelah membayar, unggah foto bukti pembayaran. '
              'Admin memverifikasi paling lambat 1x24 jam.',
              style: TextStyle(color: AppColors.textMuted),
            ),
            const SizedBox(height: 12),
            if (_proofPath != null)
              ClipRRect(
                borderRadius: BorderRadius.circular(24),
                child: Image.file(
                  File(_proofPath!),
                  height: 220,
                  fit: BoxFit.cover,
                ),
              ),
            const SizedBox(height: 8),
            OutlinedButton.icon(
              onPressed: _sending ? null : _pick,
              icon: const Icon(Icons.image_outlined),
              label: Text(_proofPath == null
                  ? 'Pilih foto bukti pembayaran'
                  : 'Ganti foto'),
            ),
          ],
        ),
          action: FilledButton(
            onPressed: (_proofPath == null || _sending || !ready) ? null : _upload,
            child: LoadingLabel(loading: _sending, text: 'Kirim Bukti Pembayaran'),
          ),
        ),
      ),
    );
  }
}

class _QrisCard extends StatelessWidget {
  final String url;
  const _QrisCard({required this.url});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Column(
        children: [
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: AppColors.border),
            ),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxHeight: 360),
              child: Image.network(
                url,
                fit: BoxFit.contain,
                loadingBuilder: (_, child, progress) => progress == null
                    ? child
                    : const SizedBox(
                        height: 240,
                        child: Center(child: CircularProgressIndicator()),
                      ),
                errorBuilder: (_, _, _) => const SizedBox(
                  height: 120,
                  child: Center(child: Text('QRIS gagal dimuat')),
                ),
              ),
            ),
          ),
          const SizedBox(height: 12),
          const Text(
            'Scan dari HP lain, atau screenshot layar ini lalu pilih gambarnya '
            'di menu QRIS aplikasi bank atau e-wallet kamu. '
            'Isi nominal sesuai jumlah di atas.',
            textAlign: TextAlign.center,
            style: TextStyle(color: AppColors.textMuted),
          ),
        ],
      ),
    );
  }
}

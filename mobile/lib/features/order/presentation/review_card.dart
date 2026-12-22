import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/order_repository.dart';

class ReviewCard extends ConsumerStatefulWidget {
  final Order order;
  const ReviewCard({super.key, required this.order});

  @override
  ConsumerState<ReviewCard> createState() => _ReviewCardState();
}

class _ReviewCardState extends ConsumerState<ReviewCard> {
  final _comment = TextEditingController();
  int _rating = 0;
  bool _loading = false;

  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_rating == 0) {
      showSnack(context, 'Pilih rating 1 sampai 5 bintang');
      return;
    }
    setState(() => _loading = true);
    final comment = _comment.text.trim();
    try {
      await ref.read(orderRepositoryProvider).review(
            widget.order.orderNo,
            _rating,
            comment.isEmpty ? null : comment,
          );
      if (!mounted) return;
      ref.invalidate(orderDetailProvider(widget.order.orderNo));
      showSnack(context, 'Terima kasih atas ulasannya');
    } catch (e) {
      if (mounted) showSnack(context, errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Widget _stars(int value, {ValueChanged<int>? onTap}) => Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          for (var i = 1; i <= 5; i++)
            IconButton(
              tooltip: '$i bintang',
              onPressed: onTap == null ? null : () => onTap(i),
              iconSize: 34,
              icon: Icon(
                i <= value ? Icons.star_rounded : Icons.star_outline_rounded,
                color: AppColors.gold,
              ),
            ),
        ],
      );

  @override
  Widget build(BuildContext context) {
    final o = widget.order;
    final done = o.reviewRating != null;
    return SurfaceCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            done ? 'Ulasan Kamu' : 'Beri Ulasan',
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 8),
          if (done) ...[
            _stars(o.reviewRating!),
            if (o.reviewComment != null)
              Text(
                o.reviewComment!,
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppColors.textMuted),
              ),
          ] else ...[
            _stars(_rating, onTap: (v) => setState(() => _rating = v)),
            const SizedBox(height: 8),
            TextField(
              controller: _comment,
              minLines: 2,
              maxLines: 4,
              maxLength: 1000,
              decoration: const InputDecoration(
                hintText: 'Ceritakan pengalaman kamu (opsional)',
              ),
            ),
            const SizedBox(height: 8),
            OutlinedButton(
              onPressed: _loading ? null : _submit,
              child: LoadingLabel(loading: _loading, text: 'Kirim Ulasan'),
            ),
          ],
        ],
      ),
    );
  }
}

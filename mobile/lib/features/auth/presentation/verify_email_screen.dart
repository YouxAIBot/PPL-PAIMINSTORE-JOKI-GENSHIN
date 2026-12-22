import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/auth_repository.dart';

class VerifyEmailScreen extends ConsumerStatefulWidget {
  final String email;
  const VerifyEmailScreen({super.key, required this.email});

  @override
  ConsumerState<VerifyEmailScreen> createState() => _VerifyEmailScreenState();
}

class _VerifyEmailScreenState extends ConsumerState<VerifyEmailScreen> {
  static const _cooldown = 60;
  final _code = TextEditingController();
  Timer? _timer;
  int _wait = _cooldown;
  bool _loading = false;
  bool _resending = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _startCooldown();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _code.dispose();
    super.dispose();
  }

  void _startCooldown() {
    _timer?.cancel();
    _wait = _cooldown;
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (_wait <= 1) t.cancel();
      setState(() => _wait--);
    });
  }

  Future<void> _submit() async {
    if (_loading) return;
    if (_code.text.length != 6) {
      setState(() => _error = 'Masukkan kode 6 digit dari email');
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await ref
          .read(authRepositoryProvider)
          .verifyEmail(widget.email, _code.text);
      if (!mounted) return;
      showSnack(context, 'Email berhasil diverifikasi');
      context.go('/home');
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _resend() async {
    setState(() {
      _resending = true;
      _error = null;
    });
    try {
      await ref.read(authRepositoryProvider).resendCode(widget.email);
      if (!mounted) return;
      _code.clear();
      setState(_startCooldown);
      showSnack(context, 'Kode baru diminta. Cek email kamu.');
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _resending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final demoCode = ref.read(authRepositoryProvider).demoCode;
    return Scaffold(
      appBar: const PageHeader(
        title: 'Verifikasi Email',
        subtitle: 'Satu langkah lagi',
        fallback: '/auth',
      ),
      body: ActionLayout(
        body: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(24, 32, 24, 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Icon(
                Icons.mark_email_unread_outlined,
                size: 64,
                color: AppColors.accent,
              ),
              const SizedBox(height: 20),
              const Text(
                'Masukkan kode 6 digit yang dikirim ke',
                textAlign: TextAlign.center,
                style: TextStyle(color: AppColors.textMuted),
              ),
              const SizedBox(height: 4),
              Text(
                widget.email,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 28),
              TextField(
                controller: _code,
                autofocus: true,
                keyboardType: TextInputType.number,
                textAlign: TextAlign.center,
                autofillHints: const [AutofillHints.oneTimeCode],
                inputFormatters: [
                  FilteringTextInputFormatter.digitsOnly,
                  LengthLimitingTextInputFormatter(6),
                ],
                style: const TextStyle(
                  fontSize: 28,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 8,
                ),
                decoration: const InputDecoration(hintText: '000000'),
                onSubmitted: (_) => _submit(),
              ),
              if (_error != null) ...[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: AppColors.danger),
                ),
              ],
              const SizedBox(height: 20),
              Text(
                demoCode == null
                    ? 'Kode berlaku 10 menit. Kalau belum masuk, '
                        'cek folder Spam atau Promosi.'
                    : 'Mode data tiruan: email tidak dikirim. '
                        'Pakai kode $demoCode.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppColors.textMuted),
              ),
              const SizedBox(height: 8),
              TextButton(
                onPressed: _wait > 0 || _resending ? null : _resend,
                child: Text(
                  _wait > 0
                      ? 'Kirim ulang kode dalam $_wait detik'
                      : 'Kirim ulang kode',
                ),
              ),
            ],
          ),
        ),
        action: FilledButton(
          onPressed: _loading ? null : _submit,
          child: LoadingLabel(loading: _loading, text: 'Verifikasi'),
        ),
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/validators.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/auth_repository.dart';

class ForgotPasswordScreen extends ConsumerStatefulWidget {
  final String email;
  const ForgotPasswordScreen({super.key, this.email = ''});

  @override
  ConsumerState<ForgotPasswordScreen> createState() =>
      _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends ConsumerState<ForgotPasswordScreen> {
  final _form = GlobalKey<FormState>();
  late final _email = TextEditingController(text: widget.email);
  final _code = TextEditingController();
  final _pass = TextEditingController();
  final _confirm = TextEditingController();
  bool _sent = false;
  bool _loading = false;
  bool _hidePass = true;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _code.dispose();
    _pass.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    final repo = ref.read(authRepositoryProvider);
    try {
      if (!_sent) {
        await repo.forgotPassword(_email.text.trim());
        if (mounted) setState(() => _sent = true);
        return;
      }
      await repo.resetPassword(_email.text.trim(), _code.text, _pass.text);
      if (!mounted) return;
      showSnack(context, 'Password berhasil diganti, silakan masuk');
      context.go('/auth');
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  List<Widget> _emailStep() => [
        const Text(
          'Masukkan email akun kamu. Kami kirim kode 6 digit untuk membuat '
          'password baru.',
          style: TextStyle(color: AppColors.textMuted),
        ),
        const SizedBox(height: 24),
        const FieldLabel('Alamat Email'),
        TextFormField(
          controller: _email,
          keyboardType: TextInputType.emailAddress,
          decoration: const InputDecoration(hintText: 'nama@email.com'),
          validator: validateEmail,
        ),
      ];

  List<Widget> _resetStep(String? demoCode) => [
        Text(
          demoCode == null
              ? 'Kalau ${_email.text.trim()} terdaftar, kodenya sudah dikirim. '
                  'Kode berlaku 10 menit, cek juga folder Spam.'
              : 'Mode data tiruan: email tidak dikirim. Pakai kode $demoCode.',
          style: const TextStyle(color: AppColors.textMuted),
        ),
        const SizedBox(height: 24),
        const FieldLabel('Kode 6 Digit'),
        TextFormField(
          controller: _code,
          keyboardType: TextInputType.number,
          autofillHints: const [AutofillHints.oneTimeCode],
          inputFormatters: [
            FilteringTextInputFormatter.digitsOnly,
            LengthLimitingTextInputFormatter(6),
          ],
          decoration: const InputDecoration(hintText: '000000'),
          validator: (v) =>
              v?.length == 6 ? null : 'Masukkan kode 6 digit dari email',
        ),
        const SizedBox(height: 18),
        const FieldLabel('Password Baru'),
        TextFormField(
          controller: _pass,
          obscureText: _hidePass,
          decoration: InputDecoration(
            hintText: 'Minimal 8 karakter',
            suffixIcon: IconButton(
              icon: Icon(_hidePass
                  ? Icons.visibility_outlined
                  : Icons.visibility_off_outlined),
              onPressed: () => setState(() => _hidePass = !_hidePass),
            ),
          ),
          validator: validatePassword,
        ),
        const SizedBox(height: 18),
        const FieldLabel('Ulangi Password Baru'),
        TextFormField(
          controller: _confirm,
          obscureText: _hidePass,
          decoration: const InputDecoration(hintText: 'Ulangi password'),
          validator: (v) => v == _pass.text ? null : 'Password tidak sama',
        ),
        const SizedBox(height: 12),
        TextButton(
          onPressed: _loading
              ? null
              : () => setState(() {
                    _sent = false;
                    _error = null;
                    _code.clear();
                  }),
          child: const Text('Ganti email atau minta kode baru'),
        ),
      ];

  @override
  Widget build(BuildContext context) {
    final demoCode = ref.read(authRepositoryProvider).demoCode;
    return Scaffold(
      appBar: const PageHeader(title: 'Lupa Password', fallback: '/auth'),
      body: ActionLayout(
        body: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(24, 28, 24, 16),
          child: Form(
            key: _form,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (_sent) ..._resetStep(demoCode) else ..._emailStep(),
                if (_error != null) ...[
                  const SizedBox(height: 16),
                  Text(
                    _error!,
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: AppColors.danger),
                  ),
                ],
              ],
            ),
          ),
        ),
        action: FilledButton(
          onPressed: _loading ? null : _submit,
          child: LoadingLabel(
            loading: _loading,
            text: _sent ? 'Simpan Password Baru' : 'Kirim Kode',
          ),
        ),
      ),
    );
  }
}

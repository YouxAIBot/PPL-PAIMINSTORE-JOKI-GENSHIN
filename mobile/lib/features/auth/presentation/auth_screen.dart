import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/validators.dart';
import '../../../core/widgets/feedback.dart';
import '../../../core/widgets/ui.dart';
import '../data/auth_repository.dart';

class AuthScreen extends ConsumerStatefulWidget {
  const AuthScreen({super.key});

  @override
  ConsumerState<AuthScreen> createState() => _AuthScreenState();
}

class _AuthScreenState extends ConsumerState<AuthScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _pass = TextEditingController();
  int _mode = 0;
  bool _loading = false;
  bool _hidePass = true;
  String? _error;

  bool get _isRegister => _mode == 1;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _pass.dispose();
    super.dispose();
  }

  void _switch(int mode) {
    if (mode == _mode) return;
    setState(() {
      _mode = mode;
      _error = null;
    });
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    final repo = ref.read(authRepositoryProvider);
    try {
      if (_isRegister) {
        await repo.register(_name.text.trim(), _email.text.trim(), _pass.text);
        if (!mounted) return;
        showSnack(context, 'Akun dibuat. Cek email untuk verifikasi, lalu masuk.');
        _switch(0);
      } else {
        await repo.login(_email.text.trim(), _pass.text);
        if (!mounted) return;
        context.go('/home');
      }
    } catch (e) {
      if (mounted) setState(() => _error = errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: ActionLayout(
        body: SingleChildScrollView(
          child: Form(
            key: _form,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const _Banner(),
                Transform.translate(
                  offset: const Offset(0, -38),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 24),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        const AppLogo(size: 76),
                        const SizedBox(width: 16),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                'Official Joki Service',
                                style: TextStyle(
                                  color: AppColors.accent,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                              Text(
                                _isRegister
                                    ? 'Daftar di PaiminStore'
                                    : 'Masuk ke PaiminStore',
                                style: const TextStyle(
                                  fontSize: 23,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(24, 0, 24, 16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      PillTabs(
                        labels: const ['Masuk', 'Daftar Akun'],
                        index: _mode,
                        onChanged: _switch,
                      ),
                      const SizedBox(height: 24),
                      if (_isRegister) ...[
                        const FieldLabel('Nama Lengkap'),
                        TextFormField(
                          controller: _name,
                          textCapitalization: TextCapitalization.words,
                          decoration:
                              const InputDecoration(hintText: 'Nama kamu'),
                          validator: validateRequired,
                        ),
                        const SizedBox(height: 18),
                      ],
                      const FieldLabel('Alamat Email'),
                      TextFormField(
                        controller: _email,
                        keyboardType: TextInputType.emailAddress,
                        decoration:
                            const InputDecoration(hintText: 'nama@email.com'),
                        validator: validateEmail,
                      ),
                      const SizedBox(height: 18),
                      FieldLabel(
                        'Password',
                        trailing: _isRegister
                            ? null
                            : GestureDetector(
                                onTap: () => showSnack(context,
                                    'Lupa password belum tersedia. Hubungi admin Paiminstore.'),
                                child: const Text(
                                  'Lupa password?',
                                  style: TextStyle(
                                    color: AppColors.accent,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                              ),
                      ),
                      TextFormField(
                        controller: _pass,
                        obscureText: _hidePass,
                        decoration: InputDecoration(
                          hintText: 'Minimal 8 karakter',
                          suffixIcon: IconButton(
                            icon: Icon(_hidePass
                                ? Icons.visibility_outlined
                                : Icons.visibility_off_outlined),
                            onPressed: () =>
                                setState(() => _hidePass = !_hidePass),
                          ),
                        ),
                        validator: validatePassword,
                      ),
                      const SizedBox(height: 24),
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 24, vertical: 20),
                        decoration: BoxDecoration(
                          color: AppColors.surface,
                          borderRadius: BorderRadius.circular(32),
                          border: Border.all(color: AppColors.border),
                        ),
                        child: const Text(
                          'Tautan verifikasi email otomatis dikirim saat daftar.',
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                      ),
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
              ],
            ),
          ),
        ),
        action: FilledButton(
          onPressed: _loading ? null : _submit,
          child: LoadingLabel(
            loading: _loading,
            text: _isRegister ? 'Daftar Sekarang' : 'Masuk Sekarang',
          ),
        ),
      ),
    );
  }
}

class _Banner extends StatelessWidget {
  const _Banner();

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    return SizedBox(
      height: 250 + top,
      child: Stack(
        fit: StackFit.expand,
        children: [
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [Color(0xFF9FD3F5), Color(0xFF4F8FCB), Color(0xFF2F4B8F)],
              ),
            ),
          ),
          const Positioned(
            right: -40,
            top: 30,
            child: Icon(Icons.auto_awesome, size: 200, color: Color(0x33FFFFFF)),
          ),
          const Positioned(
            left: -30,
            bottom: 40,
            child: Icon(Icons.landscape, size: 180, color: Color(0x26FFFFFF)),
          ),
          Positioned(
            right: 24,
            bottom: 80,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: const [
                Text(
                  'SELAMAT DATANG',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 24,
                    fontWeight: FontWeight.w900,
                    letterSpacing: 1,
                  ),
                ),
                Text(
                  'Jasa joki Genshin terpercaya',
                  style: TextStyle(color: Colors.white, fontSize: 12),
                ),
              ],
            ),
          ),
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                stops: [0.6, 1],
                colors: [Color(0x00FFFFFF), Colors.white],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

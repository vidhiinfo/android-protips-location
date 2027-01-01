import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../session.dart';
import '../version.dart';
import '../widgets/bhagwa_header.dart';
import '../widgets/common.dart';
import '../widgets/facebook_links.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _user = TextEditingController();
  final _pass = TextEditingController();
  bool _busy = false;
  bool _hide = true;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<Session>().login(_user.text, _pass.text);
    } on ApiException catch (e) {
      setState(() => _error = e.fieldErrors['username'] ?? e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _serverDialog() async {
    final c = TextEditingController(text: Api.instance.baseUrl);
    final url = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Server address'),
        content: TextField(
          controller: c,
          keyboardType: TextInputType.url,
          decoration: const InputDecoration(hintText: 'https://office.example.org'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, c.text), child: const Text('Save')),
        ],
      ),
    );
    if (url != null && url.trim().isNotEmpty) {
      await Api.instance.setBaseUrl(url);
      if (!mounted) return;
      toast(context, 'Server set to ${Api.instance.baseUrl}');
      context.read<Session>().loadPublicBranding();
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final s = context.watch<Session>();
    final latest = s.branding['app_version'] as String?;
    final downloadUrl = (s.branding['app_page_url'] ?? s.branding['app_download_url']) as String?;
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (s.showLeader)
                    BhagwaHeader(session: s)
                  else
                    Center(
                      child: Container(
                        width: 96,
                        height: 96,
                        padding: const EdgeInsets.all(4),
                        decoration: const BoxDecoration(
                          color: Colors.white,
                          shape: BoxShape.circle,
                          boxShadow: [BoxShadow(color: Color(0x33F57C00), blurRadius: 16)],
                        ),
                        child: Image.asset('assets/images/bjp-logo.png'),
                      ),
                    ),
                  const SizedBox(height: 22),
                  ShaderMask(
                    shaderCallback: (r) => const LinearGradient(colors: [Color(0xFFE65100), Bhagwa.saffron]).createShader(r),
                    child: const Text(
                      'स्वागत है 🙏',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w800),
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Welcome — please sign in with your office account',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: Colors.grey.shade600),
                  ),
                  if (isNewerVersion(latest) && downloadUrl != null)
                    Card(
                      margin: const EdgeInsets.only(top: 16),
                      color: scheme.primaryContainer,
                      child: ListTile(
                        leading: const Icon(Icons.system_update),
                        title: Text('New version $latest available'),
                        subtitle: const Text('Tap to download and install'),
                        onTap: () => launchUrl(Uri.parse(downloadUrl), mode: LaunchMode.externalApplication),
                      ),
                    ),
                  const SizedBox(height: 24),
                  TextField(
                    controller: _user,
                    autofillHints: const [AutofillHints.username],
                    decoration: const InputDecoration(
                      labelText: 'Username or email',
                      border: OutlineInputBorder(),
                      prefixIcon: Icon(Icons.person_outline, color: Bhagwa.deep),
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _pass,
                    obscureText: _hide,
                    autofillHints: const [AutofillHints.password],
                    onSubmitted: (_) => _submit(),
                    decoration: InputDecoration(
                      labelText: 'Password',
                      border: const OutlineInputBorder(),
                      prefixIcon: const Icon(Icons.lock_outline, color: Bhagwa.deep),
                      suffixIcon: IconButton(icon: Icon(_hide ? Icons.visibility : Icons.visibility_off), onPressed: () => setState(() => _hide = !_hide)),
                    ),
                  ),
                  if (_error != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 12),
                      child: Text(_error!, style: const TextStyle(color: Colors.red)),
                    ),
                  const SizedBox(height: 20),
                  DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: const LinearGradient(colors: [Bhagwa.saffron, Bhagwa.deep, Color(0xFFE65100)]),
                      borderRadius: BorderRadius.circular(14),
                      boxShadow: [BoxShadow(color: Bhagwa.deep.withValues(alpha: .35), blurRadius: 14, offset: const Offset(0, 6))],
                    ),
                    child: FilledButton(
                      onPressed: _busy ? null : _submit,
                      style: FilledButton.styleFrom(
                        backgroundColor: Colors.transparent,
                        disabledBackgroundColor: Colors.transparent,
                        shadowColor: Colors.transparent,
                        padding: const EdgeInsets.symmetric(vertical: 16),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                      ),
                      child: _busy
                          ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                          : const Text(
                              'Sign in · प्रवेश करें',
                              style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: Colors.white),
                            ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  FacebookLinks(branding: s.branding),
                  TextButton.icon(onPressed: _serverDialog, icon: const Icon(Icons.dns_outlined, size: 18), label: const Text('Server settings')),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

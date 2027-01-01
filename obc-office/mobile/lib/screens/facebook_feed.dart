import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:webview_flutter/webview_flutter.dart';

import '../session.dart';
import '../widgets/facebook_links.dart';

/// Latest posts and events of the office's Facebook pages (Settings → General → Facebook on the server),
/// shown with Facebook's own page box. One tab per page; tapping a post opens it in the Facebook app.
class FacebookFeedScreen extends StatelessWidget {
  const FacebookFeedScreen({super.key, this.initial = 0});

  final int initial;

  static List<Map<String, dynamic>> pages(Map<String, dynamic> branding) =>
      ((branding['facebook_links'] as List?) ?? []).map((e) => (e as Map).cast<String, dynamic>()).toList();

  @override
  Widget build(BuildContext context) {
    final list = pages(context.watch<Session>().branding);
    if (list.isEmpty) {
      return Scaffold(
        appBar: AppBar(title: const Text('Facebook updates')),
        body: const Center(
          child: Padding(
            padding: EdgeInsets.all(24),
            child: Text('No Facebook pages added yet. The office can add them in Settings → General → Facebook.', textAlign: TextAlign.center),
          ),
        ),
      );
    }
    return DefaultTabController(
      length: list.length,
      initialIndex: initial.clamp(0, list.length - 1),
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Facebook updates'),
          bottom: list.length > 1
              ? TabBar(
                  isScrollable: list.length > 2,
                  tabs: [for (final p in list) Tab(text: '${p['name']}')],
                )
              : null,
        ),
        body: TabBarView(
          physics: const NeverScrollableScrollPhysics(),
          children: [for (final p in list) _PageFeed(page: p)],
        ),
      ),
    );
  }
}

class _PageFeed extends StatefulWidget {
  const _PageFeed({required this.page});

  final Map<String, dynamic> page;

  @override
  State<_PageFeed> createState() => _PageFeedState();
}

class _PageFeedState extends State<_PageFeed> with AutomaticKeepAliveClientMixin {
  WebViewController? _web;
  bool _loading = true;
  bool _failed = false;
  Size? _size;

  @override
  bool get wantKeepAlive => true;

  String get _url => '${widget.page['url']}';

  Uri _pluginUri(Size size) => Uri.https('www.facebook.com', '/plugins/page.php', {
    'href': _url,
    'tabs': 'timeline,events',
    'width': '${size.width.clamp(180, 500).round()}',
    'height': '${size.height.clamp(300, 4000).round()}',
    'small_header': 'true',
    'adapt_container_width': 'true',
    'hide_cover': 'false',
    'show_facepile': 'false',
  });

  void _open(String url) => launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);

  void _build(Size size) {
    _size = size;
    _web = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(Colors.white)
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageFinished: (_) => mounted ? setState(() => _loading = false) : null,
          onWebResourceError: (e) {
            if (e.isForMainFrame ?? true) setState(() => _failed = true);
          },
          // Stay on Facebook's page box; anything the user taps (a post, the page, share) opens in the Facebook app or browser.
          onNavigationRequest: (req) {
            if (req.url.startsWith('https://www.facebook.com/plugins/')) return NavigationDecision.navigate;
            if (req.url.startsWith('http')) _open(req.url);
            return NavigationDecision.prevent;
          },
        ),
      )
      ..loadRequest(_pluginUri(size));
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    if (widget.page['embeddable'] == false) {
      return _message(
        'Posts can\'t be shown for this link — it is a Facebook share link, not the page\'s own address. '
        'The office can fix it in Settings → General → Facebook.',
      );
    }
    if (_failed) return _message('Could not load Facebook. Check the internet connection and try again.', retry: true);
    return LayoutBuilder(
      builder: (context, c) {
        final size = Size(c.maxWidth, c.maxHeight);
        if (_web == null || (_size != null && (size.width - _size!.width).abs() > 40)) _build(size);
        return Stack(
          children: [
            WebViewWidget(controller: _web!),
            if (_loading) const Center(child: CircularProgressIndicator()),
            Positioned(
              right: 12,
              bottom: 12,
              child: FloatingActionButton.small(
                heroTag: _url,
                tooltip: 'Open on Facebook',
                backgroundColor: kFacebookBlue,
                foregroundColor: Colors.white,
                onPressed: () => _open(_url),
                child: const Icon(Icons.open_in_new),
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _message(String text, {bool retry = false}) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.facebook, size: 48, color: kFacebookBlue),
          const SizedBox(height: 12),
          Text(text, textAlign: TextAlign.center),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            children: [
              if (retry)
                OutlinedButton(
                  onPressed: () => setState(() {
                    _failed = false;
                    _loading = true;
                    _web = null;
                  }),
                  child: const Text('Try again'),
                ),
              FilledButton.icon(onPressed: () => _open(_url), icon: const Icon(Icons.open_in_new), label: const Text('Open on Facebook')),
            ],
          ),
        ],
      ),
    ),
  );
}

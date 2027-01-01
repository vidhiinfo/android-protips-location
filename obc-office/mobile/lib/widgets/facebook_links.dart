import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

const kFacebookBlue = Color(0xFF1877F2);

/// The office's Facebook pages (Settings → General → Facebook on the server). Tapping opens the Facebook app or browser.
class FacebookLinks extends StatelessWidget {
  const FacebookLinks({super.key, required this.branding});

  final Map<String, dynamic> branding;

  @override
  Widget build(BuildContext context) {
    final links = ((branding['facebook_links'] as List?) ?? []).map((e) => (e as Map).cast<String, dynamic>()).toList();
    if (links.isEmpty) return const SizedBox.shrink();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Row(
            children: [
              Expanded(child: Divider(color: Colors.orange.shade100)),
              Flexible(
                flex: 4,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  child: Text(
                    '${branding['facebook_title'] ?? 'Follow us on Facebook'}',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontWeight: FontWeight.w600, color: Colors.grey.shade800),
                  ),
                ),
              ),
              Expanded(child: Divider(color: Colors.orange.shade100)),
            ],
          ),
        ),
        for (final l in links)
          Card(
            margin: const EdgeInsets.only(bottom: 8),
            elevation: 0,
            color: Colors.white,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(12),
              side: BorderSide(color: Colors.grey.shade200),
            ),
            child: ListTile(
              leading: const CircleAvatar(
                backgroundColor: kFacebookBlue,
                child: Icon(Icons.facebook, color: Colors.white),
              ),
              title: Text('${l['name']}', style: const TextStyle(fontWeight: FontWeight.w600)),
              subtitle: Text('${l['handle']}', maxLines: 1, overflow: TextOverflow.ellipsis),
              trailing: const Icon(Icons.open_in_new, size: 18, color: kFacebookBlue),
              onTap: () => launchUrl(Uri.parse('${l['url']}'), mode: LaunchMode.externalApplication),
            ),
          ),
      ],
    );
  }
}

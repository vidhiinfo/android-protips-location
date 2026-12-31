import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../session.dart';
import '../widgets/common.dart';
import '../widgets/voice.dart';

/// Parliament questions / Zero Hour: search by typing or speaking (Hindi / English).
class ParliamentScreen extends StatefulWidget {
  const ParliamentScreen({super.key});

  @override
  State<ParliamentScreen> createState() => _ParliamentScreenState();
}

class _ParliamentScreenState extends State<ParliamentScreen> {
  final _list = GlobalKey<PagedListState>();
  final _search = TextEditingController();
  String _q = '';
  String? _type;

  void _run(String v) {
    _q = v.trim();
    _list.currentState?.reload();
  }

  @override
  void initState() {
    super.initState();
    VoiceLang.current = (context.read<Session>().meta['voice_language'] as String?) ?? VoiceLang.current;
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();
    final types = s.lookups('parl_q_type');
    return Scaffold(
      appBar: AppBar(title: const Text('Parliament Questions'), actions: const [Padding(padding: EdgeInsets.only(right: 8), child: VoiceLangToggle())]),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
          child: Row(children: [
            Expanded(
              child: TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                onSubmitted: _run,
                decoration: InputDecoration(
                  hintText: 'Search — हिंदी या English',
                  prefixIcon: const Icon(Icons.search),
                  isDense: true,
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  suffixIcon: _search.text.isEmpty ? null : IconButton(icon: const Icon(Icons.clear), onPressed: () {
                    _search.clear();
                    _run('');
                    setState(() {});
                  }),
                ),
                onChanged: (_) => setState(() {}),
              ),
            ),
            const SizedBox(width: 8),
            VoiceMicButton(onText: (text, done) {
              setState(() => _search.text = text);
              if (done) _run(text);
            }),
          ]),
        ),
        SizedBox(
          height: 44,
          child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12), children: [
            for (final e in {null: 'All', ...types}.entries)
              Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(label: Text(e.value), selected: _type == e.key, onSelected: (_) {
                  setState(() => _type = e.key);
                  _list.currentState?.reload();
                }),
              ),
          ]),
        ),
        Expanded(
          child: PagedList(
            key: _list,
            fetch: (p) async => ApiPage.fromJson(await Api.instance.get('/parliament', query: {'page': p, 'q': _q, 'q_type': _type})),
            empty: 'No questions found.',
            itemBuilder: (ctx, q) => Card(
              margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 5),
              child: ListTile(
                title: Text(q['subject'], style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const SizedBox(height: 4),
                  Text([q['type_label'], fmtDate(q['raised_on']), q['ministry']].where((e) => e != null && '$e'.isNotEmpty).join(' · '),
                      style: TextStyle(fontSize: 12, color: Theme.of(ctx).colorScheme.primary)),
                  if ((q['snippet'] ?? '').toString().isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Text(q['snippet'], maxLines: 2, overflow: TextOverflow.ellipsis)),
                ]),
                trailing: q['has_answer'] == true ? const Icon(Icons.check_circle, color: Colors.green, size: 20) : null,
                onTap: () => Navigator.push(ctx, MaterialPageRoute(builder: (_) => ParliamentDetailScreen(id: q['id']))),
              ),
            ),
          ),
        ),
      ]),
    );
  }
}

class ParliamentDetailScreen extends StatelessWidget {
  const ParliamentDetailScreen({super.key, required this.id});

  final int id;

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Question')),
        body: FutureBuilder(
          future: Api.instance.get('/parliament/$id'),
          builder: (ctx, snap) {
            if (snap.hasError) return ErrorView(snap.error.toString());
            if (!snap.hasData) return const Center(child: CircularProgressIndicator());
            final q = (snap.data as Map).cast<String, dynamic>();
            final docs = ((q['documents'] as List?) ?? []).cast<Map<String, dynamic>>();
            return ListView(padding: const EdgeInsets.only(bottom: 24), children: [
              SectionCard(title: q['type_label'], trailing: StatusChip(q['status_label'] ?? ''), children: [
                Text(q['subject'], style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                InfoRow('Reference', q['reference_no']),
                InfoRow('House / session', [q['house'], q['session']].where((e) => e != null).join(' · ')),
                InfoRow('Date raised', fmtDate(q['raised_on'])),
                InfoRow('Question / notice no.', q['question_no']),
                InfoRow('Ministry', q['ministry']),
                InfoRow('Keywords', q['keywords']),
              ]),
              SectionCard(title: 'Text raised in the House', children: [SelectableText(q['question_text'] ?? '—', style: const TextStyle(height: 1.5))]),
              SectionCard(title: 'Government reply${q['answered_on'] != null ? ' · ${fmtDate(q['answered_on'])}' : ''}',
                  children: [SelectableText(q['answer_text'] ?? 'No reply recorded yet.', style: const TextStyle(height: 1.5))]),
              if (q['video_url'] != null)
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  child: OutlinedButton.icon(onPressed: () => launchUrl(Uri.parse(q['video_url']), mode: LaunchMode.externalApplication),
                      icon: const Icon(Icons.play_circle_outline), label: const Text('Watch video')),
                ),
              if (docs.isNotEmpty)
                SectionCard(title: 'Attachments', children: [
                  for (final d in docs)
                    ListTile(contentPadding: EdgeInsets.zero, leading: const Icon(Icons.attach_file), title: Text(d['name']),
                        onTap: () => openDocument(context, d['url'], d['name'])),
                ]),
            ]);
          },
        ),
      );
}

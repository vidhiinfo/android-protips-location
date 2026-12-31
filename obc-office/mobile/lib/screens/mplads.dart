import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../session.dart';
import '../widgets/common.dart';
import '../widgets/form_kit.dart';
import 'biodata.dart' show capturePages;
import 'members.dart' show PreviewImage;

/// MPLADS works: list, correspondence thread with departments, and adding letters by photographing pages.
class MpladsScreen extends StatefulWidget {
  const MpladsScreen({super.key});

  @override
  State<MpladsScreen> createState() => _MpladsScreenState();
}

class _MpladsScreenState extends State<MpladsScreen> {
  final _list = GlobalKey<PagedListState>();
  String _q = '';
  bool _overdue = false;

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();
    return Scaffold(
      appBar: AppBar(title: const Text('MPLADS Works')),
      body: Column(children: [
        SearchField(hint: 'Work, ref. no., place…', onChanged: (v) {
          _q = v;
          _list.currentState?.reload();
        }),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Row(children: [
            FilterChip(
              label: const Text('⏰ Reply overdue'),
              selected: _overdue,
              onSelected: (v) {
                setState(() => _overdue = v);
                _list.currentState?.reload();
              },
            ),
          ]),
        ),
        Expanded(
          child: PagedList(
            key: _list,
            fetch: (p) async => ApiPage.fromJson(await Api.instance.get('/mplads', query: {'page': p, 'q': _q, 'overdue': _overdue ? 1 : null})),
            empty: 'No MPLADS works.',
            itemBuilder: (ctx, w) => ListTile(
              title: Text(w['title'], maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600)),
              subtitle: Text([w['reference_no'], w['area'], w['amount_label']].where((e) => e != null && '$e'.isNotEmpty && e != '—').join(' · '),
                  maxLines: 1, overflow: TextOverflow.ellipsis),
              trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                StatusChip(w['status_label'] ?? ''),
                if ((w['overdue_count'] ?? 0) > 0) Text('⏰ ${w['overdue_count']} overdue', style: const TextStyle(fontSize: 11, color: Colors.red)),
              ]),
              onTap: () async {
                await Navigator.push(ctx, MaterialPageRoute(builder: (_) => MpladsDetailScreen(id: w['id'], canManage: s.canManage('mplads'))));
                _list.currentState?.reload();
              },
            ),
          ),
        ),
      ]),
    );
  }
}

class MpladsDetailScreen extends StatefulWidget {
  const MpladsDetailScreen({super.key, required this.id, required this.canManage});

  final int id;
  final bool canManage;

  @override
  State<MpladsDetailScreen> createState() => _MpladsDetailScreenState();
}

class _MpladsDetailScreenState extends State<MpladsDetailScreen> {
  late Future<Map<String, dynamic>> _future = _load();

  Future<Map<String, dynamic>> _load() async => (await Api.instance.get('/mplads/${widget.id}') as Map).cast<String, dynamic>();

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    return Scaffold(
      appBar: AppBar(title: const Text('MPLADS work')),
      floatingActionButton: widget.canManage
          ? FloatingActionButton.extended(
              icon: const Icon(Icons.document_scanner_outlined),
              label: const Text('Add letter'),
              onPressed: () async {
                final w = await _future;
                if (!context.mounted) return;
                final saved = await Navigator.push(context, MaterialPageRoute(builder: (_) => AddLetterScreen(work: w)));
                if (saved == true) setState(() => _future = _load());
              },
            )
          : null,
      body: FutureBuilder(
        future: _future,
        builder: (ctx, snap) {
          if (snap.hasError) return ErrorView(snap.error.toString(), onRetry: () => setState(() => _future = _load()));
          if (!snap.hasData) return const Center(child: CircularProgressIndicator());
          final w = snap.data!;
          final comms = ((w['communications'] as List?) ?? []).cast<Map<String, dynamic>>();
          return RefreshIndicator(
            onRefresh: () async => setState(() => _future = _load()),
            child: ListView(padding: const EdgeInsets.only(bottom: 90), children: [
              SectionCard(title: w['reference_no'], trailing: StatusChip(w['status_label'] ?? ''), children: [
                Text(w['title'], style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
                InfoRow('Financial year', w['financial_year']),
                InfoRow('Category', w['category']),
                InfoRow('Area', w['area']),
                InfoRow('Department', w['department']?['name']),
                InfoRow('Requested by', w['requested_by']),
                Row(children: [
                  Expanded(child: InfoRow('Estimated', w['estimated'])),
                  Expanded(child: InfoRow('Sanctioned', w['sanctioned'])),
                  Expanded(child: InfoRow('Released', w['released'])),
                ]),
              ]),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
                child: Text('Correspondence (${comms.length})', style: const TextStyle(fontWeight: FontWeight.w700)),
              ),
              if (comms.isEmpty) const Padding(padding: EdgeInsets.all(24), child: Center(child: Text('No letters yet.', style: TextStyle(color: Colors.grey)))),
              for (final c in comms) _Bubble(c: c, primary: primary),
            ]),
          );
        },
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble({required this.c, required this.primary});

  final Map<String, dynamic> c;
  final Color primary;

  @override
  Widget build(BuildContext context) {
    final out = c['direction'] == 'outgoing';
    final docs = ((c['documents'] as List?) ?? []).cast<Map<String, dynamic>>();
    return Align(
      alignment: out ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: EdgeInsets.fromLTRB(out ? 40 : 12, 6, out ? 12 : 40, 6),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: out ? primary.withValues(alpha: 0.07) : Colors.grey.shade100,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: out ? primary.withValues(alpha: 0.25) : Colors.grey.shade300),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${out ? '📤 Sent to' : '📥 From'} ${c['department'] ?? '—'}',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: out ? primary : Colors.grey.shade800)),
          Text([fmtDate(c['date']), if (c['letter_no'] != null) 'No. ${c['letter_no']}', if ((c['mode'] ?? '').toString().isNotEmpty) c['mode']].join(' · '),
              style: TextStyle(fontSize: 11, color: Colors.grey.shade600)),
          const SizedBox(height: 6),
          Text(c['subject'] ?? '', style: const TextStyle(fontWeight: FontWeight.w600)),
          if ((c['body'] ?? '').toString().isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Text(c['body'], maxLines: 6, overflow: TextOverflow.ellipsis)),
          if (out)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: c['replied'] == true
                  ? const StatusChip('Replied', color: Colors.green)
                  : c['overdue'] == true
                      ? StatusChip('Reply overdue (due ${fmtDate(c['reply_due_on'])})', color: Colors.red)
                      : c['reply_due_on'] != null
                          ? StatusChip('Reply due ${fmtDate(c['reply_due_on'])}', color: Colors.orange.shade800)
                          : const SizedBox.shrink(),
            ),
          if (docs.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Wrap(spacing: 8, runSpacing: 8, children: [
                for (final d in docs)
                  InkWell(
                    onTap: () => (d['mime'] ?? '').toString().startsWith('image/')
                        ? Navigator.push(context, MaterialPageRoute(builder: (_) => Scaffold(
                              appBar: AppBar(title: Text(d['name'])),
                              backgroundColor: Colors.black,
                              body: InteractiveViewer(maxScale: 5, child: Center(child: AuthImage(url: d['url'], fit: BoxFit.contain))),
                            )))
                        : openDocument(context, d['url'], d['name']),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(6),
                      child: SizedBox(
                        width: 56,
                        height: 70,
                        child: (d['mime'] ?? '').toString().startsWith('image/')
                            ? AuthImage(url: d['url'])
                            : Container(color: Colors.white, child: const Icon(Icons.picture_as_pdf_outlined, size: 32)),
                      ),
                    ),
                  ),
              ]),
            ),
        ]),
      ),
    );
  }
}

/// Record a letter sent or a reply received, attaching photographed pages.
class AddLetterScreen extends StatefulWidget {
  const AddLetterScreen({super.key, required this.work});

  final Map<String, dynamic> work;

  @override
  State<AddLetterScreen> createState() => _AddLetterScreenState();
}

class _AddLetterScreenState extends State<AddLetterScreen> {
  late final FormKit kit;
  final List<XFile> _pages = [];
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    kit = FormKit({
      'direction': 'incoming',
      'comm_date': DateFormat('yyyy-MM-dd').format(DateTime.now()),
      'department_id': widget.work['department']?['id'],
      'mode': 'letter',
    }, required: const ['direction', 'comm_date', 'subject']);
  }

  Future<void> _save() async {
    setState(() => _busy = true);
    try {
      await Api.instance.post('/mplads/${widget.work['id']}/communications', data: await Api.form({...kit.payload(), 'documents': _pages}));
      if (!mounted) return;
      toast(context, 'Saved');
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      kit.applyErrors(e);
      if (mounted) toast(context, e.fieldErrors.isEmpty ? e.message : 'Please check the highlighted fields', error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Session>();
    final departments = ((s.meta['departments'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text(widget.work['reference_no'] ?? 'Add letter')),
      body: ListenableBuilder(
        listenable: kit,
        builder: (ctx, _) => ListView(padding: const EdgeInsets.all(16), children: [
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'incoming', label: Text('📥 Reply received')),
              ButtonSegment(value: 'outgoing', label: Text('📤 Letter sent')),
            ],
            selected: {kit.str('direction') ?? 'incoming'},
            onSelectionChanged: (v) => kit.set('direction', v.first),
          ),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  const Expanded(child: Text('Letter pages', style: TextStyle(fontWeight: FontWeight.w600))),
                  TextButton.icon(
                    onPressed: () async {
                      final p = await capturePages(context);
                      setState(() => _pages.addAll(p));
                    },
                    icon: const Icon(Icons.add_a_photo_outlined),
                    label: const Text('Photograph'),
                  ),
                ]),
                if (_pages.isEmpty) const Text('Photograph each page of the letter.', style: TextStyle(color: Colors.grey, fontSize: 13)),
                if (_pages.isNotEmpty)
                  SizedBox(
                    height: 92,
                    child: ListView(scrollDirection: Axis.horizontal, children: [
                      for (var i = 0; i < _pages.length; i++)
                        Padding(
                          padding: const EdgeInsets.only(right: 8),
                          child: GestureDetector(onLongPress: () => setState(() => _pages.removeAt(i)), child: ClipRRect(borderRadius: BorderRadius.circular(6), child: PreviewImage(_pages[i], size: 84))),
                        ),
                    ]),
                  ),
                if (kit.errors.keys.any((k) => k.startsWith('documents')))
                  Text(kit.errors.entries.firstWhere((e) => e.key.startsWith('documents')).value, style: const TextStyle(color: Colors.red, fontSize: 12)),
              ]),
            ),
          ),
          const SizedBox(height: 12),
          kit.dropdown('department_id', 'Department', {for (final d in departments) '${d['id']}': d['name']}),
          kit.date(context, 'comm_date', 'Letter date', last: DateTime.now()),
          kit.text('letter_no', 'Letter / reference no.'),
          kit.dropdown('mode', 'Mode', s.lookups('comm_mode')),
          kit.text('subject', 'Subject'),
          kit.text('body', 'Summary / text', maxLines: 4),
          kit.dropdown('status', 'Update work status (optional)', s.lookups('mplads_status')),
          kit.text('sanctioned_amount', 'Sanctioned amount ₹ (if in this letter)', keyboard: TextInputType.number),
          const SizedBox(height: 8),
          FilledButton(
            onPressed: _busy ? null : _save,
            style: FilledButton.styleFrom(padding: const EdgeInsets.symmetric(vertical: 14)),
            child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)) : const Text('Save'),
          ),
        ]),
      ),
    );
  }
}

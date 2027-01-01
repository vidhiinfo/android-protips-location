import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../screens/members.dart';
import '../screens/mplads.dart';
import '../screens/parliament.dart';
import '../screens/petitions.dart';
import '../screens/tasks.dart';

/// Opens the app screen for a module, or the web page (in the browser) for modules the app has no screen for.
void openModule(BuildContext context, String? module, String? href) {
  final screens = <String, Widget Function()>{
    'members': () => const MembersScreen(),
    'tasks': () => const TasksScreen(),
    'petitions': () => const PetitionsScreen(),
    'mplads': () => const MpladsScreen(),
    'parliament': () => const ParliamentScreen(),
  };
  final b = screens[module];
  if (b != null) {
    Navigator.push(context, MaterialPageRoute(builder: (_) => b()));
  } else if (href != null && href.isNotEmpty) {
    launchUrl(Uri.parse(href), mode: LaunchMode.externalApplication);
  }
}

Widget _heading(BuildContext context, String text, {Widget? trailing}) => Padding(
  padding: const EdgeInsets.fromLTRB(16, 18, 16, 8),
  child: Row(
    children: [
      Expanded(
        child: Text(
          text.toUpperCase(),
          style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, letterSpacing: .6, color: Colors.grey.shade700),
        ),
      ),
      ?trailing,
    ],
  ),
);

/// "Needs attention today" — red / amber cards with a count; only items above zero.
class AttentionStrip extends StatelessWidget {
  const AttentionStrip({super.key, required this.items});
  final List<Map<String, dynamic>> items;

  @override
  Widget build(BuildContext context) {
    final urgent = items.where((a) => ((a['count'] as num?) ?? 0) > 0).toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _heading(
          context,
          'Needs attention today',
          trailing: urgent.isEmpty
              ? Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                  decoration: BoxDecoration(color: Colors.green.shade50, borderRadius: BorderRadius.circular(99)),
                  child: Text(
                    '✓ All clear',
                    style: TextStyle(color: Colors.green.shade800, fontSize: 12, fontWeight: FontWeight.w600),
                  ),
                )
              : null,
        ),
        if (urgent.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Text(
              'Nothing overdue — no pending approvals, overdue replies, petitions or urgent rail requests.',
              style: TextStyle(color: Colors.grey.shade600),
            ),
          ),
        for (final a in urgent)
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
            child: Material(
              color: a['tone'] == 'red' ? const Color(0xFFFEF2F2) : const Color(0xFFFFFBEB),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(14),
                side: BorderSide(color: a['tone'] == 'red' ? const Color(0xFFFECACA) : const Color(0xFFFDE68A)),
              ),
              child: InkWell(
                borderRadius: BorderRadius.circular(14),
                onTap: () => openModule(context, a['module'] as String?, a['href'] as String?),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Row(
                    children: [
                      CircleAvatar(
                        radius: 22,
                        backgroundColor: a['tone'] == 'red' ? const Color(0xFFDC2626) : const Color(0xFFD97706),
                        child: Text(
                          '${a['count']}',
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 17),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${a['label']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                            Text('${a['hint']}', style: TextStyle(fontSize: 12.5, color: Colors.grey.shade700)),
                          ],
                        ),
                      ),
                      Icon(Icons.chevron_right, color: Colors.grey.shade500),
                    ],
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

const _tone = {'red': Color(0xFFDC2626), 'amber': Color(0xFFB45309), 'green': Color(0xFF15803D)};

/// President's Office: one card per module (Parliament, Railway EQ, Transfers, Petitions, MPLADS).
class OfficeCards extends StatelessWidget {
  const OfficeCards({super.key, required this.cards});
  final List<Map<String, dynamic>> cards;

  String _crore(num v) => '₹${(v / 10000000).toStringAsFixed(2)} Cr';

  @override
  Widget build(BuildContext context) {
    if (cards.isEmpty) return const SizedBox.shrink();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _heading(context, "President's Office"),
        for (final c in cards)
          Card(
            margin: const EdgeInsets.fromLTRB(12, 0, 12, 10),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: () => openModule(context, c['key'] as String?, c['href'] as String?),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(14, 12, 14, 8),
                    child: Row(
                      children: [
                        Text('${c['icon']}  ${c['title']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                        const Spacer(),
                        Flexible(
                          child: Text(
                            '${c['subtitle'] ?? ''}',
                            textAlign: TextAlign.right,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                          ),
                        ),
                      ],
                    ),
                  ),
                  if (c['money'] is Map) _money((c['money'] as Map).cast<String, dynamic>()),
                  const Divider(height: 1),
                  IntrinsicHeight(
                    child: Row(
                      children: [
                        for (final (i, st) in ((c['stats'] as List?) ?? []).indexed) ...[
                          if (i > 0) VerticalDivider(width: 1, color: Colors.grey.shade200),
                          Expanded(
                            child: Padding(
                              padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 4),
                              child: Column(
                                children: [
                                  Text(
                                    '${st[1]}',
                                    style: TextStyle(
                                      fontSize: 22,
                                      fontWeight: FontWeight.w700,
                                      color: (st[1] as num) == 0 ? Colors.grey.shade400 : (_tone[st.length > 2 ? st[2] : null] ?? Colors.black87),
                                    ),
                                  ),
                                  Text(
                                    '${st[0]}',
                                    textAlign: TextAlign.center,
                                    style: TextStyle(fontSize: 11.5, color: Colors.grey.shade600),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }

  Widget _money(Map<String, dynamic> m) {
    final ent = ((m['entitlement'] as num?) ?? 0).clamp(1, double.infinity);
    double f(String k) => (((m[k] as num?) ?? 0) / ent).clamp(0, 1).toDouble();
    Widget bar(double w, Color c) => FractionallySizedBox(
      widthFactor: w,
      child: Container(
        decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(9)),
      ),
    );
    Widget legend(String label, String key, Color c) => Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 8,
          height: 8,
          decoration: BoxDecoration(color: c, shape: BoxShape.circle),
        ),
        const SizedBox(width: 4),
        Text('$label ', style: const TextStyle(fontSize: 12)),
        Text(_crore((m[key] as num?) ?? 0), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
      ],
    );
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(9),
            child: SizedBox(
              height: 14,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  Container(color: Colors.grey.shade100),
                  Align(alignment: Alignment.centerLeft, child: bar(f('recommended'), const Color(0xFFFED7AA))),
                  Align(alignment: Alignment.centerLeft, child: bar(f('sanctioned'), const Color(0xFFFB923C))),
                  Align(alignment: Alignment.centerLeft, child: bar(f('released'), const Color(0xFFC2410C))),
                ],
              ),
            ),
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 14,
            runSpacing: 4,
            children: [
              legend('Entitlement', 'entitlement', Colors.grey.shade300),
              legend('Recommended', 'recommended', const Color(0xFFFED7AA)),
              legend('Sanctioned', 'sanctioned', const Color(0xFFFB923C)),
              legend('Released', 'released', const Color(0xFFC2410C)),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'Balance to recommend: ${_crore(((m['entitlement'] as num? ?? 0) - (m['recommended'] as num? ?? 0)).clamp(0, double.infinity))}',
            style: TextStyle(fontSize: 12, color: Colors.grey.shade700),
          ),
        ],
      ),
    );
  }
}

/// Organisation health: India tile map (national view), strongest / weakest areas, data quality.
class HealthSection extends StatelessWidget {
  const HealthSection({super.key, required this.health, required this.rows, required this.by});
  final Map<String, dynamic> health;
  final List<Map<String, dynamic>> rows;
  final String by;

  static const _tiles = <String, (String, int, int)>{
    'Jammu and Kashmir': ('JK', 3, 0),
    'Ladakh': ('LA', 4, 0),
    'Punjab': ('PB', 2, 1),
    'Himachal Pradesh': ('HP', 3, 1),
    'Uttarakhand': ('UK', 4, 1),
    'Chandigarh': ('CH', 2, 2),
    'Haryana': ('HR', 3, 2),
    'Delhi': ('DL', 4, 2),
    'Uttar Pradesh': ('UP', 5, 2),
    'Bihar': ('BR', 6, 2),
    'Sikkim': ('SK', 7, 2),
    'Arunachal Pradesh': ('AR', 9, 2),
    'Rajasthan': ('RJ', 2, 3),
    'Madhya Pradesh': ('MP', 4, 3),
    'Jharkhand': ('JH', 6, 3),
    'West Bengal': ('WB', 7, 3),
    'Assam': ('AS', 8, 3),
    'Nagaland': ('NL', 9, 3),
    'Gujarat': ('GJ', 1, 4),
    'Dadra and Nagar Haveli and Daman and Diu': ('DD', 2, 4),
    'Maharashtra': ('MH', 3, 4),
    'Chhattisgarh': ('CG', 5, 4),
    'Odisha': ('OD', 6, 4),
    'Meghalaya': ('ML', 8, 4),
    'Manipur': ('MN', 9, 4),
    'Goa': ('GA', 2, 5),
    'Karnataka': ('KA', 3, 5),
    'Telangana': ('TG', 4, 5),
    'Andhra Pradesh': ('AP', 5, 5),
    'Tripura': ('TR', 8, 5),
    'Mizoram': ('MZ', 9, 5),
    'Kerala': ('KL', 3, 6),
    'Tamil Nadu': ('TN', 4, 6),
    'Puducherry': ('PY', 5, 6),
    'Lakshadweep': ('LD', 1, 7),
    'Andaman and Nicobar Islands': ('AN', 8, 7),
  };

  @override
  Widget build(BuildContext context) {
    final area = by.toLowerCase();
    final top = ((health['top'] as List?) ?? []).cast<Map>();
    final weak = ((health['weak'] as List?) ?? []).cast<Map>();
    final quality = ((health['quality'] as List?) ?? []);
    final active = (health['active_total'] as num?) ?? 0;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _heading(context, 'Organisation health'),
        if (by == 'State') _map(context),
        _list(context, '💪 Strongest ${area}s', top, (r) => '${r['bearers']}', empty: 'No bearers entered yet.'),
        _list(
          context,
          '⚠️ Need strengthening',
          weak,
          (r) => (r['bearers'] as num) == 0
              ? 'no bearers yet · 0'
              : ((r['vacancies'] as num) > 0 ? '${r['vacancies']} posts vacant · ${r['bearers']}' : '${r['bearers']}'),
        ),
        Card(
          margin: const EdgeInsets.fromLTRB(12, 0, 12, 10),
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        '✅ Data quality',
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
                      ),
                    ),
                    Text('$active active', style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
                  ],
                ),
                const SizedBox(height: 10),
                for (final q in quality) ...[
                  Builder(
                    builder: (_) {
                      final p = (q[1] as num).toInt();
                      final c = p >= 90 ? const Color(0xFF16A34A) : (p >= 60 ? const Color(0xFFD97706) : const Color(0xFFDC2626));
                      return Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Text('${q[0]}'),
                              const Spacer(),
                              Text(
                                '$p%',
                                style: TextStyle(fontWeight: FontWeight.w700, color: active == 0 ? Colors.grey : c),
                              ),
                            ],
                          ),
                          const SizedBox(height: 4),
                          LinearProgressIndicator(
                            value: p / 100,
                            minHeight: 7,
                            color: c,
                            backgroundColor: Colors.grey.shade100,
                            borderRadius: BorderRadius.circular(6),
                          ),
                          const SizedBox(height: 10),
                        ],
                      );
                    },
                  ),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _list(BuildContext context, String title, List<Map> items, String Function(Map) right, {String? empty}) => Card(
    margin: const EdgeInsets.fromLTRB(12, 0, 12, 10),
    child: Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 4, 14, 4),
            child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
          ),
          if (items.isEmpty && empty != null)
            Padding(
              padding: const EdgeInsets.all(14),
              child: Text(empty, style: TextStyle(color: Colors.grey.shade500)),
            ),
          for (final r in items)
            ListTile(
              dense: true,
              title: Text('${r['name']}', overflow: TextOverflow.ellipsis),
              trailing: Text(right(r), style: const TextStyle(fontSize: 13)),
            ),
        ],
      ),
    ),
  );

  Widget _map(BuildContext context) {
    final byName = {for (final r in rows) r['name'] as String: r};
    final max = ((health['max'] as num?) ?? 1).clamp(1, 1 << 30);
    final stale = ((health['stale_ids'] as List?) ?? []).toSet();
    final cells = <Widget>[];
    for (var row = 0; row <= 7; row++) {
      for (var col = 0; col <= 9; col++) {
        final hit = _tiles.entries.where((e) => e.value.$2 == col && e.value.$3 == row).firstOrNull;
        final r = hit == null ? null : byName[hit.key];
        if (r == null) {
          cells.add(const SizedBox.shrink());
          continue;
        }
        final b = (r['bearers'] as num?) ?? 0;
        final v = b / max;
        final dark = v > .5;
        cells.add(
          Tooltip(
            message: '${hit!.key}: $b bearers${stale.contains(r['id']) ? ' · no update in 30 days' : ''}',
            triggerMode: TooltipTriggerMode.tap,
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                Container(
                  decoration: BoxDecoration(
                    color: b > 0 ? Color.fromRGBO(234, 88, 12, .18 + .82 * v) : Colors.grey.shade100,
                    borderRadius: BorderRadius.circular(6),
                  ),
                  alignment: Alignment.center,
                  child: FittedBox(
                    child: Padding(
                      padding: const EdgeInsets.all(2),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            hit.value.$1,
                            style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: dark ? Colors.white : Colors.blueGrey.shade800),
                          ),
                          Text('$b', style: TextStyle(fontSize: 10, color: dark ? Colors.white : Colors.blueGrey.shade700)),
                        ],
                      ),
                    ),
                  ),
                ),
                if (stale.contains(r['id']))
                  Positioned(
                    top: -2,
                    right: -2,
                    child: Container(
                      width: 8,
                      height: 8,
                      decoration: BoxDecoration(
                        color: Colors.red,
                        shape: BoxShape.circle,
                        border: Border.all(color: Colors.white, width: 1.5),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        );
      }
    }
    return Card(
      margin: const EdgeInsets.fromLTRB(12, 0, 12, 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    '🗺️ Strength by state',
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
                  ),
                ),
                Text('tap a state', style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
              ],
            ),
            const SizedBox(height: 10),
            GridView.count(
              crossAxisCount: 10,
              mainAxisSpacing: 3,
              crossAxisSpacing: 3,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              children: cells,
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 12,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text('Fewer ', style: TextStyle(fontSize: 12)),
                    Container(
                      width: 48,
                      height: 10,
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(4),
                        gradient: const LinearGradient(colors: [Color(0x2EEA580C), Color(0xFFEA580C)]),
                      ),
                    ),
                    const Text(' More', style: TextStyle(fontSize: 12)),
                  ],
                ),
                Text.rich(
                  TextSpan(
                    children: [
                      WidgetSpan(
                        alignment: PlaceholderAlignment.middle,
                        child: Container(
                          width: 8,
                          height: 8,
                          decoration: const BoxDecoration(color: Colors.red, shape: BoxShape.circle),
                        ),
                      ),
                      TextSpan(text: ' No update in 30 days (${stale.length})'),
                    ],
                  ),
                  style: const TextStyle(fontSize: 12),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:obc_office/widgets/dashboard_cards.dart';
import 'package:obc_office/widgets/facebook_links.dart';
import 'package:obc_office/screens/facebook_feed.dart';
import 'package:obc_office/session.dart';
import 'package:provider/provider.dart';

void main() {
  final d = jsonDecode(File('test/fixtures/dashboard.json').readAsStringSync()) as Map<String, dynamic>;
  List<Map<String, dynamic>> list(String k) => ((d[k] as List?) ?? []).map((e) => (e as Map).cast<String, dynamic>()).toList();

  for (final width in [360.0, 414.0]) {
    testWidgets('dashboard cards render on a ${width.toInt()} px phone without overflow', (tester) async {
      tester.view.physicalSize = Size(width * 3, 2400 * 3);
      tester.view.devicePixelRatio = 3;
      addTearDown(tester.view.reset);
      final rows = ((d['breakdown']['rows'] as List)).map((e) => (e as Map).cast<String, dynamic>()).toList();
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: ListView(
              children: [
                AttentionStrip(items: list('attention')),
                OfficeCards(cards: list('office_cards')),
                HealthSection(health: (d['health'] as Map).cast<String, dynamic>(), rows: rows, by: d['breakdown']['by'] as String),
              ],
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('NEEDS ATTENTION TODAY'), findsOneWidget);
      expect(find.text("PRESIDENT'S OFFICE"), findsOneWidget);
      expect(find.text('🗺️ Strength by state'), findsOneWidget);
      expect(find.text('UP'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('all clear when nothing is overdue', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: AttentionStrip(
            items: [
              {'label': 'x', 'count': 0, 'tone': 'red'},
            ],
          ),
        ),
      ),
    );
    expect(find.text('✓ All clear'), findsOneWidget);
  });

  testWidgets('Facebook pages list shows every page, and nothing when none are set', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: FacebookLinks(
              branding: {
                'facebook_title': 'हमसे जुड़ें · Follow us on Facebook',
                'facebook_links': [
                  {'name': 'BJP OBC Morcha', 'url': 'https://www.facebook.com/a', 'handle': 'facebook.com/a'},
                  {'name': 'OBC Morcha Uttar Pradesh', 'url': 'https://www.facebook.com/b', 'handle': 'facebook.com/b'},
                ],
              },
            ),
          ),
        ),
      ),
    );
    expect(find.text('BJP OBC Morcha'), findsOneWidget);
    expect(find.text('OBC Morcha Uttar Pradesh'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: FacebookLinks(branding: {})),
      ),
    );
    expect(find.byIcon(Icons.facebook), findsNothing);
  });

  testWidgets('Facebook updates screen explains when no pages are set', (tester) async {
    await tester.pumpWidget(
      ChangeNotifierProvider(
        create: (_) => Session(),
        child: const MaterialApp(home: FacebookFeedScreen()),
      ),
    );
    expect(find.textContaining('No Facebook pages added yet'), findsOneWidget);
  });

  test('page list comes from branding', () {
    expect(
      FacebookFeedScreen.pages({
        'facebook_links': [
          {'name': 'A', 'url': 'https://www.facebook.com/a'},
        ],
      }).single['name'],
      'A',
    );
    expect(FacebookFeedScreen.pages({}), isEmpty);
  });
}

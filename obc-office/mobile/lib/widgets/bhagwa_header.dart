import 'dart:async';
import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../session.dart';
import 'common.dart';

/// Bhagwa (saffron) colours shared by the login screen and the app.
class Bhagwa {
  static const light = Color(0xFFFFB347);
  static const saffron = Color(0xFFFF9933);
  static const deep = Color(0xFFF57C00);
  static const dark = Color(0xFFD84315);
  static const gold = Color(0xFFFFD166);
  static const gradient = LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [light, saffron, deep, dark], stops: [0, .3, .6, 1]);
}

/// Animated saffron header for the login screen: logo and office name, the leader's round photo
/// inside a turning chakra and golden ring, name and designations, and rotating OBC highlights.
class BhagwaHeader extends StatefulWidget {
  const BhagwaHeader({super.key, required this.session});
  final Session session;

  @override
  State<BhagwaHeader> createState() => _BhagwaHeaderState();
}

class _BhagwaHeaderState extends State<BhagwaHeader> with SingleTickerProviderStateMixin {
  late final AnimationController _spin = AnimationController(vsync: this, duration: const Duration(seconds: 60));
  Timer? _timer;
  int _slide = 0;

  List<Map<String, String>> get _highlights {
    final raw = widget.session.branding['login_highlights'];
    if (raw is! List) return const [];
    return [
      for (final h in raw)
        if (h is Map) {'title': '${h['title'] ?? ''}', 'detail': '${h['detail'] ?? ''}'},
    ];
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      if (MediaQuery.of(context).disableAnimations) return;
      _spin.repeat();
      _timer = Timer.periodic(const Duration(milliseconds: 4500), (_) {
        final n = _highlights.length;
        if (n > 1 && mounted) setState(() => _slide = (_slide + 1) % n);
      });
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _spin.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.session;
    final photo = s.branding['leader_photo_url'] as String?;
    final name = (s.branding['leader_name'] ?? '').toString();
    final zoom = ((s.branding['leader_photo_zoom'] as num?) ?? 100) / 100;
    final posY = ((s.branding['leader_photo_y'] as num?) ?? 100) / 100;
    final tagline = (s.branding['login_tagline'] ?? '').toString();
    final highlights = _highlights;
    final slide = highlights.isEmpty ? null : highlights[_slide % highlights.length];

    return ClipRRect(
      borderRadius: BorderRadius.circular(28),
      child: Container(
        decoration: const BoxDecoration(gradient: Bhagwa.gradient),
        child: Stack(
          children: [
            // rising embers
            Positioned.fill(
              child: AnimatedBuilder(
                animation: _spin,
                builder: (_, _) => CustomPaint(painter: _EmberPainter(_spin.value)),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
              child: Column(
                children: [
                  // logo + office name
                  Row(
                    children: [
                      Container(
                        width: 56,
                        height: 56,
                        padding: const EdgeInsets.all(3),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          shape: BoxShape.circle,
                          boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: .2), blurRadius: 8)],
                        ),
                        child: Image.asset('assets/images/bjp-logo.png'),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              (s.branding['org_name'] ?? s.orgName).toString(),
                              style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w800, height: 1.2),
                            ),
                            const SizedBox(height: 2),
                            Text('सामाजिक न्याय · सम्मान · सहभागिता', style: TextStyle(color: Colors.white.withValues(alpha: .9), fontSize: 15)),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 22),
                  // chakra + golden ring + round photo
                  SizedBox(
                    width: 230,
                    height: 230,
                    child: AnimatedBuilder(
                      animation: _spin,
                      builder: (_, child) => Stack(
                        alignment: Alignment.center,
                        children: [
                          Transform.rotate(
                            angle: _spin.value * 2 * math.pi,
                            child: CustomPaint(size: const Size(230, 230), painter: _ChakraPainter()),
                          ),
                          Transform.rotate(
                            angle: _spin.value * 6 * math.pi,
                            child: Container(
                              width: 160,
                              height: 160,
                              decoration: const BoxDecoration(
                                shape: BoxShape.circle,
                                gradient: SweepGradient(
                                  colors: [
                                    Color(0xFFFFF3C4),
                                    Bhagwa.gold,
                                    Color(0xFFE65100),
                                    Bhagwa.gold,
                                    Color(0xFFFFF3C4),
                                    Bhagwa.gold,
                                    Color(0xFFE65100),
                                    Bhagwa.gold,
                                    Color(0xFFFFF3C4),
                                  ],
                                ),
                              ),
                            ),
                          ),
                          child!,
                        ],
                      ),
                      child: Container(
                        width: 146,
                        height: 146,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: photo == null ? Bhagwa.deep : Colors.white,
                          border: Border.all(color: Colors.white, width: 4),
                          boxShadow: [BoxShadow(color: const Color(0xFF7A1E00).withValues(alpha: .35), blurRadius: 18, offset: const Offset(0, 6))],
                        ),
                        clipBehavior: Clip.antiAlias,
                        child: photo == null
                            ? Center(
                                child: Text(
                                  initials(name.replaceAll('श्री', '').replaceAll('Shri', '')),
                                  style: const TextStyle(fontSize: 48, color: Colors.white, fontWeight: FontWeight.bold),
                                ),
                              )
                            : Padding(
                                padding: const EdgeInsets.only(top: 10),
                                child: Transform.scale(
                                  scale: zoom.toDouble(),
                                  alignment: Alignment(0, posY * 2 - 1),
                                  child: Image.network(
                                    photo,
                                    fit: BoxFit.contain,
                                    alignment: Alignment(0, posY * 2 - 1),
                                    errorBuilder: (_, _, _) => const Icon(Icons.person, size: 64, color: Bhagwa.deep),
                                  ),
                                ),
                              ),
                      ),
                    ),
                  ),
                  const SizedBox(height: 10),
                  Text(
                    name,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 28,
                      fontWeight: FontWeight.w800,
                      shadows: [Shadow(color: Color(0x66781E00), blurRadius: 8, offset: Offset(0, 2))],
                    ),
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    alignment: WrapAlignment.center,
                    spacing: 6,
                    runSpacing: 6,
                    children: [
                      for (final line in s.leaderDesignations)
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                          decoration: BoxDecoration(
                            color: Colors.white.withValues(alpha: .16),
                            borderRadius: BorderRadius.circular(99),
                            border: Border.all(color: Colors.white.withValues(alpha: .3)),
                          ),
                          child: Text(
                            line,
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: Colors.white, fontSize: 14, fontWeight: FontWeight.w500),
                          ),
                        ),
                    ],
                  ),
                  if (tagline.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 10),
                      child: Text(
                        '“$tagline”',
                        textAlign: TextAlign.center,
                        style: const TextStyle(color: Colors.white, fontSize: 16, fontStyle: FontStyle.italic, fontWeight: FontWeight.w600),
                      ),
                    ),
                  if (slide != null) ...[
                    const SizedBox(height: 16),
                    AnimatedSwitcher(
                      duration: const Duration(milliseconds: 600),
                      transitionBuilder: (c, a) => FadeTransition(
                        opacity: a,
                        child: SlideTransition(
                          position: Tween(begin: const Offset(0, .15), end: Offset.zero).animate(a),
                          child: c,
                        ),
                      ),
                      child: Container(
                        key: ValueKey(_slide),
                        width: double.infinity,
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: Colors.black.withValues(alpha: .15),
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(color: Colors.white.withValues(alpha: .25)),
                        ),
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const CircleAvatar(
                              radius: 15,
                              backgroundColor: Colors.white,
                              child: Icon(Icons.star, size: 17, color: Color(0xFFE65100)),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    slide['title']!,
                                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15),
                                  ),
                                  if (slide['detail']!.isNotEmpty)
                                    Text(slide['detail']!, style: TextStyle(color: Colors.white.withValues(alpha: .92), fontSize: 13.5)),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    if (highlights.length > 1)
                      Padding(
                        padding: const EdgeInsets.only(top: 10),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            for (var i = 0; i < highlights.length; i++)
                              GestureDetector(
                                onTap: () => setState(() => _slide = i),
                                child: AnimatedContainer(
                                  duration: const Duration(milliseconds: 300),
                                  margin: const EdgeInsets.symmetric(horizontal: 3),
                                  width: i == _slide % highlights.length ? 22 : 7,
                                  height: 7,
                                  decoration: BoxDecoration(
                                    color: Colors.white.withValues(alpha: i == _slide % highlights.length ? 1 : .5),
                                    borderRadius: BorderRadius.circular(9),
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ChakraPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final c = size.center(Offset.zero);
    final r = size.width / 2 - 2;
    final line = Paint()
      ..color = Colors.white.withValues(alpha: .28)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4;
    canvas.drawCircle(c, r, line);
    canvas.drawCircle(c, r * .84, line..strokeWidth = .8);
    for (var i = 0; i < 24; i++) {
      final a = i * math.pi / 12;
      canvas.drawLine(c, c + Offset(math.cos(a), math.sin(a)) * r, line);
    }
    final petal = Paint()..color = const Color(0xFFFFF3C4).withValues(alpha: .22);
    for (var i = 0; i < 12; i++) {
      canvas.save();
      canvas.translate(c.dx, c.dy);
      canvas.rotate(i * math.pi / 6);
      canvas.drawOval(Rect.fromCenter(center: Offset(0, -r * .74), width: r * .16, height: r * .44), petal);
      canvas.restore();
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

/// Small glowing dots drifting upward, like diya embers.
class _EmberPainter extends CustomPainter {
  _EmberPainter(this.t);
  final double t;

  @override
  void paint(Canvas canvas, Size size) {
    for (var i = 1; i <= 16; i++) {
      final speed = 3 + (i * 5) % 7; // cycles per minute-long loop
      final p = (t * speed + i * .137) % 1.0;
      final x = ((i * 37) % 100) / 100 * size.width;
      final y = size.height * (1.05 - p * 1.15);
      final r = 2.0 + (i * 7) % 5;
      final fade = p < .1 ? p * 10 : (1 - p);
      final paint = Paint()
        ..shader = RadialGradient(
          colors: [
            const Color(0xFFFFF7D6).withValues(alpha: .9 * fade),
            const Color(0x00FFD27A),
          ],
        ).createShader(Rect.fromCircle(center: Offset(x, y), radius: r * 2));
      canvas.drawCircle(Offset(x, y), r * 2, paint);
    }
  }

  @override
  bool shouldRepaint(covariant _EmberPainter old) => old.t != t;
}

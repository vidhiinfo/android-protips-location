import 'package:material_ui/material_ui.dart';
import 'package:speech_to_text/speech_recognition_result.dart';
import 'package:speech_to_text/speech_to_text.dart';

/// Voice language for speech input: Hindi or English (India).
class VoiceLang {
  static String current = 'hi-IN';
}

/// 🎤 button: listens on the phone's speech recogniser and reports the recognised text.
/// [onText] gets partial text while speaking and `done == true` at the end.
class VoiceMicButton extends StatefulWidget {
  const VoiceMicButton({super.key, required this.onText});

  final void Function(String text, bool done) onText;

  @override
  State<VoiceMicButton> createState() => _VoiceMicButtonState();
}

class _VoiceMicButtonState extends State<VoiceMicButton> {
  static final SpeechToText _stt = SpeechToText();
  bool _listening = false;

  Future<void> _toggle() async {
    if (_listening) {
      await _stt.stop();
      setState(() => _listening = false);
      return;
    }
    final ok = await _stt.initialize(onStatus: (s) {
      if ((s == 'done' || s == 'notListening') && mounted) setState(() => _listening = false);
    }, onError: (_) {
      if (mounted) setState(() => _listening = false);
    });
    if (!ok) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Voice input is not available. Please allow microphone access.')));
      }
      return;
    }
    setState(() => _listening = true);
    await _stt.listen(
      onResult: (SpeechRecognitionResult r) => widget.onText(r.recognizedWords, r.finalResult),
      listenOptions: SpeechListenOptions(
        localeId: VoiceLang.current.replaceAll('-', '_'),
        partialResults: true,
        listenFor: const Duration(seconds: 60),
        pauseFor: const Duration(seconds: 4),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => IconButton.filled(
        tooltip: 'Speak',
        style: IconButton.styleFrom(backgroundColor: _listening ? Colors.red : Theme.of(context).colorScheme.primaryContainer),
        icon: Icon(_listening ? Icons.stop : Icons.mic, color: _listening ? Colors.white : Theme.of(context).colorScheme.primary),
        onPressed: _toggle,
      );
}

/// हिं / EN switch for the voice language.
class VoiceLangToggle extends StatefulWidget {
  const VoiceLangToggle({super.key});

  @override
  State<VoiceLangToggle> createState() => _VoiceLangToggleState();
}

class _VoiceLangToggleState extends State<VoiceLangToggle> {
  @override
  Widget build(BuildContext context) => SegmentedButton<String>(
        showSelectedIcon: false,
        style: const ButtonStyle(visualDensity: VisualDensity.compact),
        segments: const [ButtonSegment(value: 'hi-IN', label: Text('हिं')), ButtonSegment(value: 'en-IN', label: Text('EN'))],
        selected: {VoiceLang.current},
        onSelectionChanged: (v) => setState(() => VoiceLang.current = v.first),
      );
}

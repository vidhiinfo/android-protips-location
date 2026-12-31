{{-- 🎤 button that fills $target (CSS selector) by speech. Hidden automatically where the browser has no speech recognition. --}}
<button type="button" hidden data-voice="{{ $target }}" @if (! empty($submit)) data-voice-submit @endif class="voice-btn" title="Speak (voice to text)" aria-label="Voice input" aria-pressed="false">🎤</button>

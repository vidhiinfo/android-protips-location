import { useState } from 'react';
import { api } from '../api.js';

/**
 * Small "✨ Write with AI" helper: asks for rough notes, calls an AI endpoint, hands the result back.
 * build(notes) returns the request body; onResult(result) applies it to the form.
 */
export default function AiDraft({ endpoint, build, onResult, label = '✨ Write with AI', placeholder }) {
  const [open, setOpen] = useState(false);
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const run = async () => {
    setBusy(true); setError('');
    try {
      onResult(await api(endpoint, { method: 'POST', body: build(notes) }));
      setOpen(false); setNotes('');
    } catch (e) { setError(e.message); } finally { setBusy(false); }
  };

  if (!open) return <button type="button" className="btn ghost sm ai-btn" onClick={() => setOpen(true)}>{label}</button>;
  return (
    <div className="ai-draft">
      <textarea rows="3" maxLength="1500" value={notes} onChange={(e) => setNotes(e.target.value)} placeholder={placeholder} autoFocus />
      {error && <p className="ai-note err">{error}</p>}
      <div className="row">
        <button type="button" className="btn sm" disabled={busy} onClick={run}>{busy ? 'Writing…' : 'Write it'}</button>
        <button type="button" className="link" onClick={() => setOpen(false)}>Cancel</button>
        <span className="muted small">Check the text before you save. You can edit it.</span>
      </div>
    </div>
  );
}

import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';

/** "Describe who you need" box: Claude turns the text into search filters. */
export default function AiSearch({ onFilters }) {
  const { user, meta } = useSession();
  const [query, setQuery] = useState('');
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState(null); // { ok?: summary, error?: message }
  if (!meta?.ai) return null;

  const run = async (e) => {
    e.preventDefault();
    setBusy(true); setNote(null);
    try {
      const r = await api('/ai/search', { method: 'POST', body: { query } });
      onFilters(r.filters);
      setNote({ ok: r.summary });
    } catch (err) { setNote({ error: err.message }); } finally { setBusy(false); }
  };

  return (
    <div className="ai-box">
      <div className="ai-label">✨ Describe who you need, in English or Hindi</div>
      {user ? (
        <form className="searchbar" onSubmit={run}>
          <input value={query} onChange={(e) => setQuery(e.target.value)} maxLength="500" required
            placeholder="e.g. Female steno in Ludhiana, Hindi shorthand 100 wpm, under ₹30,000" aria-label="Describe who you need" />
          <button className="btn" disabled={busy}>{busy ? 'Thinking…' : 'Find with AI'}</button>
        </form>
      ) : (
        <p className="ai-login"><Link to="/login">Log in</Link> to search by describing the stenographer you need.</p>
      )}
      {note?.ok && <p className="ai-note">AI understood: <b>{note.ok}</b>. Filters are set below; adjust them any time.</p>}
      {note?.error && <p className="ai-note err">{note.error}</p>}
    </div>
  );
}

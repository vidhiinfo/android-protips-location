import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, cap } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Alert, Avatar } from '../components/ui.jsx';

const FILTER_KEYS = ['gender', 'state', 'district', 'language', 'qualification', 'availability', 'minShorthand', 'minExperience', 'maxSalary', 'verified', 'q'];

/** Employer describes the job; Claude ranks the available stenographers (within the current filters) with reasons. */
export default function Match() {
  const { meta } = useSession();
  const [params] = useSearchParams();
  const filters = Object.fromEntries(FILTER_KEYS.map((k) => [k, params.get(k)]).filter(([, v]) => v));
  const [job, setJob] = useState('');
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const run = async (e) => {
    e.preventDefault();
    setBusy(true); setError(''); setResult(null);
    try { setResult(await api('/ai/match', { method: 'POST', body: { jobDescription: job, filters } })); }
    catch (err) { setError(err.message); } finally { setBusy(false); }
  };

  if (meta && !meta.ai) return <div className="narrow"><Alert kind="info">AI matching is not switched on for this site.</Alert></div>;
  const filterText = Object.entries(filters).map(([k, v]) => `${k}: ${v}`).join(' · ');

  return (
    <div className="narrow">
      <h1>✨ AI match</h1>
      <p className="muted">Describe the job. The AI reads every available stenographer's profile{filterText ? ' within your filters' : ''} and ranks the best fits, with reasons.</p>
      {filterText && <p className="small">Filters: {filterText} · <Link to={`/?${params.toString()}`}>change</Link></p>}
      <form onSubmit={run} className="card stack">
        <Field label="About the job">
          <textarea rows="5" maxLength="3000" required value={job} onChange={(e) => setJob(e.target.value)}
            placeholder="e.g. Advocate's office in Ludhiana needs an English stenographer for court judgments and drafting. 100+ wpm, Mon–Sat 10–6, ₹25,000–30,000 per month, join within 2 weeks." />
        </Field>
        <Alert>{error}</Alert>
        <button className="btn block" disabled={busy}>{busy ? 'Reading profiles… this can take up to a minute' : 'Find best matches'}</button>
      </form>

      {result && (
        <>
          <Alert kind="ok">{result.summary} {result.considered ? `(${result.considered} profiles checked)` : ''}</Alert>
          {result.matches.map((m, i) => (
            <Link key={m.id} to={`/stenos/${m.id}`} className="card match">
              <div className="rank">#{i + 1}</div>
              <Avatar name={m.steno.name} gender={m.steno.gender} />
              <div className="grow">
                <h3>{m.steno.name} {m.steno.verified && <span className="badge ok">✔ Verified</span>}</h3>
                <div className="muted small">{cap(m.steno.gender)} · {m.steno.district}, {m.steno.state} · {m.steno.shorthandWpm} wpm · {m.steno.experienceYears} yrs</div>
                <ul className="reasons">{m.reasons.map((r) => <li key={r}>{r}</li>)}</ul>
                {m.concerns.length > 0 && <ul className="concerns">{m.concerns.map((c) => <li key={c}>{c}</li>)}</ul>}
              </div>
              <div className={`score s${Math.floor(m.score / 25)}`}><b>{m.score}</b><small>fit</small></div>
            </Link>
          ))}
          <p className="muted small">AI rankings are suggestions. Check each profile before you hire.</p>
        </>
      )}
    </div>
  );
}

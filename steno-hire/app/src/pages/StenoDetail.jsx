import { useEffect, useState } from 'react';
import { useParams, Link } from 'react-router-dom';
import { api, cap, inr } from '../api.js';
import { useSession } from '../session.jsx';
import { Avatar, Stars, Field, Select, Alert } from '../components/ui.jsx';
import AiDraft from '../components/AiDraft.jsx';

export default function StenoDetail() {
  const { id } = useParams();
  const { user, meta } = useSession();
  const [s, setS] = useState(null);
  const [error, setError] = useState('');
  const [sent, setSent] = useState('');
  const [busy, setBusy] = useState(false);
  const [form, setForm] = useState({ jobTitle: '', jobType: 'full-time', location: '', offeredSalary: '', startDate: '', message: '' });

  const load = () => api(`/stenos/${id}`).then(setS).catch((e) => setError(e.message));
  useEffect(() => { load(); }, [id, user?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true); setError('');
    try {
      await api('/requests', { method: 'POST', body: { ...form, stenoId: Number(id) } });
      setSent('Hire request sent. You will see the reply under Requests, and the contact details once it is accepted.');
      load();
    } catch (err) { setError(err.message); } finally { setBusy(false); }
  };

  if (!s) return error ? <Alert>{error}</Alert> : <p className="muted">Loading…</p>;
  const set = (k) => (e) => setForm({ ...form, [k]: e.target?.value ?? e });

  return (
    <div className="detail">
      <button className="link back" onClick={() => (history.length > 1 ? history.back() : (location.href = "/"))}>← Back to results</button>
      <div className="card profile-head">
        <Avatar name={s.name} gender={s.gender} />
        <div className="grow">
          <h1>{s.name} {s.verified && <span className="badge ok">✔ Verified</span>}</h1>
          <div className="muted">{cap(s.gender)} · {[s.city, s.district, s.state].filter(Boolean).join(', ')}</div>
          <Stars {...s.rating} />
        </div>
        <div className="salary">{inr(s.expectedSalary)}<small>expected / month</small></div>
      </div>

      <div className="detail-grid">
        <div className="card">
          <div className="stats big">
            <div><b>{s.shorthandWpm}</b><small>Shorthand wpm</small></div>
            <div><b>{s.typingWpm}</b><small>Typing wpm</small></div>
            <div><b>{s.experienceYears}</b><small>Years experience</small></div>
          </div>
          <h3>Shorthand languages</h3>
          <div className="tags">{s.languages.map((l) => <span key={l} className="tag">{l}</span>)}</div>
          <h3>Qualifications</h3>
          {s.qualifications.length ? <ul className="ticks">{s.qualifications.map((q) => <li key={q}>{q}</li>)}</ul> : <p className="muted">Not listed</p>}
          <h3>Availability</h3>
          <p>{cap(s.availability)} {s.isAvailable ? '· open to offers' : '· not looking right now'}</p>
          {s.about && <><h3>About</h3><p className="pre">{s.about}</p></>}
          {s.contact && (
            <div className="contact">
              <h3>Contact</h3>
              <p>📞 <a href={`tel:${s.contact.phone}`}>{s.contact.phone || '—'}</a><br />✉️ <a href={`mailto:${s.contact.email}`}>{s.contact.email}</a></p>
            </div>
          )}
          {s.reviews.length > 0 && (
            <>
              <h3>Reviews</h3>
              {s.reviews.map((r, i) => (
                <div key={i} className="review"><b>{'★'.repeat(r.rating)}{'☆'.repeat(5 - r.rating)}</b> {r.comment}<div className="muted small">{r.organisation || r.employer_name}</div></div>
              ))}
            </>
          )}
        </div>

        <div className="card hire-box">
          <h2>Hire {s.name.split(' ')[0]}</h2>
          {!user && <p>Please <Link to="/login">log in</Link> or <Link to="/register">create an employer account</Link> to send a hire request.</p>}
          {user && user.role !== 'employer' && <p className="muted">Only employer accounts can send hire requests.</p>}
          {user?.role === 'employer' && (
            sent || s.myRequest?.status === 'pending' ? (
              <Alert kind="ok">{sent || 'Your hire request is pending. You will be notified under Requests.'}</Alert>
            ) : (
              <form onSubmit={submit} className="stack">
                {s.myRequest && <p className="muted small">Your last request: {s.myRequest.status}.</p>}
                {meta?.ai && (
                  <AiDraft endpoint="/ai/request-draft" label="✨ Draft with AI"
                    placeholder="Rough notes, any language: e.g. court steno chahiye, Mon-Sat 10-5, Ludhiana, 30k, join next week"
                    build={(notes) => ({ stenoId: Number(id), notes })}
                    onResult={(r) => setForm((f) => ({ ...f, jobTitle: r.jobTitle, jobType: r.jobType, message: r.message }))} />
                )}
                <Field label="Job title *"><input required value={form.jobTitle} onChange={set('jobTitle')} placeholder="e.g. Court Stenographer" /></Field>
                <Field label="Job type"><Select value={form.jobType} onChange={(v) => setForm({ ...form, jobType: v })} options={meta?.availability || []} /></Field>
                <Field label="Work location"><input value={form.location} onChange={set('location')} placeholder={s.district} /></Field>
                <Field label="Offered salary (₹ / month)"><input type="number" min="0" value={form.offeredSalary} onChange={set('offeredSalary')} /></Field>
                <Field label="Start date"><input type="date" value={form.startDate} onChange={set('startDate')} /></Field>
                <Field label="Message"><textarea rows="5" value={form.message} onChange={set('message')} placeholder="Working hours, dictation type, etc." /></Field>
                <Alert>{error}</Alert>
                <button className="btn block" disabled={busy || !s.isAvailable}>{busy ? 'Sending…' : 'Send hire request'}</button>
              </form>
            )
          )}
          <p className="muted small">Phone and email are shared only after the stenographer accepts your request.</p>
        </div>
      </div>
    </div>
  );
}

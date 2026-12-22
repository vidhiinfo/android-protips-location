import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, cap, inr } from '../api.js';
import { useSession } from '../session.jsx';
import { Alert } from '../components/ui.jsx';

const STATUS_TEXT = {
  pending: 'Waiting for reply', accepted: 'Accepted', declined: 'Declined', cancelled: 'Cancelled', hired: 'Hired',
};

function RequestCard({ r, role, onChange, onHired }) {
  const [reply, setReply] = useState('');
  const [rating, setRating] = useState(r.rating || 0);
  const [comment, setComment] = useState('');
  const [error, setError] = useState('');
  const other = role === 'steno' ? r.employer : r.steno;

  const act = async (status) => {
    setError('');
    try { onChange(await api(`/requests/${r.id}`, { method: 'PATCH', body: { status, reply } })); if (status === 'hired') onHired?.(); } catch (e) { setError(e.message); }
  };
  const review = async () => {
    setError('');
    try { await api(`/requests/${r.id}/review`, { method: 'POST', body: { rating, comment } }); onChange({ ...r, rating }); } catch (e) { setError(e.message); }
  };

  return (
    <div className="card request">
      <div className="row between">
        <div>
          <h3>{r.jobTitle} <span className="muted">· {cap(r.jobType)}</span></h3>
          <div className="muted">
            {role === 'steno'
              ? <>From <b>{other.organisation || other.name}</b>{other.organisation && ` (${other.name})`}</>
              : <>To <Link to={`/stenos/${other.id}`}><b>{other.name}</b></Link> · {cap(other.gender)} · {other.district}, {other.state}</>}
          </div>
        </div>
        <span className={`status ${r.status}`}>{STATUS_TEXT[r.status]}</span>
      </div>
      <div className="facts">
        <span>💰 {inr(r.offeredSalary)}/month</span>
        {r.location && <span>📍 {r.location}</span>}
        {r.startDate && <span>📅 Starts {r.startDate}</span>}
        <span className="muted">Sent {r.createdAt.slice(0, 10)}</span>
      </div>
      {r.message && <p className="pre quote">{r.message}</p>}
      {r.stenoReply && <p className="pre quote reply"><b>Reply:</b> {r.stenoReply}</p>}
      {(other.phone || other.email) && (
        <div className="contact">📞 <a href={`tel:${other.phone}`}>{other.phone || '—'}</a> · ✉️ <a href={`mailto:${other.email}`}>{other.email}</a></div>
      )}
      <Alert>{error}</Alert>

      {role === 'steno' && r.status === 'pending' && (
        <div className="actions">
          <input value={reply} onChange={(e) => setReply(e.target.value)} placeholder="Optional reply (e.g. available from Monday)" />
          <button className="btn" onClick={() => act('accepted')}>Accept</button>
          <button className="btn ghost" onClick={() => act('declined')}>Decline</button>
        </div>
      )}
      {role === 'employer' && r.status === 'pending' && (
        <div className="actions"><button className="btn ghost" onClick={() => act('cancelled')}>Withdraw request</button></div>
      )}
      {role === 'employer' && r.status === 'accepted' && (
        <div className="actions">
          <button className="btn" onClick={() => act('hired')}>Mark as hired</button>
          <button className="btn ghost" onClick={() => act('cancelled')}>Cancel</button>
        </div>
      )}
      {role === 'employer' && r.status === 'hired' && (
        <div className="actions review-box">
          <span>Rate:</span>
          {[1, 2, 3, 4, 5].map((n) => <button key={n} className={`star ${n <= rating ? 'on' : ''}`} onClick={() => setRating(n)} aria-label={`${n} stars`}>★</button>)}
          <input value={comment} onChange={(e) => setComment(e.target.value)} placeholder="Short review (optional)" />
          <button className="btn sm" disabled={!rating} onClick={review}>{r.rating ? 'Update review' : 'Submit review'}</button>
        </div>
      )}
    </div>
  );
}

export default function Requests() {
  const { user } = useSession();
  const [list, setList] = useState(null);
  const [tab, setTab] = useState('open');
  const [error, setError] = useState('');
  useEffect(() => { api('/requests').then(setList).catch((e) => setError(e.message)); }, []);

  const TABS = { open: ['pending', 'accepted'], hired: ['hired'], closed: ['declined', 'cancelled'] };
  const count = (t) => list?.filter((r) => TABS[t].includes(r.status)).length ?? 0;
  const shown = list?.filter((r) => TABS[tab].includes(r.status)) || [];
  const update = (u) => setList(list.map((r) => (r.id === u.id ? { ...r, ...u } : r)));

  return (
    <div className="narrow">
      <h1>{user.role === 'steno' ? 'Job offers' : 'My hire requests'}</h1>
      <div className="tabs">
        {[['open', 'Open'], ['hired', 'Hired'], ['closed', 'Closed']].map(([t, l]) => (
          <button key={t} className={tab === t ? 'on' : ''} onClick={() => setTab(t)}>{l} ({count(t)})</button>
        ))}
      </div>
      <Alert>{error}</Alert>
      {list && shown.length === 0 && (
        <div className="empty card">
          {user.role === 'employer' ? <>No requests here. <Link to="/">Find a stenographer</Link> to send one.</> : 'No job offers here yet. Keep your profile up to date to appear in more searches.'}
        </div>
      )}
      {shown.map((r) => <RequestCard key={r.id} r={r} role={user.role} onChange={update} onHired={() => setTab('hired')} />)}
    </div>
  );
}

import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, cap } from '../api.js';
import { Alert } from '../components/ui.jsx';

export default function Admin() {
  const [stats, setStats] = useState(null);
  const [list, setList] = useState([]);
  const [filter, setFilter] = useState('0');
  const [error, setError] = useState('');

  const load = () => {
    api('/admin/stats').then(setStats).catch((e) => setError(e.message));
    api('/admin/stenos', { query: { verified: filter } }).then(setList).catch((e) => setError(e.message));
  };
  useEffect(load, [filter]); // eslint-disable-line react-hooks/exhaustive-deps

  const verify = async (id, verified) => {
    try { await api(`/admin/stenos/${id}`, { method: 'PATCH', body: { verified } }); load(); } catch (e) { setError(e.message); }
  };

  return (
    <div>
      <h1>Admin dashboard</h1>
      <Alert>{error}</Alert>
      {stats && (
        <div className="kpis">
          <div className="card"><b>{stats.stenos}</b><small>Stenographers</small></div>
          <div className="card"><b>{stats.verifiedStenos}</b><small>Verified</small></div>
          <div className="card"><b>{stats.employers}</b><small>Employers</small></div>
          <div className="card"><b>{stats.requests}</b><small>Hire requests</small></div>
          <div className="card"><b>{stats.hired}</b><small>Hired</small></div>
          <div className="card"><b>{stats.byGender.map((g) => `${g.count} ${g.gender[0].toUpperCase()}`).join(' · ')}</b><small>By gender</small></div>
        </div>
      )}
      <div className="admin-grid">
        <div className="card">
          <div className="row between">
            <h2>Stenographers</h2>
            <div className="tabs small">
              {[['0', 'Awaiting verification'], ['1', 'Verified'], ['', 'All']].map(([v, l]) => (
                <button key={v} className={filter === v ? 'on' : ''} onClick={() => setFilter(v)}>{l}</button>
              ))}
            </div>
          </div>
          <div className="table-wrap">
            <table>
              <thead><tr><th>Name</th><th>Gender</th><th>Location</th><th>Speed</th><th>Qualifications</th><th>Contact</th><th></th></tr></thead>
              <tbody>
                {list.map((s) => (
                  <tr key={s.id}>
                    <td><Link to={`/stenos/${s.id}`}>{s.name}</Link></td>
                    <td>{cap(s.gender)}</td>
                    <td>{s.district}, {s.state}</td>
                    <td>{s.shorthandWpm} / {s.typingWpm}</td>
                    <td className="small">{s.qualifications.join(', ') || '—'}</td>
                    <td className="small">{s.contact.phone}<br />{s.contact.email}</td>
                    <td>{s.verified
                      ? <button className="btn ghost sm" onClick={() => verify(s.id, false)}>Unverify</button>
                      : <button className="btn sm" onClick={() => verify(s.id, true)}>Verify</button>}</td>
                  </tr>
                ))}
                {list.length === 0 && <tr><td colSpan="7" className="muted">Nothing here.</td></tr>}
              </tbody>
            </table>
          </div>
        </div>
        {stats && (
          <div className="card">
            <h2>By state</h2>
            <ul className="bars">
              {stats.byState.map((s) => (
                <li key={s.state}><span>{s.state}</span><i style={{ width: `${(s.count / stats.byState[0].count) * 100}%` }} /><b>{s.count}</b></li>
              ))}
            </ul>
          </div>
        )}
      </div>
    </div>
  );
}

import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Alert } from '../components/ui.jsx';
import StenoForm, { emptyProfile } from '../components/StenoForm.jsx';
import OtpVerify from '../components/OtpVerify.jsx';

export default function Profile() {
  const { refresh } = useSession();
  const [me, setMe] = useState(null);
  const [account, setAccount] = useState(null);
  const [profile, setProfile] = useState(emptyProfile);
  const [changingPhone, setChangingPhone] = useState(false);
  const [msg, setMsg] = useState({});
  const [busy, setBusy] = useState(false);

  const load = () => api('/me').then((r) => {
    setMe(r.user);
    setAccount({ name: r.user.name, email: r.user.email || '', organisation: r.user.organisation || '' });
    if (r.profile) setProfile({ ...emptyProfile, ...r.profile, expectedSalary: r.profile.expectedSalary ?? '' });
  });
  useEffect(() => { load(); }, []);

  const isSteno = me?.role === 'steno';
  const save = async (e) => {
    e.preventDefault();
    setBusy(true); setMsg({});
    try {
      await api('/me', { method: 'PUT', body: { ...account, profile: isSteno ? profile : undefined } });
      await refresh();
      setMsg({ ok: 'Profile saved.' });
    } catch (err) { setMsg({ error: err.message }); } finally { setBusy(false); window.scrollTo({ top: 0, behavior: 'smooth' }); }
  };

  const onNewPhone = async (r) => {
    await api('/me', { method: 'PUT', body: { phoneToken: r.phoneToken } }); // errors are shown inside OtpVerify
    setChangingPhone(false);
    await Promise.all([load(), refresh()]);
    setMsg({ ok: `Mobile number changed to ${r.phone}.` });
  };

  if (!me) return <p className="muted">Loading…</p>;
  return (
    <div className={`auth card ${isSteno ? 'wide' : ''}`}>
      <div className="row between">
        <h1>{isSteno ? 'My profile' : 'My account'}</h1>
        {isSteno && <Link className="link" to={`/stenos/${me.id}`}>View public profile →</Link>}
      </div>
      {isSteno && (profile.verified ? <Alert kind="ok">✔ Your qualifications are verified.</Alert>
        : <Alert kind="info">Your profile is waiting for verification. Keep your certificates ready; an admin may call you.</Alert>)}
      <Alert kind="ok">{msg.ok}</Alert><Alert>{msg.error}</Alert>

      <div className="phone-box">
        <div>
          <span className="muted small">Mobile number (used to log in)</span>
          <div><b>{me.phone || 'Not added'}</b> {me.phone && (me.phoneVerified ? <span className="badge ok">✔ Verified</span> : <span className="badge warn">Not verified</span>)}</div>
        </div>
        {!changingPhone && <button className="btn ghost sm" onClick={() => setChangingPhone(true)}>{me.phone ? 'Change number' : 'Add number'}</button>}
      </div>
      {changingPhone && (
        <div className="card inset">
          <OtpVerify purpose="verify" onVerified={onNewPhone} sendLabel="Send OTP to new number" />
          <button className="link" onClick={() => setChangingPhone(false)}>Cancel</button>
        </div>
      )}

      <form onSubmit={save} className="stack">
        <div className="grid2">
          <Field label="Full name"><input required value={account.name} onChange={(e) => setAccount({ ...account, name: e.target.value })} /></Field>
          <Field label="Email (optional)"><input type="email" value={account.email} onChange={(e) => setAccount({ ...account, email: e.target.value })} /></Field>
          {me.role === 'employer' && <div className="span2"><Field label="Organisation"><input value={account.organisation} onChange={(e) => setAccount({ ...account, organisation: e.target.value })} /></Field></div>}
        </div>
        {isSteno && <StenoForm value={profile} onChange={setProfile} />}
        <button className="btn block" disabled={busy}>{busy ? 'Saving…' : 'Save'}</button>
      </form>
    </div>
  );
}

import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Alert } from '../components/ui.jsx';
import StenoForm, { emptyProfile } from '../components/StenoForm.jsx';

export default function Profile() {
  const { refresh } = useSession();
  const [account, setAccount] = useState(null);
  const [profile, setProfile] = useState(emptyProfile);
  const [msg, setMsg] = useState({});
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api('/me').then((me) => {
      setAccount({ name: me.user.name, phone: me.user.phone || '', id: me.user.id });
      if (me.profile) setProfile({ ...emptyProfile, ...me.profile, expectedSalary: me.profile.expectedSalary ?? '' });
    });
  }, []);

  const save = async (e) => {
    e.preventDefault();
    setBusy(true); setMsg({});
    try {
      await api('/me', { method: 'PUT', body: { name: account.name, phone: account.phone, profile } });
      await refresh();
      setMsg({ ok: 'Profile saved.' });
    } catch (err) { setMsg({ error: err.message }); } finally { setBusy(false); window.scrollTo({ top: 0, behavior: 'smooth' }); }
  };

  if (!account) return <p className="muted">Loading…</p>;
  return (
    <div className="auth card wide">
      <div className="row between">
        <h1>My profile</h1>
        <Link className="link" to={`/stenos/${account.id}`}>View public profile →</Link>
      </div>
      {profile.verified ? <Alert kind="ok">✔ Your qualifications are verified.</Alert>
        : <Alert kind="info">Your profile is waiting for verification. Keep your certificates ready; an admin may call you.</Alert>}
      <Alert kind="ok">{msg.ok}</Alert><Alert>{msg.error}</Alert>
      <form onSubmit={save} className="stack">
        <div className="grid2">
          <Field label="Full name"><input required value={account.name} onChange={(e) => setAccount({ ...account, name: e.target.value })} /></Field>
          <Field label="Mobile number"><input type="tel" value={account.phone} onChange={(e) => setAccount({ ...account, phone: e.target.value })} /></Field>
        </div>
        <StenoForm value={profile} onChange={setProfile} />
        <button className="btn block" disabled={busy}>{busy ? 'Saving…' : 'Save profile'}</button>
      </form>
    </div>
  );
}

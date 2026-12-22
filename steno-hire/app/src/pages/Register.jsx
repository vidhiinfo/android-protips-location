import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Alert } from '../components/ui.jsx';
import StenoForm, { emptyProfile } from '../components/StenoForm.jsx';

export default function Register() {
  const { signIn } = useSession();
  const nav = useNavigate();
  const [role, setRole] = useState('employer');
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', organisation: '' });
  const [profile, setProfile] = useState(emptyProfile);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true); setError('');
    try {
      const res = await api('/auth/register', { method: 'POST', body: { ...form, role, profile: role === 'steno' ? profile : undefined } });
      await signIn(res);
      nav(role === 'steno' ? '/profile' : '/');
    } catch (err) { setError(err.message); window.scrollTo({ top: 0, behavior: 'smooth' }); } finally { setBusy(false); }
  };

  return (
    <div className={`auth card ${role === 'steno' ? 'wide' : ''}`}>
      <h1>Create your account</h1>
      <div className="role-pick">
        <button type="button" className={role === 'employer' ? 'on' : ''} onClick={() => setRole('employer')}><b>I want to hire</b><small>Courts, advocates, offices, departments</small></button>
        <button type="button" className={role === 'steno' ? 'on' : ''} onClick={() => setRole('steno')}><b>I am a stenographer</b><small>Get job offers near you</small></button>
      </div>
      <Alert>{error}</Alert>
      <form onSubmit={submit} className="stack">
        <div className="grid2">
          <Field label="Full name *"><input required value={form.name} onChange={set('name')} autoComplete="name" /></Field>
          <Field label="Mobile number"><input type="tel" value={form.phone} onChange={set('phone')} autoComplete="tel" placeholder="98xxxxxxxx" /></Field>
          <Field label="Email *"><input type="email" required value={form.email} onChange={set('email')} autoComplete="email" /></Field>
          <Field label="Password *" hint="At least 8 characters"><input type="password" required minLength="8" value={form.password} onChange={set('password')} autoComplete="new-password" /></Field>
          {role === 'employer' && <div className="span2"><Field label="Organisation"><input value={form.organisation} onChange={set('organisation')} placeholder="e.g. Sharma & Co. Advocates" /></Field></div>}
        </div>
        {role === 'steno' && <><h2>Your stenography profile</h2><StenoForm value={profile} onChange={setProfile} /></>}
        <button className="btn block" disabled={busy}>{busy ? 'Creating account…' : 'Create account'}</button>
      </form>
      <p className="muted">Already registered? <Link to="/login">Log in</Link></p>
    </div>
  );
}

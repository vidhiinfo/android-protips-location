import { useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Alert } from '../components/ui.jsx';
import StenoForm, { emptyProfile } from '../components/StenoForm.jsx';
import OtpVerify from '../components/OtpVerify.jsx';
import { homeFor } from './Login.jsx';

export default function Register() {
  const { signIn } = useSession();
  const nav = useNavigate();
  const loc = useLocation();
  const [verified, setVerified] = useState(loc.state?.phoneToken ? { phoneToken: loc.state.phoneToken, phone: loc.state.phone } : null);
  const [role, setRole] = useState('employer');
  const [form, setForm] = useState({ name: '', email: '', password: '', organisation: '' });
  const [profile, setProfile] = useState(emptyProfile);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

  const onOtp = async (r) => {
    if (r.token) { await signIn(r); nav(homeFor(r.user)); return; } // number already has an account
    setVerified({ phoneToken: r.phoneToken, phone: r.phone });
  };

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true); setError('');
    try {
      const res = await api('/auth/register', {
        method: 'POST',
        body: { ...form, role, phoneToken: verified.phoneToken, profile: role === 'steno' ? profile : undefined },
      });
      await signIn(res);
      nav(role === 'steno' ? '/profile' : '/');
    } catch (err) {
      setError(err.message);
      if (/verify your number again/.test(err.message)) setVerified(null);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } finally { setBusy(false); }
  };

  if (!verified) {
    return (
      <div className="auth card">
        <h1>Create your account</h1>
        <p className="muted">Step 1 of 2: verify your mobile number.</p>
        <OtpVerify onVerified={onOtp} />
      </div>
    );
  }

  return (
    <div className={`auth card ${role === 'steno' ? 'wide' : ''}`}>
      <h1>Create your account</h1>
      <p className="verified-phone">✔ Mobile verified: <b>{verified.phone}</b></p>
      <div className="role-pick">
        <button type="button" className={role === 'employer' ? 'on' : ''} onClick={() => setRole('employer')}><b>I want to hire</b><small>Courts, advocates, offices, departments</small></button>
        <button type="button" className={role === 'steno' ? 'on' : ''} onClick={() => setRole('steno')}><b>I am a stenographer</b><small>Get job offers near you</small></button>
      </div>
      <Alert>{error}</Alert>
      <form onSubmit={submit} className="stack">
        <div className="grid2">
          <Field label="Full name *"><input required value={form.name} onChange={set('name')} autoComplete="name" /></Field>
          {role === 'employer' ? <Field label="Organisation"><input value={form.organisation} onChange={set('organisation')} placeholder="e.g. Sharma & Co. Advocates" /></Field> : <span />}
          <Field label="Email (optional)"><input type="email" value={form.email} onChange={set('email')} autoComplete="email" /></Field>
          <Field label="Password (optional)" hint="Add one to also log in with your email. At least 8 characters.">
            <input type="password" minLength="8" value={form.password} onChange={set('password')} autoComplete="new-password" disabled={!form.email} placeholder={form.email ? '' : 'Add an email first'} />
          </Field>
        </div>
        {role === 'steno' && <><h2>Your stenography profile</h2><StenoForm value={profile} onChange={setProfile} /></>}
        <button className="btn block" disabled={busy}>{busy ? 'Creating account…' : 'Create account'}</button>
      </form>
    </div>
  );
}

import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Alert } from '../components/ui.jsx';
import OtpVerify from '../components/OtpVerify.jsx';

export const homeFor = (user) => (user.role === 'admin' ? '/admin' : user.role === 'steno' ? '/requests' : '/');

export default function Login() {
  const { signIn } = useSession();
  const nav = useNavigate();
  const [mode, setMode] = useState('otp');
  const [form, setForm] = useState({ email: '', password: '' });
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const onOtp = async (r) => {
    if (r.token) { await signIn(r); nav(homeFor(r.user)); }
    else nav('/register', { state: { phoneToken: r.phoneToken, phone: r.phone } }); // new number: finish sign-up
  };

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true); setError('');
    try {
      const res = await api('/auth/login', { method: 'POST', body: form });
      await signIn(res);
      nav(homeFor(res.user));
    } catch (err) { setError(err.message); } finally { setBusy(false); }
  };

  return (
    <div className="auth card">
      <h1>Log in or sign up</h1>
      <div className="tabs">
        <button className={mode === 'otp' ? 'on' : ''} onClick={() => setMode('otp')}>Mobile OTP</button>
        <button className={mode === 'email' ? 'on' : ''} onClick={() => setMode('email')}>Email &amp; password</button>
      </div>
      {mode === 'otp' ? (
        <OtpVerify onVerified={onOtp} sendLabel="Send OTP" />
      ) : (
        <form onSubmit={submit} className="stack">
          <Field label="Email"><input type="email" required autoComplete="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
          <Field label="Password"><input type="password" required autoComplete="current-password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} /></Field>
          <Alert>{error}</Alert>
          <button className="btn block" disabled={busy}>{busy ? 'Logging in…' : 'Log in'}</button>
          <p className="muted small">Password login works only if you added an email and password to your account.</p>
        </form>
      )}
      <p className="muted">New here? Enter your mobile number above, or <Link to="/register">create an account</Link>.</p>
    </div>
  );
}

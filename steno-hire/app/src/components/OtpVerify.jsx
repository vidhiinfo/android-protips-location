import { useEffect, useRef, useState } from 'react';
import { api } from '../api.js';
import { Field, Alert } from './ui.jsx';

/**
 * Two steps: enter mobile number -> enter the 6-digit SMS code.
 * purpose 'login': logs in if the number has an account (result has token), otherwise returns a phoneToken.
 * purpose 'verify': always returns a phoneToken (used to change number).
 */
export default function OtpVerify({ purpose = 'login', onVerified, sendLabel = 'Send OTP', initialPhone = '' }) {
  const [phone, setPhone] = useState(initialPhone);
  const [sent, setSent] = useState(null); // { phone, masked, devCode? }
  const [code, setCode] = useState('');
  const [wait, setWait] = useState(0);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const codeRef = useRef(null);

  useEffect(() => {
    if (wait <= 0) return undefined;
    const t = setTimeout(() => setWait((w) => w - 1), 1000);
    return () => clearTimeout(t);
  }, [wait]);

  const send = async (e) => {
    e?.preventDefault();
    setBusy(true); setError('');
    try {
      const r = await api('/auth/otp/send', { method: 'POST', body: { phone } });
      setSent(r); setCode(''); setWait(r.resendIn);
      setTimeout(() => codeRef.current?.focus(), 50);
    } catch (err) {
      setError(err.message);
      if (err.data?.retryAfter) { setWait(err.data.retryAfter); }
    } finally { setBusy(false); }
  };

  const verify = async (e) => {
    e?.preventDefault();
    setBusy(true); setError('');
    try {
      const r = await api('/auth/otp/verify', { method: 'POST', body: { phone: sent.phone, code, purpose } });
      await onVerified(r);
    } catch (err) {
      setError(err.message);
      if (/new code|new one/.test(err.message)) setCode('');
    } finally { setBusy(false); }
  };

  if (!sent) {
    return (
      <form onSubmit={send} className="stack">
        <Field label="Mobile number">
          <div className="phone-input">
            <span>+91</span>
            <input type="tel" inputMode="numeric" autoComplete="tel-national" required maxLength="14"
              value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="98765 43210" autoFocus />
          </div>
        </Field>
        <Alert>{error}</Alert>
        <button className="btn block" disabled={busy || wait > 0}>{busy ? 'Sending…' : wait > 0 ? `Try again in ${wait}s` : sendLabel}</button>
        <p className="muted small">We will send a 6-digit code by SMS. Standard SMS rates may apply.</p>
      </form>
    );
  }

  return (
    <form onSubmit={verify} className="stack">
      <p>Enter the 6-digit code sent to <b>{sent.masked}</b>.{' '}
        <button type="button" className="link" onClick={() => { setSent(null); setError(''); }}>Change number</button></p>
      {sent.devCode && <Alert kind="info">Development mode: no SMS was sent. Your code is <b>{sent.devCode}</b>.</Alert>}
      <Field label="OTP">
        <input ref={codeRef} className="otp-input" inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" maxLength="6" required
          value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} placeholder="••••••" aria-label="6-digit code" />
      </Field>
      <Alert>{error}</Alert>
      <button className="btn block" disabled={busy || code.length !== 6}>{busy ? 'Checking…' : 'Verify'}</button>
      <button type="button" className="link" disabled={wait > 0 || busy} onClick={send}>
        {wait > 0 ? `Resend code in ${wait}s` : 'Resend code'}
      </button>
    </form>
  );
}

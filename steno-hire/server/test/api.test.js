import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';

// Uses a separate database (default stenohire_test), which is emptied before the run.
process.env.DB_NAME = process.env.TEST_DB_NAME || 'stenohire_test';
process.env.SMS_PROVIDER = 'console';
delete process.env.NODE_ENV;
const { app } = await import('../src/app.js');
const { pool, migrate } = await import('../src/db.js');

let server, base;
before(async () => {
  await migrate();
  for (const t of ['otp_codes', 'reviews', 'hire_requests', 'steno_profiles', 'users']) await pool.query(`DELETE FROM ${t}`);
  await new Promise((r) => { server = app.listen(0, () => { base = `http://localhost:${server.address().port}/api`; r(); }); });
});
after(async () => { server?.close(); await pool.end(); });

const call = async (method, path, body, token) => {
  const res = await fetch(base + path, {
    method, headers: { 'content-type': 'application/json', ...(token ? { authorization: `Bearer ${token}` } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  return { status: res.status, body: await res.json() };
};
// Lets the next code be sent at once (skips the 60-second resend wait).
const normalize = (p) => (p.startsWith('+') ? p : `+91${p}`);
const skipCooldown = (phone) => pool.query('UPDATE otp_codes SET created_at = created_at - INTERVAL 2 MINUTE WHERE phone = ?', [phone]);
async function otp(phone, purpose) {
  await skipCooldown(normalize(phone));
  const sent = await call('POST', '/auth/otp/send', { phone });
  assert.equal(sent.status, 200, JSON.stringify(sent.body));
  const v = await call('POST', '/auth/otp/verify', { phone, code: sent.body.devCode, purpose });
  assert.equal(v.status, 200, JSON.stringify(v.body));
  return v.body;
}
async function signUp(phone, body) {
  const { phoneToken, newUser } = await otp(phone);
  assert.equal(newUser, true);
  const r = await call('POST', '/auth/register', { ...body, phoneToken });
  assert.equal(r.status, 201, JSON.stringify(r.body));
  return r.body;
}

const profile = (o = {}) => ({ gender: 'female', state: 'Punjab', district: 'Ludhiana', city: 'Ludhiana',
  languages: ['English'], qualifications: ['Graduate'], shorthandWpm: 120, typingWpm: 45, experienceYears: 5, ...o });

test('full hire flow with filters and contact privacy', async () => {
  const s1 = await signUp('9876543210', { role: 'steno', name: 'Asha', email: 'asha@x.in', password: 'password123', profile: profile() });
  assert.equal(s1.user.phone, '+919876543210');
  assert.equal(s1.user.phoneVerified, true);
  await signUp('9876500001', { role: 'steno', name: 'Ravi', profile: profile({ gender: 'male', district: 'Amritsar', languages: ['Hindi'], shorthandWpm: 80 }) });
  await signUp('9876500002', { role: 'steno', name: 'Sara', profile: profile({ state: 'Delhi', district: 'South Delhi' }) });
  const emp = await signUp('9811100000', { role: 'employer', name: 'Firm', email: 'firm@x.in', password: 'password123', organisation: 'Law Firm' });

  // Filters: gender, state, district, language, speed
  assert.equal((await call('GET', '/stenos?state=Punjab')).body.total, 2);
  assert.equal((await call('GET', '/stenos?state=Punjab&gender=female')).body.total, 1);
  assert.equal((await call('GET', '/stenos?state=Punjab&district=Amritsar')).body.results[0].name, 'Ravi');
  assert.equal((await call('GET', '/stenos?language=Hindi')).body.total, 1);
  assert.equal((await call('GET', '/stenos?minShorthand=100')).body.total, 2);
  assert.deepEqual((await call('GET', '/meta/areas?state=Punjab')).body.map((a) => a.district), ['Amritsar', 'Ludhiana']);

  const stenoId = s1.user.id;
  const pub = (await call('GET', `/stenos/${stenoId}`, null, emp.token)).body;
  assert.equal(pub.contact, undefined); // hidden before acceptance
  assert.equal(pub.phoneVerified, true);

  assert.equal((await call('POST', '/requests', { stenoId, jobTitle: 'x' }, s1.token)).status, 403);
  const req = await call('POST', '/requests', { stenoId, jobTitle: 'Court steno', jobType: 'full-time', offeredSalary: 30000 }, emp.token);
  assert.equal(req.status, 201);
  assert.equal((await call('POST', '/requests', { stenoId, jobTitle: 'again' }, emp.token)).status, 409);
  assert.equal((await call('PATCH', `/requests/${req.body.id}`, { status: 'accepted' }, emp.token)).status, 400);
  assert.equal((await call('POST', `/requests/${req.body.id}/review`, { rating: 5 }, emp.token)).status, 400);

  const acc = await call('PATCH', `/requests/${req.body.id}`, { status: 'accepted', reply: 'Happy to join' }, s1.token);
  assert.equal(acc.body.status, 'accepted');
  assert.equal(acc.body.employer.phone, '+919811100000');
  assert.equal((await call('GET', `/stenos/${stenoId}`, null, emp.token)).body.contact.phone, '+919876543210');

  assert.equal((await call('PATCH', `/requests/${req.body.id}`, { status: 'hired' }, emp.token)).body.status, 'hired');
  assert.deepEqual((await call('POST', `/requests/${req.body.id}/review`, { rating: 4, comment: 'Good' }, emp.token)).body, { avg: 4, count: 1 });
  assert.equal((await call('GET', '/stenos?state=Punjab')).body.total, 1); // hired full-time steno leaves search
});

test('OTP login for an existing account, in any number format', async () => {
  await skipCooldown('+919876543210');
  const sent = await call('POST', '/auth/otp/send', { phone: '098765-43210' });
  assert.equal(sent.body.phone, '+919876543210');
  assert.equal(sent.body.masked, '+91 ••••••3210');
  const v = await call('POST', '/auth/otp/verify', { phone: '+91 98765 43210', code: sent.body.devCode });
  assert.equal(v.body.user.name, 'Asha');
  assert.equal((await call('GET', '/me', null, v.body.token)).body.user.email, 'asha@x.in');
  // Email + password still works for accounts that set one
  assert.equal((await call('POST', '/auth/login', { email: 'asha@x.in', password: 'password123' })).status, 200);
  // OTP-only account has no password login
  assert.equal((await call('POST', '/auth/login', { email: '', password: '' })).status, 401);
});

test('OTP abuse limits', async () => {
  const phone = '+919700000001';
  for (const bad of ['12345', 'abc', '', '+1', '5123456789']) {
    assert.equal((await call('POST', '/auth/otp/send', { phone: bad })).status, 400, bad);
  }
  const first = await call('POST', '/auth/otp/send', { phone });
  const again = await call('POST', '/auth/otp/send', { phone });
  assert.equal(again.status, 429);
  assert.ok(again.body.retryAfter > 0 && again.body.retryAfter <= 60);

  // Five wrong guesses use the code up, even if the 6th is right.
  const wrong = first.body.devCode === '000000' ? '111111' : '000000';
  for (let i = 4; i >= 1; i--) {
    assert.match((await call('POST', '/auth/otp/verify', { phone, code: wrong })).body.error, new RegExp(`${i} tr`));
  }
  assert.match((await call('POST', '/auth/otp/verify', { phone, code: wrong })).body.error, /Too many wrong/);
  assert.equal((await call('POST', '/auth/otp/verify', { phone, code: first.body.devCode })).status, 400);

  // A new code replaces the old one; a used code cannot be reused.
  await skipCooldown(phone);
  const a = (await call('POST', '/auth/otp/send', { phone })).body.devCode;
  await skipCooldown(phone);
  const b = (await call('POST', '/auth/otp/send', { phone })).body.devCode;
  if (a !== b) assert.equal((await call('POST', '/auth/otp/verify', { phone, code: a })).status, 400);
  assert.equal((await call('POST', '/auth/otp/verify', { phone, code: b })).status, 200);
  assert.equal((await call('POST', '/auth/otp/verify', { phone, code: b })).status, 400);

  // Expired codes are refused.
  await skipCooldown(phone);
  const c = (await call('POST', '/auth/otp/send', { phone })).body.devCode;
  await pool.query('UPDATE otp_codes SET expires_at = NOW() - INTERVAL 1 SECOND WHERE phone = ?', [phone]);
  assert.match((await call('POST', '/auth/otp/verify', { phone, code: c })).body.error, /expired/);

  // At most 5 codes per number per hour (4 sent above).
  await skipCooldown(phone);
  assert.equal((await call('POST', '/auth/otp/send', { phone })).status, 200);
  await skipCooldown(phone);
  await pool.query('UPDATE otp_codes SET created_at = NOW() - INTERVAL 70 SECOND WHERE phone = ?', [phone]);
  assert.match((await call('POST', '/auth/otp/send', { phone })).body.error, /hour/);
});

test('sign-up and number changes need a verified mobile', async () => {
  const base = { role: 'employer', name: 'X' };
  assert.equal((await call('POST', '/auth/register', base)).status, 400);
  assert.equal((await call('POST', '/auth/register', { ...base, phoneToken: 'forged' })).status, 400);
  const asha = (await call('POST', '/auth/login', { email: 'asha@x.in', password: 'password123' })).body;
  assert.equal((await call('POST', '/auth/register', { ...base, phoneToken: asha.token })).status, 400); // session token is not a phone proof

  const { phoneToken } = await otp('9700000002');
  assert.equal((await call('GET', '/me', null, phoneToken)).status, 401); // phone proof is not a session
  assert.equal((await call('POST', '/auth/register', { ...base, phoneToken, password: 'password123' })).status, 400); // password needs email
  assert.equal((await call('POST', '/auth/register', { ...base, phoneToken, email: 'FIRM@x.in' })).status, 409);
  assert.equal((await call('POST', '/auth/register', { ...base, role: 'admin', phoneToken })).status, 400);
  assert.equal((await call('POST', '/auth/register', { role: 'steno', name: 'X', phoneToken, profile: profile({ state: 'Atlantis' }) })).status, 400);
  const ok = await call('POST', '/auth/register', { ...base, phoneToken });
  assert.equal(ok.status, 201);
  assert.equal(ok.body.user.email, null);

  // Existing number: purpose 'verify' gives a proof instead of logging in; it cannot be taken by another account.
  const proof = await otp('9876543210', 'verify');
  assert.equal(proof.token, undefined);
  assert.equal(proof.newUser, false);
  assert.equal((await call('PUT', '/me', { phoneToken: proof.phoneToken }, ok.body.token)).status, 409);

  // Changing number: plain phone field is ignored, a fresh proof is applied.
  await call('PUT', '/me', { phone: '9999999999' }, ok.body.token);
  assert.equal((await call('GET', '/me', null, ok.body.token)).body.user.phone, '+919700000002');
  const fresh = await otp('9700000003', 'verify');
  const upd = await call('PUT', '/me', { phoneToken: fresh.phoneToken }, ok.body.token);
  assert.equal(upd.body.user.phone, '+919700000003');
  assert.equal((await call('GET', '/admin/stats', null, ok.body.token)).status, 403);
  assert.equal((await call('GET', '/admin/stats')).status, 401);
});

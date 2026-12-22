import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';

// Uses a separate database (default stenohire_test), which is emptied before the run.
process.env.DB_NAME = process.env.TEST_DB_NAME || 'stenohire_test';
const { app } = await import('../src/app.js');
const { pool, migrate } = await import('../src/db.js');

let server, base;
before(async () => {
  await migrate();
  for (const t of ['reviews', 'hire_requests', 'steno_profiles', 'users']) await pool.query(`DELETE FROM ${t}`);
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

const profile = (o = {}) => ({ gender: 'female', state: 'Punjab', district: 'Ludhiana', city: 'Ludhiana',
  languages: ['English'], qualifications: ['Graduate'], shorthandWpm: 120, typingWpm: 45, experienceYears: 5, ...o });

test('full hire flow with filters and contact privacy', async () => {
  const s1 = await call('POST', '/auth/register', { role: 'steno', name: 'Asha', email: 'asha@x.in', password: 'password123', phone: '9876543210', profile: profile() });
  assert.equal(s1.status, 201);
  await call('POST', '/auth/register', { role: 'steno', name: 'Ravi', email: 'ravi@x.in', password: 'password123', profile: profile({ gender: 'male', district: 'Amritsar', languages: ['Hindi'], shorthandWpm: 80 }) });
  await call('POST', '/auth/register', { role: 'steno', name: 'Sara', email: 'sara@x.in', password: 'password123', profile: profile({ state: 'Delhi', district: 'South Delhi' }) });
  const emp = await call('POST', '/auth/register', { role: 'employer', name: 'Firm', email: 'firm@x.in', password: 'password123', organisation: 'Law Firm' });

  // Filters: gender, state, district, language, speed
  assert.equal((await call('GET', '/stenos?state=Punjab')).body.total, 2);
  assert.equal((await call('GET', '/stenos?state=Punjab&gender=female')).body.total, 1);
  assert.equal((await call('GET', '/stenos?state=Punjab&district=Amritsar')).body.results[0].name, 'Ravi');
  assert.equal((await call('GET', '/stenos?language=Hindi')).body.total, 1);
  assert.equal((await call('GET', '/stenos?minShorthand=100')).body.total, 2);
  assert.deepEqual((await call('GET', '/meta/areas?state=Punjab')).body.map((a) => a.district), ['Amritsar', 'Ludhiana']);

  const stenoId = s1.body.user.id;
  // Contact hidden before acceptance
  assert.equal((await call('GET', `/stenos/${stenoId}`, null, emp.body.token)).body.contact, undefined);

  // Steno cannot send requests; employer can
  assert.equal((await call('POST', '/requests', { stenoId, jobTitle: 'x' }, s1.body.token)).status, 403);
  const req = await call('POST', '/requests', { stenoId, jobTitle: 'Court steno', jobType: 'full-time', offeredSalary: 30000 }, emp.body.token);
  assert.equal(req.status, 201);
  assert.equal((await call('POST', '/requests', { stenoId, jobTitle: 'again' }, emp.body.token)).status, 409);

  // Employer cannot accept on steno's behalf; review not allowed yet
  assert.equal((await call('PATCH', `/requests/${req.body.id}`, { status: 'accepted' }, emp.body.token)).status, 400);
  assert.equal((await call('POST', `/requests/${req.body.id}/review`, { rating: 5 }, emp.body.token)).status, 400);

  const acc = await call('PATCH', `/requests/${req.body.id}`, { status: 'accepted', reply: 'Happy to join' }, s1.body.token);
  assert.equal(acc.body.status, 'accepted');
  assert.equal(acc.body.employer.organisation, 'Law Firm');
  assert.equal((await call('GET', `/stenos/${stenoId}`, null, emp.body.token)).body.contact.phone, '9876543210');

  assert.equal((await call('PATCH', `/requests/${req.body.id}`, { status: 'hired' }, emp.body.token)).body.status, 'hired');
  assert.deepEqual((await call('POST', `/requests/${req.body.id}/review`, { rating: 4, comment: 'Good' }, emp.body.token)).body, { avg: 4, count: 1 });
  // Full-time steno marked hired drops out of search
  assert.equal((await call('GET', '/stenos?state=Punjab')).body.total, 1);
});

test('validation and auth errors', async () => {
  assert.equal((await call('POST', '/auth/register', { role: 'steno', name: 'X', email: 'x@x.in', password: 'password123', profile: profile({ state: 'Atlantis' }) })).status, 400);
  assert.equal((await call('POST', '/auth/register', { role: 'admin', name: 'X', email: 'y@x.in', password: 'password123' })).status, 400);
  assert.equal((await call('POST', '/auth/register', { role: 'employer', name: 'X', email: 'z@x.in', password: 'short' })).status, 400);
  assert.equal((await call('POST', '/auth/login', { email: 'asha@x.in', password: 'nope' })).status, 401);
  assert.equal((await call('POST', '/auth/register', { role: 'employer', name: 'Dup', email: 'FIRM@x.in', password: 'password123' })).status, 409);
  assert.equal((await call('GET', '/admin/stats')).status, 401);
  const login = await call('POST', '/auth/login', { email: 'ASHA@x.in', password: 'password123' });
  assert.equal(login.status, 200);
  assert.equal((await call('GET', '/admin/stats', null, login.body.token)).status, 403);
});

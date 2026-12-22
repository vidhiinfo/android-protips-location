import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';

process.env.DB_NAME = process.env.TEST_DB_NAME || 'stenohire_test';
process.env.SMS_PROVIDER = 'console';
process.env.ANTHROPIC_API_KEY = 'test-key'; // switches AI on; the client itself is replaced below
process.env.AI_LIMIT_PER_HOUR = '6';
delete process.env.NODE_ENV;
const { app } = await import('../src/app.js');
const { pool, migrate } = await import('../src/db.js');
const ai = await import('../src/ai.js');
const Anthropic = (await import('@anthropic-ai/sdk')).default;

// Fake Claude: records each request and answers with the next queued reply.
const calls = [];
const replies = [];
ai.setAiClient({ beta: { messages: { parse: async (params) => {
  calls.push(params);
  const r = replies.shift();
  if (r instanceof Error) throw r;
  return r;
} } } });
const reply = (parsed_output, stop_reason = 'end_turn') => replies.push({ stop_reason, parsed_output });

let server, base;
before(async () => {
  await migrate();
  for (const t of ['ai_usage', 'otp_codes', 'reviews', 'hire_requests', 'steno_profiles', 'users']) await pool.query(`DELETE FROM ${t}`);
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
async function signUp(phone, body) {
  const sent = await call('POST', '/auth/otp/send', { phone });
  const v = await call('POST', '/auth/otp/verify', { phone, code: sent.body.devCode });
  const r = await call('POST', '/auth/register', { ...body, phoneToken: v.body.phoneToken });
  assert.equal(r.status, 201, JSON.stringify(r.body));
  return r.body;
}
const profile = (o = {}) => ({ gender: 'female', state: 'Punjab', district: 'Ludhiana', city: 'Ludhiana',
  languages: ['English', 'Hindi'], qualifications: ['Graduate'], shorthandWpm: 120, typingWpm: 45, experienceYears: 6,
  expectedSalary: 28000, about: 'Worked at the district court.', ...o });

let emp, s1, s2;
test('setup', async () => {
  s1 = await signUp('9800000001', { role: 'steno', name: 'Priya Sharma', email: 'priya@x.in', profile: profile() });
  s2 = await signUp('9800000002', { role: 'steno', name: 'Gurpreet Singh', profile: profile({ gender: 'male', district: 'Amritsar', languages: ['Punjabi'], shorthandWpm: 90 }) });
  emp = await signUp('9800000003', { role: 'employer', name: 'Anil', organisation: 'Mehta Advocates' });
  assert.equal((await call('GET', '/meta')).body.ai, true);
});

test('smart search turns a request into filters, keeping only real areas', async () => {
  reply({ gender: 'female', state: 'Punjab', district: 'ludhiana', language: 'Hindi', qualification: null, availability: null,
    minShorthand: 100, minExperience: null, maxSalary: 30000, verifiedOnly: false, keywords: 'court', summary: 'Female stenos in Ludhiana' });
  const r = await call('POST', '/ai/search', { query: 'ludhiana mein female steno chahiye, hindi, 100 wpm, 30k tak, court ka kaam' }, emp.token);
  assert.equal(r.status, 200, JSON.stringify(r.body));
  assert.deepEqual(r.body.filters, { gender: 'female', state: 'Punjab', district: 'Ludhiana', language: 'Hindi', qualification: null,
    availability: null, minShorthand: 100, minExperience: null, maxSalary: 30000, verified: null, q: 'court' });

  const req = calls.at(-1);
  assert.equal(req.model, 'claude-opus-5-6');
  assert.equal(req.fallbacks, 'default');
  assert.deepEqual(req.betas, ['server-side-fallback-2026-07-01']);
  assert.equal(req.output_config.effort, 'low');
  assert.equal(req.output_config.format.type, 'json_schema');
  assert.match(req.messages[0].content, /Punjab: Amritsar, Ludhiana/); // known areas are given to the model
  assert.match(req.messages[0].content, /<user_text>\nludhiana mein/);

  // An area that has no stenographers becomes a keyword instead of an exact filter
  reply({ gender: 'any', state: 'Punjab', district: 'Khanna', language: null, qualification: null, availability: null,
    minShorthand: null, minExperience: null, maxSalary: null, verifiedOnly: true, keywords: null, summary: 'x' });
  const r2 = await call('POST', '/ai/search', { query: 'verified steno in Khanna' }, emp.token);
  assert.equal(r2.body.filters.district, null);
  assert.equal(r2.body.filters.q, 'Khanna');
  assert.equal(r2.body.filters.verified, '1');
  assert.equal(r2.body.filters.gender, null);
});

test('matching ranks only real candidates and never sends contact details', async () => {
  reply({ summary: 'Two fit.', matches: [
    { id: s2.user.id, score: 60, reasons: ['Punjabi shorthand'], concerns: ['90 wpm'] },
    { id: s1.user.id, score: 140, reasons: ['120 wpm English', 'court work', 'verified', 'extra'], concerns: [] },
    { id: 999999, score: 99, reasons: ['made up'], concerns: [] },
  ] });
  const r = await call('POST', '/ai/match', { jobDescription: 'English court stenographer, 100 wpm, Ludhiana', filters: { state: 'Punjab' } }, emp.token);
  assert.equal(r.status, 200, JSON.stringify(r.body));
  assert.deepEqual(r.body.matches.map((m) => m.id), [s1.user.id, s2.user.id]); // sorted, unknown id dropped
  assert.equal(r.body.matches[0].score, 100); // clamped
  assert.equal(r.body.matches[0].reasons.length, 3);
  assert.equal(r.body.matches[0].steno.name, 'Priya Sharma');
  assert.equal(r.body.matches[0].steno.contact, undefined);
  assert.equal(r.body.considered, 2);
  const sentText = JSON.stringify(calls.at(-1).messages);
  assert.ok(!sentText.includes('priya@x.in') && !sentText.includes('9800000001') && !sentText.includes('Priya'), 'no names or contact details sent');
  assert.equal(calls.at(-1).output_config.effort, 'medium');

  // Empty pool: no AI call at all
  const before = calls.length;
  const none = await call('POST', '/ai/match', { jobDescription: 'x', filters: { state: 'Goa' } }, emp.token);
  assert.equal(none.body.matches.length, 0);
  assert.equal(calls.length, before);

  assert.equal((await call('POST', '/ai/match', { jobDescription: 'x' }, s1.token)).status, 403); // employers only
});

test('profile and request writers', async () => {
  reply({ about: '  I am a stenographer with 6 years of experience.  ' });
  const a = await call('POST', '/ai/about', { notes: 'district court me kaam kiya', profile: profile({ about: '' }) }, s1.token);
  assert.equal(a.body.about, 'I am a stenographer with 6 years of experience.');
  assert.match(calls.at(-1).messages[0].content, /"shorthandWpm":120/);
  assert.equal((await call('POST', '/ai/about', {}, emp.token)).status, 403);

  reply({ jobTitle: 'Court Stenographer', jobType: 'full-time', message: 'Dear Priya, ...' });
  const d = await call('POST', '/ai/request-draft', { stenoId: s1.user.id, notes: 'need court steno mon-sat 10-5, 30k' }, emp.token);
  assert.deepEqual(d.body, { jobTitle: 'Court Stenographer', jobType: 'full-time', message: 'Dear Priya, ...' });
  assert.equal((await call('POST', '/ai/request-draft', { stenoId: 999999, notes: 'x' }, emp.token)).status, 404);
});

test('errors, refusals, limits and login', async () => {
  assert.equal((await call('POST', '/ai/search', { query: 'x' })).status, 401);
  assert.equal((await call('POST', '/ai/search', { query: '' }, emp.token)).status, 400);

  replies.push({ stop_reason: 'refusal', parsed_output: null });
  assert.equal((await call('POST', '/ai/search', { query: 'x' }, s2.token)).status, 422);
  replies.push({ stop_reason: 'schema_enforcement_failed', parsed_output: null });
  assert.equal((await call('POST', '/ai/search', { query: 'x' }, s2.token)).status, 502);
  replies.push(new Anthropic.RateLimitError(429, { error: { message: 'slow down' } }, 'slow down', new Headers()));
  const busy = await call('POST', '/ai/search', { query: 'x' }, s2.token);
  assert.equal(busy.status, 503);
  assert.match(busy.body.error, /busy/);

  // The limit here is 6 AI calls per hour; use up the employer's remaining calls, then expect a refusal.
  const { n } = (await pool.query('SELECT COUNT(*) AS n FROM ai_usage WHERE user_id = ?', [emp.user.id]))[0][0];
  for (let i = n; i < 6; i++) {
    reply({ jobTitle: 'T', jobType: 'full-time', message: 'M' });
    assert.equal((await call('POST', '/ai/request-draft', { stenoId: s1.user.id, notes: 'x' }, emp.token)).status, 200);
  }
  const limited = await call('POST', '/ai/search', { query: 'x' }, emp.token);
  assert.equal(limited.status, 429);
  assert.match(limited.body.error, /6 times this hour/);
});

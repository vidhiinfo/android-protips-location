import express from 'express';
import cors from 'cors';
import bcrypt from 'bcryptjs';
import jwt from 'jsonwebtoken';
import { one, all, run, tx } from './db.js';
import { STATES, GENDERS, AVAILABILITY, LANGUAGES, QUALIFICATIONS } from './constants.js';
import { sendOtp, verifyOtp, normalizePhone, maskPhone, OtpError } from './otp.js';
import * as ai from './ai.js';

const JWT_SECRET = process.env.JWT_SECRET || 'dev-only-change-me';
if (!process.env.JWT_SECRET && process.env.NODE_ENV === 'production') {
  throw new Error('JWT_SECRET must be set in production');
}

export const app = express();
// Behind nginx / a load balancer set TRUST_PROXY (e.g. 1) so rate limits see the real client IP.
if (process.env.TRUST_PROXY) app.set('trust proxy', /^\d+$/.test(process.env.TRUST_PROXY) ? Number(process.env.TRUST_PROXY) : process.env.TRUST_PROXY);
app.use(cors({ origin: process.env.CORS_ORIGIN?.split(',') ?? true }));
app.use(express.json({ limit: '200kb' }));

// ---------- helpers ----------
class HttpError extends Error {
  constructor(status, message) { super(message); this.status = status; }
}
const bad = (msg) => new HttpError(400, msg);
const int = (v, def = null) => (v === undefined || v === null || v === '' ? def : Number.parseInt(v, 10));
const str = (v) => (typeof v === 'string' ? v.trim() : v == null ? null : String(v).trim());
const arr = (v) => (Array.isArray(v) ? v.map(String).map((s) => s.trim()).filter(Boolean) : []);
// mysql2 returns JSON columns already parsed; accept strings too.
const json = (v) => (typeof v === 'string' ? JSON.parse(v) : v ?? []);

const sign = (user) => jwt.sign({ sub: user.id, role: user.role }, JWT_SECRET, { expiresIn: '30d' });
const USER_COLS = 'id, role, name, email, phone, phone_verified AS phoneVerified, organisation';
const getUser = async (id, conn) => {
  const u = await one(`SELECT ${USER_COLS} FROM users WHERE id = ?`, [id], conn);
  return u && { ...u, phoneVerified: !!u.phoneVerified };
};

// Proof that the holder received an OTP on `phone`; used to sign up or change number.
const signPhoneToken = (phone) => jwt.sign({ typ: 'phone', phone }, JWT_SECRET, { expiresIn: '30m' });
function readPhoneToken(token) {
  try {
    const p = jwt.verify(String(token || ''), JWT_SECRET);
    if (p.typ === 'phone' && p.phone) return p.phone;
  } catch { /* fall through */ }
  throw bad('Mobile verification expired. Please verify your number again.');
}

function auth(required = true) {
  return async (req, _res, next) => {
    const h = req.headers.authorization || '';
    const token = h.startsWith('Bearer ') ? h.slice(7) : null;
    if (!token) return required ? next(new HttpError(401, 'Login required')) : next();
    let sub;
    try {
      const p = jwt.verify(token, JWT_SECRET);
      if (p.typ) throw new Error('not a session token');
      sub = p.sub;
    } catch { return next(new HttpError(401, 'Session expired, please log in again')); }
    try {
      const user = await getUser(sub);
      if (!user) return next(new HttpError(401, 'Session expired, please log in again'));
      req.user = user;
      next();
    } catch (e) { next(e); }
  };
}
const role = (...roles) => (req, _res, next) =>
  roles.includes(req.user?.role) ? next() : next(new HttpError(403, 'Not allowed for your account type'));

function shapeSteno(row, { withContact = false } = {}) {
  const out = {
    id: row.user_id,
    name: row.name,
    gender: row.gender,
    state: row.state,
    district: row.district,
    city: row.city,
    languages: json(row.languages),
    qualifications: json(row.qualifications),
    shorthandWpm: row.shorthand_wpm,
    typingWpm: row.typing_wpm,
    experienceYears: row.experience_years,
    availability: row.availability,
    expectedSalary: row.expected_salary,
    about: row.about,
    isAvailable: !!row.is_available,
    verified: !!row.verified,
    phoneVerified: !!row.phone_verified,
    rating: { avg: row.rating_avg ?? null, count: Number(row.rating_count ?? 0) },
  };
  if (withContact) out.contact = { email: row.email, phone: row.phone };
  return out;
}

function validateProfile(p) {
  const profile = {
    gender: str(p.gender),
    state: str(p.state),
    district: str(p.district),
    city: str(p.city),
    languages: arr(p.languages),
    qualifications: arr(p.qualifications),
    shorthandWpm: int(p.shorthandWpm, 0),
    typingWpm: int(p.typingWpm, 0),
    experienceYears: int(p.experienceYears, 0),
    availability: str(p.availability) || 'full-time',
    expectedSalary: int(p.expectedSalary),
    about: str(p.about),
    isAvailable: p.isAvailable === undefined ? true : !!p.isAvailable,
  };
  if (!GENDERS.includes(profile.gender)) throw bad('Please choose a gender');
  if (!STATES.includes(profile.state)) throw bad('Please choose a valid state');
  if (!profile.district) throw bad('District / area is required');
  if (profile.district.length > 100 || (profile.city && profile.city.length > 100)) throw bad('District / city name is too long');
  if (!AVAILABILITY.includes(profile.availability)) throw bad('Invalid availability');
  if (!profile.languages.length) throw bad('Add at least one shorthand language');
  for (const n of ['shorthandWpm', 'typingWpm', 'experienceYears']) {
    if (!Number.isFinite(profile[n]) || profile[n] < 0 || profile[n] > (n === 'experienceYears' ? 60 : 400)) throw bad(`Invalid ${n}`);
  }
  if (profile.expectedSalary != null && !(profile.expectedSalary >= 0)) throw bad('Invalid expected salary');
  if (profile.about && profile.about.length > 2000) throw bad('About is too long (max 2000 characters)');
  return profile;
}

function upsertProfile(userId, p, conn) {
  return run(`
    INSERT INTO steno_profiles (user_id, gender, state, district, city, languages, qualifications,
      shorthand_wpm, typing_wpm, experience_years, availability, expected_salary, about, is_available)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE
      gender=VALUES(gender), state=VALUES(state), district=VALUES(district), city=VALUES(city),
      languages=VALUES(languages), qualifications=VALUES(qualifications),
      shorthand_wpm=VALUES(shorthand_wpm), typing_wpm=VALUES(typing_wpm),
      experience_years=VALUES(experience_years), availability=VALUES(availability),
      expected_salary=VALUES(expected_salary), about=VALUES(about), is_available=VALUES(is_available)
  `, [userId, p.gender, p.state, p.district, p.city, JSON.stringify(p.languages), JSON.stringify(p.qualifications),
    p.shorthandWpm, p.typingWpm, p.experienceYears, p.availability, p.expectedSalary, p.about, p.isAvailable ? 1 : 0], conn);
}

const STENO_SELECT = `
  SELECT sp.*, u.name, u.email, u.phone, u.phone_verified, rv.rating_avg, rv.rating_count
  FROM steno_profiles sp
  JOIN users u ON u.id = sp.user_id
  LEFT JOIN (SELECT steno_id, ROUND(AVG(rating),1) AS rating_avg, COUNT(*) AS rating_count FROM reviews GROUP BY steno_id) rv
    ON rv.steno_id = sp.user_id`;

// ---------- meta ----------
app.get('/api/health', async (_req, res) => {
  await one('SELECT 1');
  res.json({ ok: true });
});

app.get('/api/meta', (_req, res) => {
  res.json({ states: STATES, genders: GENDERS, languages: LANGUAGES, availability: AVAILABILITY, qualifications: QUALIFICATIONS, ai: ai.aiReady() });
});

app.get('/api/meta/areas', async (req, res) => {
  const state = str(req.query.state);
  const rows = state
    ? await all('SELECT district, COUNT(*) AS count FROM steno_profiles WHERE state = ? GROUP BY district ORDER BY district', [state])
    : [];
  res.json(rows);
});

// ---------- auth ----------
const otpFail = (e) => {
  if (e instanceof OtpError) {
    const err = new HttpError(e.status, e.message);
    if (e.retryAfter) err.retryAfter = e.retryAfter;
    throw err;
  }
  throw e;
};
function phoneFrom(body) {
  const phone = normalizePhone(body?.phone);
  if (!phone) throw bad('Enter a valid 10-digit mobile number');
  return phone;
}

// Step 1: send a 6-digit code by SMS. Same answer whether or not the number has an account.
app.post('/api/auth/otp/send', async (req, res) => {
  const phone = phoneFrom(req.body);
  const out = await sendOtp(phone, req.ip).catch(otpFail);
  res.json({ ok: true, phone, masked: maskPhone(phone), ...out });
});

// Step 2: check the code. purpose 'login' (default) logs in if the number has an account;
// otherwise, or with purpose 'verify', returns a phoneToken to finish sign-up or change number.
app.post('/api/auth/otp/verify', async (req, res) => {
  const phone = phoneFrom(req.body);
  await verifyOtp(phone, req.body?.code).catch(otpFail);
  const existing = await one('SELECT id FROM users WHERE phone = ?', [phone]);
  if (existing && req.body?.purpose !== 'verify') {
    await run('UPDATE users SET phone_verified = 1 WHERE id = ?', [existing.id]);
    const user = await getUser(existing.id);
    return res.json({ token: sign(user), user });
  }
  res.json({ newUser: !existing, phone, phoneToken: signPhoneToken(phone) });
});

function dupError(e) {
  if (e.code === 'ER_DUP_ENTRY') {
    throw new HttpError(409, /phone/.test(e.message)
      ? 'This mobile number already has an account. Log in with OTP instead.'
      : 'An account with this email already exists');
  }
  throw e;
}

app.post('/api/auth/register', async (req, res) => {
  const b = req.body || {};
  const roleName = str(b.role);
  const name = str(b.name);
  const email = str(b.email)?.toLowerCase() || null;
  const password = typeof b.password === 'string' && b.password ? b.password : null;
  if (!['employer', 'steno'].includes(roleName)) throw bad('Choose whether you are hiring or a stenographer');
  if (!name || name.length > 120) throw bad('Name is required');
  const phone = readPhoneToken(b.phoneToken); // every account has an OTP-verified mobile number
  if (email && (email.length > 190 || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email))) throw bad('Enter a valid email or leave it empty');
  if (password && !email) throw bad('Add an email to log in with a password, or leave the password empty');
  if (password && password.length < 8) throw bad('Password must be at least 8 characters');

  const profile = roleName === 'steno' ? validateProfile(b.profile || {}) : null;
  const passwordHash = password ? await bcrypt.hash(password, 10) : null;
  const id = await tx(async (conn) => {
    const { insertId } = await run(
      'INSERT INTO users (role, name, email, phone, phone_verified, password_hash, organisation) VALUES (?,?,?,?,1,?,?)',
      [roleName, name, email, phone, passwordHash, str(b.organisation)], conn);
    if (profile) await upsertProfile(insertId, profile, conn);
    return insertId;
  }).catch(dupError);
  const user = await getUser(id);
  res.status(201).json({ token: sign(user), user });
});

app.post('/api/auth/login', async (req, res) => {
  const email = str(req.body?.email)?.toLowerCase();
  const row = email && await one('SELECT id, password_hash FROM users WHERE email = ?', [email]);
  const password = String(req.body?.password || '');
  if (!row?.password_hash || !(await bcrypt.compare(password, row.password_hash))) {
    throw new HttpError(401, 'Wrong email or password');
  }
  const user = await getUser(row.id);
  res.json({ token: sign(user), user });
});

app.get('/api/me', auth(), async (req, res) => {
  const out = { user: req.user };
  if (req.user.role === 'steno') {
    const row = await one(`${STENO_SELECT} WHERE sp.user_id = ?`, [req.user.id]);
    out.profile = row ? shapeSteno(row, { withContact: true }) : null;
  }
  res.json(out);
});

app.put('/api/me', auth(), async (req, res) => {
  const b = req.body || {};
  const name = str(b.name) || req.user.name;
  const organisation = b.organisation === undefined ? req.user.organisation : str(b.organisation);
  const email = b.email === undefined ? req.user.email : (str(b.email)?.toLowerCase() || null);
  if (email && (email.length > 190 || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email))) throw bad('Enter a valid email or leave it empty');
  // A new mobile number is accepted only with proof of an OTP sent to it.
  const phone = b.phoneToken ? readPhoneToken(b.phoneToken) : req.user.phone;
  const phoneVerified = b.phoneToken ? 1 : req.user.phoneVerified ? 1 : 0;
  const profile = req.user.role === 'steno' && b.profile ? validateProfile(b.profile) : null;
  await tx(async (conn) => {
    await run('UPDATE users SET name = ?, email = ?, phone = ?, phone_verified = ?, organisation = ? WHERE id = ?',
      [name, email, phone, phoneVerified, organisation, req.user.id], conn);
    if (profile) await upsertProfile(req.user.id, profile, conn);
  }).catch(dupError);
  res.json({ ok: true, user: await getUser(req.user.id) });
});

// ---------- steno search ----------
// Builds the WHERE clause shared by the search page and AI matching.
function stenoFilters(q) {
  const where = ['sp.is_available = 1'];
  const params = [];
  const add = (sql, ...v) => { where.push(sql); params.push(...v); };

  if (GENDERS.includes(q.gender)) add('sp.gender = ?', q.gender);
  if (q.state) add('sp.state = ?', str(q.state));
  if (q.district) add('sp.district = ?', str(q.district));
  if (q.city) add('sp.city LIKE ?', `%${str(q.city)}%`);
  if (q.language) add('JSON_CONTAINS(sp.languages, JSON_QUOTE(?))', str(q.language));
  if (q.qualification) add('JSON_CONTAINS(sp.qualifications, JSON_QUOTE(?))', str(q.qualification));
  if (AVAILABILITY.includes(q.availability)) add('sp.availability = ?', q.availability);
  if (int(q.minShorthand)) add('sp.shorthand_wpm >= ?', int(q.minShorthand));
  if (int(q.minExperience)) add('sp.experience_years >= ?', int(q.minExperience));
  if (int(q.maxSalary)) add('(sp.expected_salary IS NULL OR sp.expected_salary <= ?)', int(q.maxSalary));
  if (q.verified === '1' || q.verified === 'true') where.push('sp.verified = 1');
  if (q.q) {
    // Every word must appear in the name, about text, city or district.
    for (const w of str(q.q).split(/\s+/).filter(Boolean).slice(0, 6)) {
      add('(u.name LIKE ? OR sp.about LIKE ? OR sp.city LIKE ? OR sp.district LIKE ?)', ...Array(4).fill(`%${w}%`));
    }
  }
  return { whereSql: `WHERE ${where.join(' AND ')}`, params };
}

app.get('/api/stenos', auth(false), async (req, res) => {
  const q = req.query;
  const { whereSql, params } = stenoFilters(q);

  const sorts = {
    speed: 'sp.shorthand_wpm DESC',
    experience: 'sp.experience_years DESC',
    rating: 'rv.rating_avg IS NULL, rv.rating_avg DESC',
    salary: 'sp.expected_salary IS NULL, sp.expected_salary ASC',
    recent: 'sp.updated_at DESC',
  };
  const order = sorts[q.sort] || 'sp.verified DESC, sp.shorthand_wpm DESC';
  const pageSize = Math.min(Math.max(int(q.pageSize, 20) || 20, 1), 50);
  const page = Math.max(int(q.page, 1) || 1, 1);

  const { n: total } = await one(`SELECT COUNT(*) AS n FROM steno_profiles sp JOIN users u ON u.id = sp.user_id ${whereSql}`, params);
  const rows = await all(`${STENO_SELECT} ${whereSql} ORDER BY ${order}, sp.user_id LIMIT ? OFFSET ?`,
    [...params, pageSize, (page - 1) * pageSize]);
  res.json({ total, page, pageSize, results: rows.map((r) => shapeSteno(r)) });
});

app.get('/api/stenos/:id', auth(false), async (req, res) => {
  const id = int(req.params.id);
  const row = await one(`${STENO_SELECT} WHERE sp.user_id = ?`, [id]);
  if (!row) throw new HttpError(404, 'Stenographer not found');
  const u = req.user;
  // Contact details are revealed only after the steno accepts a hire request (or to admin / self).
  const accepted = u?.role === 'employer' && await one(
    "SELECT 1 FROM hire_requests WHERE employer_id = ? AND steno_id = ? AND status IN ('accepted','hired')", [u.id, id]);
  const withContact = !!(accepted || u?.role === 'admin' || u?.id === id);
  const reviews = await all(`
    SELECT r.rating, r.comment, r.created_at, u.name AS employer_name, u.organisation
    FROM reviews r JOIN users u ON u.id = r.employer_id WHERE r.steno_id = ? ORDER BY r.created_at DESC LIMIT 20
  `, [id]);
  const myRequest = u?.role === 'employer'
    ? await one('SELECT id, status FROM hire_requests WHERE employer_id = ? AND steno_id = ? ORDER BY id DESC LIMIT 1', [u.id, id])
    : null;
  res.json({ ...shapeSteno(row, { withContact }), reviews, myRequest: myRequest || null });
});

// ---------- hire requests ----------
app.post('/api/requests', auth(), role('employer'), async (req, res) => {
  const b = req.body || {};
  const stenoId = int(b.stenoId);
  const steno = await one('SELECT user_id, is_available FROM steno_profiles WHERE user_id = ?', [stenoId]);
  if (!steno) throw new HttpError(404, 'Stenographer not found');
  if (!steno.is_available) throw bad('This stenographer is not available right now');
  const jobTitle = str(b.jobTitle);
  const jobType = str(b.jobType) || 'full-time';
  const startDate = str(b.startDate) || null;
  if (!jobTitle || jobTitle.length > 150) throw bad('Job title is required');
  if (!AVAILABILITY.includes(jobType)) throw bad('Invalid job type');
  if (startDate && !/^\d{4}-\d{2}-\d{2}$/.test(startDate)) throw bad('Start date must be YYYY-MM-DD');
  const open = await one("SELECT 1 FROM hire_requests WHERE employer_id = ? AND steno_id = ? AND status = 'pending'", [req.user.id, stenoId]);
  if (open) throw new HttpError(409, 'You already have a pending request with this stenographer');

  const { insertId } = await run(`
    INSERT INTO hire_requests (employer_id, steno_id, job_title, job_type, location, offered_salary, start_date, message)
    VALUES (?,?,?,?,?,?,?,?)
  `, [req.user.id, stenoId, jobTitle, jobType, str(b.location), int(b.offeredSalary), startDate, str(b.message)]);
  res.status(201).json({ id: insertId });
});

const REQUEST_SELECT = `
  SELECT hr.*, e.name AS employer_name, e.organisation AS employer_org, e.email AS employer_email, e.phone AS employer_phone,
         s.name AS steno_name, s.email AS steno_email, s.phone AS steno_phone,
         sp.state AS steno_state, sp.district AS steno_district, sp.gender AS steno_gender,
         rv.rating AS my_rating
  FROM hire_requests hr
  JOIN users e ON e.id = hr.employer_id
  JOIN users s ON s.id = hr.steno_id
  LEFT JOIN steno_profiles sp ON sp.user_id = hr.steno_id
  LEFT JOIN reviews rv ON rv.request_id = hr.id`;

function shapeRequest(r) {
  const open = ['accepted', 'hired'].includes(r.status);
  return {
    id: r.id, status: r.status, jobTitle: r.job_title, jobType: r.job_type, location: r.location,
    offeredSalary: r.offered_salary, startDate: r.start_date, message: r.message, stenoReply: r.steno_reply,
    createdAt: r.created_at, updatedAt: r.updated_at, rating: r.my_rating,
    employer: { id: r.employer_id, name: r.employer_name, organisation: r.employer_org,
      ...(open ? { email: r.employer_email, phone: r.employer_phone } : {}) },
    steno: { id: r.steno_id, name: r.steno_name, state: r.steno_state, district: r.steno_district, gender: r.steno_gender,
      ...(open ? { email: r.steno_email, phone: r.steno_phone } : {}) },
  };
}

app.get('/api/requests', auth(), async (req, res) => {
  const u = req.user;
  const col = u.role === 'employer' ? 'hr.employer_id' : u.role === 'steno' ? 'hr.steno_id' : null;
  const rows = col
    ? await all(`${REQUEST_SELECT} WHERE ${col} = ? ORDER BY hr.updated_at DESC, hr.id DESC`, [u.id])
    : await all(`${REQUEST_SELECT} ORDER BY hr.updated_at DESC, hr.id DESC LIMIT 200`);
  res.json(rows.map(shapeRequest));
});

app.patch('/api/requests/:id', auth(), async (req, res) => {
  const r = await one('SELECT * FROM hire_requests WHERE id = ?', [int(req.params.id)]);
  if (!r) throw new HttpError(404, 'Request not found');
  const u = req.user;
  const next = str(req.body?.status);
  // Allowed transitions per party.
  const rules = {
    steno: { pending: ['accepted', 'declined'] },
    employer: { pending: ['cancelled'], accepted: ['hired', 'cancelled'] },
  };
  const party = u.id === r.steno_id ? 'steno' : u.id === r.employer_id ? 'employer' : null;
  if (!party) throw new HttpError(403, 'Not your request');
  if (!rules[party][r.status]?.includes(next)) throw bad(`Cannot change a ${r.status} request to ${next}`);
  const reply = party === 'steno' ? str(req.body?.reply) : r.steno_reply;
  // Conditional update guards against both parties changing the same request at once.
  const { affectedRows } = await run('UPDATE hire_requests SET status = ?, steno_reply = ? WHERE id = ? AND status = ?',
    [next, reply, r.id, r.status]);
  if (!affectedRows) throw new HttpError(409, 'This request was just updated, please refresh');
  if (next === 'hired') await run("UPDATE steno_profiles SET is_available = 0 WHERE user_id = ? AND availability = 'full-time'", [r.steno_id]);
  res.json(shapeRequest(await one(`${REQUEST_SELECT} WHERE hr.id = ?`, [r.id])));
});

app.post('/api/requests/:id/review', auth(), role('employer'), async (req, res) => {
  const r = await one('SELECT * FROM hire_requests WHERE id = ? AND employer_id = ?', [int(req.params.id), req.user.id]);
  if (!r) throw new HttpError(404, 'Request not found');
  if (r.status !== 'hired') throw bad('You can review only after marking the stenographer as hired');
  const rating = int(req.body?.rating);
  if (!(rating >= 1 && rating <= 5)) throw bad('Rating must be 1 to 5');
  await run(`INSERT INTO reviews (request_id, employer_id, steno_id, rating, comment) VALUES (?,?,?,?,?)
    ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)`,
    [r.id, req.user.id, r.steno_id, rating, str(req.body?.comment)]);
  const s = await one('SELECT ROUND(AVG(rating),1) AS avg, COUNT(*) AS count FROM reviews WHERE steno_id = ?', [r.steno_id]);
  res.json({ avg: s.avg, count: s.count });
});

// ---------- AI (Claude) ----------
const AI_LIMIT = Number(process.env.AI_LIMIT_PER_HOUR) || 30;

// Checks the feature is on and the user is under their hourly limit, then records the use.
async function aiGate(req, feature) {
  if (!ai.aiReady()) throw new HttpError(503, 'AI features are not switched on for this site');
  const { n } = await one('SELECT COUNT(*) AS n FROM ai_usage WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [req.user.id]);
  if (n >= AI_LIMIT) throw new HttpError(429, `You have used the AI assistant ${AI_LIMIT} times this hour. Please try again later.`);
  await run('INSERT INTO ai_usage (user_id, feature) VALUES (?, ?)', [req.user.id, feature]);
}
const aiFail = (e) => { throw e instanceof ai.AiError ? new HttpError(e.status, e.message) : e; };
const text = (v, max, label) => {
  const t = str(v);
  if (!t) throw bad(`Please describe ${label}`);
  if (t.length > max) throw bad(`Please keep it under ${max} characters`);
  return t;
};

// Plain-language search: returns filters for the normal search page.
app.post('/api/ai/search', auth(), async (req, res) => {
  const query = text(req.body?.query, 500, 'who you are looking for');
  await aiGate(req, 'search');
  const rows = await all('SELECT state, district FROM steno_profiles WHERE is_available = 1 GROUP BY state, district ORDER BY state, district');
  const knownAreas = {};
  for (const r of rows) (knownAreas[r.state] ||= []).push(r.district);
  res.json(await ai.smartSearch(query, knownAreas).catch(aiFail));
});

// Ranks available stenographers (optionally pre-filtered) against a job description.
app.post('/api/ai/match', auth(), role('employer', 'admin'), async (req, res) => {
  const jobDescription = text(req.body?.jobDescription, 3000, 'the job');
  await aiGate(req, 'match');
  const { whereSql, params } = stenoFilters(req.body?.filters || {});
  const rows = await all(`${STENO_SELECT} ${whereSql} ORDER BY sp.verified DESC, sp.shorthand_wpm DESC, sp.user_id LIMIT 40`, params);
  if (!rows.length) return res.json({ matches: [], summary: 'No available stenographers match these filters. Try a wider area.' });
  const byId = new Map(rows.map((r) => [r.user_id, shapeSteno(r)]));
  const out = await ai.matchCandidates(jobDescription, [...byId.values()]).catch(aiFail);
  res.json({ summary: out.summary, considered: rows.length, matches: out.matches.map((m) => ({ ...m, steno: byId.get(m.id) })) });
});

// Drafts the "About" text for a stenographer. Uses the unsaved form values when sent.
app.post('/api/ai/about', auth(), role('steno'), async (req, res) => {
  const notes = str(req.body?.notes) || '';
  if (notes.length > 1500) throw bad('Please keep your notes under 1500 characters');
  const saved = await one(`${STENO_SELECT} WHERE sp.user_id = ?`, [req.user.id]);
  const profile = req.body?.profile ? { ...validateProfile(req.body.profile), about: str(req.body.profile.about) } : saved && shapeSteno(saved);
  if (!profile) throw bad('Fill in your profile first');
  await aiGate(req, 'about');
  res.json(await ai.writeAbout(profile, notes).catch(aiFail));
});

// Drafts a hire request to one stenographer from the employer's rough notes.
app.post('/api/ai/request-draft', auth(), role('employer'), async (req, res) => {
  const notes = text(req.body?.notes, 1500, 'the job');
  const row = await one(`${STENO_SELECT} WHERE sp.user_id = ?`, [int(req.body?.stenoId)]);
  if (!row) throw new HttpError(404, 'Stenographer not found');
  await aiGate(req, 'request');
  res.json(await ai.draftRequest({ steno: shapeSteno(row), employer: req.user, notes }).catch(aiFail));
});

// ---------- admin ----------
app.get('/api/admin/stats', auth(), role('admin'), async (_req, res) => {
  const c = await one(`SELECT
    (SELECT COUNT(*) FROM steno_profiles) AS stenos,
    (SELECT COUNT(*) FROM steno_profiles WHERE verified = 1) AS verifiedStenos,
    (SELECT COUNT(*) FROM users WHERE role = 'employer') AS employers,
    (SELECT COUNT(*) FROM hire_requests) AS requests,
    (SELECT COUNT(*) FROM hire_requests WHERE status = 'hired') AS hired`);
  res.json({
    ...c,
    byGender: await all('SELECT gender, COUNT(*) AS count FROM steno_profiles GROUP BY gender ORDER BY gender'),
    byState: await all('SELECT state, COUNT(*) AS count FROM steno_profiles GROUP BY state ORDER BY count DESC, state'),
  });
});

app.get('/api/admin/stenos', auth(), role('admin'), async (req, res) => {
  const filter = req.query.verified === '0' ? 'WHERE sp.verified = 0' : req.query.verified === '1' ? 'WHERE sp.verified = 1' : '';
  const rows = await all(`${STENO_SELECT} ${filter} ORDER BY sp.verified, sp.updated_at DESC`);
  res.json(rows.map((r) => shapeSteno(r, { withContact: true })));
});

app.patch('/api/admin/stenos/:id', auth(), role('admin'), async (req, res) => {
  const { affectedRows } = await run('UPDATE steno_profiles SET verified = ? WHERE user_id = ?', [req.body?.verified ? 1 : 0, int(req.params.id)]);
  if (!affectedRows) throw new HttpError(404, 'Stenographer not found');
  res.json({ ok: true });
});

// ---------- errors ----------
app.use('/api', (_req, _res, next) => next(new HttpError(404, 'Not found')));
app.use((err, _req, res, _next) => {
  const status = err.status || (err.type === 'entity.parse.failed' ? 400 : 500);
  if (status === 500) console.error(err);
  if (err.retryAfter) res.set('Retry-After', String(err.retryAfter));
  res.status(status).json({ error: status === 500 ? 'Something went wrong' : err.message, ...(err.retryAfter ? { retryAfter: err.retryAfter } : {}) });
});

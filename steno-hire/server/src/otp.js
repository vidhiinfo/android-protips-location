import crypto from 'node:crypto';
import { one, run } from './db.js';
import { sendOtpSms, smsReady, provider } from './sms.js';

export const OTP_TTL_MINUTES = 5;
export const RESEND_SECONDS = 60;
export const MAX_ATTEMPTS = 5;            // wrong guesses allowed per code
const MAX_SENDS_PER_PHONE_HOUR = 5;
const MAX_SENDS_PER_IP_HOUR = 20;

const SECRET = process.env.OTP_SECRET || process.env.JWT_SECRET || 'dev-only-change-me';

export class OtpError extends Error {
  constructor(status, message, extra = {}) { super(message); this.status = status; Object.assign(this, extra); }
}

/**
 * Normalises an Indian mobile number to E.164 (+91XXXXXXXXXX).
 * Accepts 98765 43210, 098765-43210, 919876543210, +91 98765 43210. Other countries: full +<country><number>.
 * Returns null when the input is not a valid mobile number.
 */
export function normalizePhone(input) {
  if (typeof input !== 'string' && typeof input !== 'number') return null;
  const raw = String(input).trim().replace(/[\s().-]/g, '');
  if (raw.startsWith('+')) {
    if (raw.startsWith('+91')) return /^\+91[6-9]\d{9}$/.test(raw) ? raw : null;
    return /^\+[1-9]\d{7,14}$/.test(raw) ? raw : null;
  }
  const m = raw.match(/^(?:0|91)?([6-9]\d{9})$/);
  return m ? `+91${m[1]}` : null;
}

export const maskPhone = (p) => p.slice(0, -10) + ' ' + '•'.repeat(6) + p.slice(-4);

const hash = (phone, code) => crypto.createHmac('sha256', SECRET).update(`${phone}:${code}`).digest('hex');

/** Creates and sends a new code. Returns { resendIn, expiresIn, devCode? }. */
export async function sendOtp(phone, ip) {
  if (!smsReady()) throw new OtpError(503, 'Mobile login is not available right now. Please use email and password.');

  const last = await one(
    'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM otp_codes WHERE phone = ? ORDER BY id DESC LIMIT 1', [phone]);
  if (last && last.age < RESEND_SECONDS) {
    const wait = RESEND_SECONDS - last.age;
    throw new OtpError(429, `Please wait ${wait} seconds before asking for a new code`, { retryAfter: wait });
  }
  const perPhone = await one('SELECT COUNT(*) AS n FROM otp_codes WHERE phone = ? AND created_at > NOW() - INTERVAL 1 HOUR', [phone]);
  if (perPhone.n >= MAX_SENDS_PER_PHONE_HOUR) throw new OtpError(429, 'Too many codes sent to this number. Try again in an hour.');
  if (ip) {
    const perIp = await one('SELECT COUNT(*) AS n FROM otp_codes WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR', [ip]);
    if (perIp.n >= MAX_SENDS_PER_IP_HOUR) throw new OtpError(429, 'Too many login codes requested. Try again later.');
  }

  const code = String(crypto.randomInt(0, 1_000_000)).padStart(6, '0');
  await run('UPDATE otp_codes SET consumed = 1 WHERE phone = ? AND consumed = 0', [phone]); // only the newest code works
  const { insertId } = await run(
    'INSERT INTO otp_codes (phone, code_hash, ip, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)',
    [phone, hash(phone, code), ip || null, OTP_TTL_MINUTES]);

  try {
    await sendOtpSms(phone, code, OTP_TTL_MINUTES);
  } catch (e) {
    console.error('OTP SMS failed:', e.message);
    await run('UPDATE otp_codes SET consumed = 1 WHERE id = ?', [insertId]);
    throw new OtpError(502, 'Could not send the SMS. Please try again in a minute.');
  }

  const out = { resendIn: RESEND_SECONDS, expiresIn: OTP_TTL_MINUTES * 60 };
  // Lets developers and tests log in without a real SMS. Never in production (smsReady() refuses console there).
  if (provider === 'console' && process.env.NODE_ENV !== 'production') out.devCode = code;
  return out;
}

/** Checks a code. Resolves when correct (and uses the code up); throws OtpError otherwise. */
export async function verifyOtp(phone, code) {
  const clean = String(code ?? '').replace(/\s/g, '');
  if (!/^\d{6}$/.test(clean)) throw new OtpError(400, 'Enter the 6-digit code from the SMS');

  const row = await one(
    'SELECT id, code_hash, attempts FROM otp_codes WHERE phone = ? AND consumed = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
    [phone]);
  if (!row) throw new OtpError(400, 'This code has expired. Please ask for a new one.');

  // Count the attempt first, atomically, so parallel guesses cannot exceed the limit.
  const { affectedRows } = await run('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ? AND attempts < ?', [row.id, MAX_ATTEMPTS]);
  if (!affectedRows) {
    await run('UPDATE otp_codes SET consumed = 1 WHERE id = ?', [row.id]);
    throw new OtpError(400, 'Too many wrong tries. Please ask for a new code.');
  }

  const ok = crypto.timingSafeEqual(Buffer.from(row.code_hash, 'hex'), Buffer.from(hash(phone, clean), 'hex'));
  if (!ok) {
    const left = MAX_ATTEMPTS - (row.attempts + 1);
    if (left <= 0) await run('UPDATE otp_codes SET consumed = 1 WHERE id = ?', [row.id]);
    throw new OtpError(400, left > 0 ? `Wrong code. ${left} ${left === 1 ? 'try' : 'tries'} left.` : 'Too many wrong tries. Please ask for a new code.');
  }

  const used = await run('UPDATE otp_codes SET consumed = 1 WHERE id = ? AND consumed = 0', [row.id]);
  if (!used.affectedRows) throw new OtpError(400, 'This code was already used. Please ask for a new one.');
}

/** Removes codes older than a day (called on startup and hourly). */
export const purgeOldCodes = () => run('DELETE FROM otp_codes WHERE created_at < NOW() - INTERVAL 1 DAY');

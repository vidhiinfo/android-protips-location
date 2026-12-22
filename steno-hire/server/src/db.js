import mysql from 'mysql2/promise';
import fs from 'node:fs';
import path from 'node:path';

// Connection settings come from environment variables (see .env.example).
export const pool = mysql.createPool({
  host: process.env.DB_HOST || '127.0.0.1',
  port: Number(process.env.DB_PORT) || 3306,
  user: process.env.DB_USER || 'steno',
  password: process.env.DB_PASSWORD ?? '',
  database: process.env.DB_NAME || 'stenohire',
  connectionLimit: Number(process.env.DB_POOL_SIZE) || 10,
  charset: 'utf8mb4',
  dateStrings: true,      // return DATE/TIMESTAMP as 'YYYY-MM-DD HH:MM:SS' strings
  decimalNumbers: true,   // AVG()/ROUND() as numbers, not strings
  // MySQL on the same machine: connect through its socket file instead of TCP.
  ...(process.env.DB_SOCKET ? { socketPath: process.env.DB_SOCKET } : {}),
  // TLS: DB_SSL=true for servers with a publicly trusted certificate; DB_SSL_CA=/path/ca.pem for your own CA.
  ...(process.env.DB_SSL_CA
    ? { ssl: { ca: fs.readFileSync(process.env.DB_SSL_CA), rejectUnauthorized: true } }
    : process.env.DB_SSL === 'true' ? { ssl: { rejectUnauthorized: true } } : {}),
});

/** All rows. */
export const all = async (sql, params = [], conn = pool) => (await conn.query(sql, params))[0];
/** First row or undefined. */
export const one = async (sql, params = [], conn = pool) => (await all(sql, params, conn))[0];
/** INSERT/UPDATE/DELETE: returns { insertId, affectedRows }. */
export const run = async (sql, params = [], conn = pool) => (await conn.query(sql, params))[0];

/** Runs fn(conn) inside a transaction. */
export async function tx(fn) {
  const conn = await pool.getConnection();
  try {
    await conn.beginTransaction();
    const out = await fn(conn);
    await conn.commit();
    return out;
  } catch (e) {
    await conn.rollback();
    throw e;
  } finally {
    conn.release();
  }
}

/** Creates the tables if they do not exist (idempotent). */
export async function migrate() {
  const sql = fs.readFileSync(path.resolve(import.meta.dirname, '../schema.sql'), 'utf8');
  const statements = sql.replace(/^--.*$/gm, '').split(';').map((s) => s.trim()).filter(Boolean);
  for (const s of statements) await pool.query(s);
  await upgrade();
}

// Brings databases created by earlier versions up to the current schema.
async function upgrade() {
  const col = async (table, name) => one(
    'SELECT IS_NULLABLE AS nullable, CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
    [table, name]);
  const hasIndex = async (table, name) => !!(await one(
    'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1', [table, name]));

  if (!(await col('users', 'phone_verified'))) {
    await pool.query('ALTER TABLE users ADD COLUMN phone_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER phone');
  }
  if ((await col('users', 'email')).nullable === 'NO') await pool.query('ALTER TABLE users MODIFY email VARCHAR(190) NULL');
  if ((await col('users', 'password_hash')).nullable === 'NO') await pool.query('ALTER TABLE users MODIFY password_hash VARCHAR(100) NULL');
  if (!(await hasIndex('users', 'uq_users_phone'))) {
    // Store Indian 10-digit numbers in E.164 form, then make phone unique.
    await pool.query(`UPDATE users SET phone = CONCAT('+91', RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), 10))
      WHERE phone IS NOT NULL AND REGEXP_REPLACE(phone, '[^0-9]', '') REGEXP '^(0|91)?[6-9][0-9]{9}$'`);
    const dup = await one('SELECT phone FROM users WHERE phone IS NOT NULL GROUP BY phone HAVING COUNT(*) > 1 LIMIT 1');
    const long = await one('SELECT phone FROM users WHERE CHAR_LENGTH(phone) > 16 LIMIT 1');
    if (dup || long) {
      console.warn(`Not adding unique index on users.phone: ${dup ? `${dup.phone} is used by more than one account` : `${long.phone} is longer than 16 characters`}. Fix it and restart.`);
    } else {
      await pool.query('ALTER TABLE users MODIFY phone VARCHAR(16) NULL, ADD UNIQUE KEY uq_users_phone (phone)');
    }
  }
}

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
}
